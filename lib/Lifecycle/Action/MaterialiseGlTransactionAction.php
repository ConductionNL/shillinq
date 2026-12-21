<?php

/**
 * Shillinq MaterialiseGlTransactionAction
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Handler for the posting action declared on the transitions that book a
 * source document into the general ledger: JournalEntry `post` and
 * `postDirect`, APInvoice `post` and ARInvoice `issue` (ledger-posting-path
 * REQ-LPP-004, REQ-LPP-006, REQ-LPP-007).
 *
 * Why the declarations name this class and not `materialise-gl-transaction`
 * ----------------------------------------------------------------------------
 * OpenRegister's LifecycleActionRegistry looks a declared name up in its own
 * container and then in the Nextcloud server container. The server container
 * only reaches an app's container for a name that starts with `OCA\<App>\`, so
 * a kebab-case alias registered in shillinq's register() is invisible to it,
 * and every transition that declared `materialise-gl-transaction` aborted with
 * "declared but no handler is registered" (#516). The FQCN is what the rest of
 * the fleet declares and what AppendReopenHistoryAction already uses.
 *
 * What it writes
 * --------------
 * One balanced GLTransaction in state `posted` plus one GLLine per posting
 * line, and it sets `glTransactionId` on the source it returns, so the back
 * reference is saved with the transition. It is idempotent: a source that
 * already carries `glTransactionId`, or whose `sourceReference` already has a
 * GLTransaction, is not booked twice. It refuses, by throwing, to book an
 * unbalanced posting and to book a source schema it has no mapper for, so an
 * unplanned declaration fails loudly instead of posting something invented.
 *
 * Mappers, one per source schema:
 *
 *   - JournalEntry: `lines` 1:1 (account, side, amount).
 *   - ARInvoice: debit the receivables control account for `grossAmount`,
 *     credit revenue per invoice line (plus document charges, less document
 *     allowances), credit output VAT for `vatAmount`. A down-payment invoice
 *     (`downPayment.kind` down-payment) credits the advances account instead
 *     of revenue, and a deduction line of a final invoice
 *     (`invoiceLines[].downPaymentInvoiceId`) debits it (sales-down-payments).
 *   - APInvoice: debit each line's account, debit input VAT for `taxAmount`,
 *     credit the payables control account for `totalAmount`.
 *
 *   - ExpenseClaimEntry: ExpenseClaimPosting debits each receipt, mileage and
 *     per diem line on the account ExpenseAccountResolver answers and credits
 *     the expense payable account; a line without an account refuses the post,
 *     naming the line (expenses-category-mapping REQ-ECM-003). A pass-through
 *     claim is left to its own declaration, which is refused: it has no
 *     mapper yet.
 *
 * A cost line whose deductible percentage (the line's, else its account's)
 * is below 100 posts in two parts: the deductible share with its input VAT,
 * and the private share plus the VAT on it to the account's private-share
 * account, marked nonDeductible (DeductibleShareSplitter, REQ-TVRD-004).
 *
 * The InventoryValuation declarations were removed: sale dispatch is booked per
 * stock move by CogsPosterService, and a running valuation snapshot cannot
 * key one posting per event.
 *
 * Every transaction written here carries the posting stamps (PostingStamps),
 * so it meets the same ledger rules as an entry posted from the ledger page.
 *
 * @category Lifecycle
 * @package  OCA\Shillinq\Lifecycle\Action
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/bookkeeping-journal-entries/spec.md
 */

declare(strict_types=1);

namespace OCA\Shillinq\Lifecycle\Action;

use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectDeletion;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\OpenRegister\Lifecycle\LifecycleActionContext;
use OCA\OpenRegister\Lifecycle\LifecycleActionInterface;
use OCA\Shillinq\Kernel\AppIdentity;
use OCA\Shillinq\Kernel\Contracts\MaterialiseGlTransactionActionInterface;
use OCA\Shillinq\Lifecycle\PostingStamps;
use OCA\Shillinq\Service\ExpenseAccountResolver;
use OCA\Shillinq\Service\Ledger\DeductibleShareSplitter;
use OCA\Shillinq\Service\Treasury\FxAtBookingResolver;
use OCA\Shillinq\Service\Vat\VatLineStamper;
use OCA\Shillinq\Support\RegisterSlug;
use OCP\IAppConfig;
use OCP\IUserSession;
use Psr\Log\LoggerInterface;
use RuntimeException;
use OCA\Shillinq\Support\Cents;

/**
 * Books a source document into one balanced, posted GLTransaction.
 *
 * @SuppressWarnings(PHPMD.ExcessiveClassComplexity) One small mapper per source schema, by design D2.
 *
 * @spec openspec/specs/bookkeeping-journal-entries/spec.md
 */
class MaterialiseGlTransactionAction implements LifecycleActionInterface, MaterialiseGlTransactionActionInterface {

	/**
	 * App-config key: revenue account (RGS 3.5 MKB 8000 Netto-omzet).
	 *
	 * @var string
	 */
	public const CFG_REVENUE_ACCOUNT = 'ledger_revenue_account';

	/**
	 * App-config key: payables control account (RGS 3.5 MKB 2000 Crediteuren).
	 *
	 * @var string
	 */
	public const CFG_AP_CONTROL_ACCOUNT = 'ledger_ap_control_account';

	/**
	 * App-config key: advances received (RGS 3.5 MKB 2310 Vooruitontvangen
	 * bedragen), where a down payment is booked until the final invoice
	 * releases it (sales-down-payments REQ-SDP-002).
	 *
	 * @var string
	 */
	public const CFG_ADVANCES_ACCOUNT = 'ledger_advances_account';

	/**
	 * Defaults for the account keys, taken from the shipped RGS 3.5 MKB chart
	 * (lib/Settings/seeds/rgs-3.5-mkb.json).
	 *
	 * @var array<string, string>
	 */
	private const DEFAULT_ACCOUNTS = [
		self::CFG_AR_CONTROL_ACCOUNT => '1100',
		self::CFG_REVENUE_ACCOUNT => '8000',
		self::CFG_OUTPUT_VAT_ACCOUNT => '2110',
		self::CFG_AP_CONTROL_ACCOUNT => '2000',
		self::CFG_INPUT_VAT_ACCOUNT => '1230',
		self::CFG_ADVANCES_ACCOUNT => '2310',
	];

	/**
	 * The other side of a posting line.
	 *
	 * @var array<string, string>
	 */
	private const OPPOSITE_SIDE = [
		'debit' => 'credit',
		'credit' => 'debit',
	];

	/**
	 * The source schemas this handler can post.
	 *
	 * @var list<string>
	 */
	public const SUPPORTED_SOURCES = ['JournalEntry', 'ARInvoice', 'APInvoice', 'APTransaction', 'ExpenseClaimEntry'];

	/**
	 * The settlement mode whose claims this handler does not post.
	 *
	 * @var string
	 */
	private const PASS_THROUGH = 'pass-through';

	/**
	 * The dimension codes a source line hands on to its GL line, under the GL line's own names.
	 *
	 * @var list<string>
	 */
	private const LINE_DIMENSIONS = ['costCenterCode', 'costCarrierCode', 'projectCode'];

	/**
	 * The tariff, box and VAT split, built on first use.
	 *
	 * @var VatLineStamper|null
	 */
	private ?VatLineStamper $vatStamper = null;

	/**
	 * The snapshot fields a foreign-currency line carries onto its GL line.
	 *
	 * @var array<int,string>
	 */
	private const FX_FIELDS = [
		'transactionAmount',
		'transactionCurrency',
		'baseCurrencyAmount',
		'baseCurrency',
		'fxRate',
		'fxRateSource',
		'fxRateDate',
	];

	/**
	 * The posting being booked at a rate: its currency, the administration's
	 * base currency, the booking date and the administration.
	 *
	 * @var array{currency:string,base:string,date:string,administrationId:string}
	 */
	private array $booking = ['currency' => '', 'base' => '', 'date' => '', 'administrationId' => ''];

	/**
	 * The booking-date rate of the posting being booked, looked up at the
	 * first line that has no typed rate.
	 *
	 * @var array{rate:float,source:string,date:string}|null
	 */
	private ?array $bookingRate = null;

	/**
	 * Constructor.
	 *
	 * @param ObjectServiceInterface $objectService OpenRegister's object service (ADR-083).
	 * @param IAppConfig $appConfig Register slug and account numbers.
	 * @param LoggerInterface $logger Logger for diagnostics.
	 * @param IUserSession|null $userSession The posting user, for the audit trail; none outside a session.
	 * @param FxAtBookingResolver|null $fxResolver The booking-date rate lookup; built on first use when not injected.
	 * @param ExpenseAccountResolver|null $expenseAccounts The account of each expense claim line; an expense claim is refused without it.
	 */
	public function __construct(
		private readonly ObjectServiceInterface $objectService,
		private readonly IAppConfig $appConfig,
		private readonly LoggerInterface $logger,
		private readonly ?IUserSession $userSession = null,
		private ?FxAtBookingResolver $fxResolver = null,
		private readonly ?ExpenseAccountResolver $expenseAccounts = null,
	) {
	}//end __construct()

	/**
	 * Book the transitioning source into the ledger.
	 *
	 * @param LifecycleActionContext $context The transition; its objectData is the source after its state moved. Its
	 *                                        parameters are the declared actionParameters (`sourceSchema`,
	 *                                        `keepBalanced`).
	 *
	 * @return array<string,mixed> The source with `glTransactionId` set.
	 *
	 * @throws RuntimeException When the source schema has no mapper, the posting does not balance, or a write fails.
	 *
	 * @spec openspec/specs/bookkeeping-journal-entries/spec.md
	 */
	public function execute(LifecycleActionContext $context): array {
		$objectData = $context->objectData;
		$parameters = $context->parameters;

		$sourceSchema = (string)($parameters['sourceSchema'] ?? '');
		if (in_array($sourceSchema, self::SUPPORTED_SOURCES, true) === false) {
			throw new RuntimeException(
				sprintf(
					'This transition cannot post to the ledger yet: no posting is defined for "%s" (supported: %s).',
					$sourceSchema,
					implode(', ', self::SUPPORTED_SOURCES)
				)
			);
		}

		if ($sourceSchema === 'ExpenseClaimEntry' && $this->postsClaim(claim: $objectData, parameters: $parameters) === false) {
			return $objectData;
		}

		if ((string)($objectData['glTransactionId'] ?? '') !== '') {
			return $this->withBackReference(
				source: $objectData,
				reference: ['schema' => $sourceSchema, 'parameters' => $parameters, 'transactionId' => (string)$objectData['glTransactionId']]
			);
		}

		$sourceId = (string)($objectData['id'] ?? ($objectData['@self']['id'] ?? ''));
		if ($sourceId === '') {
			throw new RuntimeException(sprintf('Cannot post a %s without an id.', $sourceSchema));
		}

		$sourceReference = $sourceSchema . ':' . $sourceId;
		$existing = $this->findExistingTransaction(sourceReference: $sourceReference);
		if ($existing !== '') {
			$objectData['glTransactionId'] = $existing;
			return $this->withBackReference(
				source: $objectData,
				reference: ['schema' => $sourceSchema, 'parameters' => $parameters, 'transactionId' => $existing]
			);
		}

		$posting = match ($sourceSchema) {
			'JournalEntry' => $this->mapJournalEntry(entry: $objectData, sourceId: $sourceId),
			'ARInvoice' => $this->mapArInvoice(invoice: $objectData, sourceId: $sourceId),
			'ExpenseClaimEntry' => $this->expenseClaimPosting()->map(claim: $objectData, sourceId: $sourceId),
			default => $this->mapApInvoice(invoice: $objectData, sourceId: $sourceId),
		};
		$lines = $this->normaliseLines(lines: $posting['lines']);
		$keepBalanced = (($parameters['keepBalanced'] ?? true) !== false);
		if ($keepBalanced === true) {
			$this->assertBalanced(lines: $lines, label: $posting['header']['description']);
		}

		$header = $this->postedHeader(header: $posting['header'], object: $objectData, sourceReference: $sourceReference);

		$booked = $this->bookAtRate(
			booking: ['lines' => $lines, 'header' => $header, 'keepBalanced' => $keepBalanced],
			currency: strtoupper(trim((string)($objectData['currency'] ?? '')))
		);
		$lines  = $booked['lines'];
		$header = $booked['header'];

		$header['periodId'] = $this->periodId(object: $objectData, postingDate: (string)$header['postingDate']);
		$header = (new PostingStamps())->applyNow(transaction: $header, user: $this->actor());

		$objectData['glTransactionId'] = $this->write(header: $header, lines: $lines, sourceId: $sourceId);
		return $this->withBackReference(
			source: $objectData,
			reference: ['schema' => $sourceSchema, 'parameters' => $parameters, 'transactionId' => $objectData['glTransactionId']]
		);
	}//end execute()

	/**
	 * The posting header stamped as posted for the source.
	 *
	 * @param array<string,mixed> $header          The mapper's header.
	 * @param array<string,mixed> $object          The source object.
	 * @param string              $sourceReference The `<schema>:<id>` reference.
	 *
	 * @return array<string,mixed>
	 *
	 * @throws RuntimeException When the source has no administrationId.
	 */
	private function postedHeader(array $header, array $object, string $sourceReference): array {
		$header['sourceReference'] = $sourceReference;
		$header['state'] = 'posted';
		$header['currency'] = (string)($object['currency'] ?? 'EUR');
		$header['administrationId'] = (string)($object['administrationId'] ?? '');
		if ($header['administrationId'] === '') {
			throw new RuntimeException(sprintf('Cannot post %s: it has no administrationId.', $sourceReference));
		}

		return $header;
	}//end postedHeader()

	/**
	 * Whether this declaration posts the claim. A claim's settlement mode
	 * picks its declaration: a reimbursable claim (or one without a mode) is
	 * posted by the declaration without a mode and the reimbursable one, the
	 * second finding the first's transaction; a pass-through claim only by
	 * the pass-through declaration, which is refused because no mapper books
	 * it yet.
	 *
	 * @param array<string,mixed> $claim      The ExpenseClaimEntry.
	 * @param array<string,mixed> $parameters The declared actionParameters.
	 *
	 * @return bool
	 *
	 * @throws RuntimeException For a pass-through claim on the pass-through declaration.
	 *
	 * @spec openspec/changes/expenses-category-mapping/tasks.md#task-3.2
	 */
	private function postsClaim(array $claim, array $parameters): bool {
		$claimIsPassThrough = ((string)($claim['settlementMode'] ?? '') === self::PASS_THROUGH);
		$declaredPassThrough = ((string)($parameters['settlementMode'] ?? '') === self::PASS_THROUGH);
		if ($claimIsPassThrough !== $declaredPassThrough) {
			return false;
		}

		if ($claimIsPassThrough === true) {
			throw new RuntimeException('A pass-through expense claim cannot be posted to the ledger yet: no posting is defined for it.');
		}

		return true;
	}//end postsClaim()

	/**
	 * The source with the declared `backReferenceField` set as well. Only an
	 * expense claim honours it: the other sources keep their existing shape.
	 *
	 * @param array<string,mixed> $source    The source.
	 * @param array<string,mixed> $reference The source schema ('schema'), the declared actionParameters
	 *                                       ('parameters') and the GLTransaction id ('transactionId').
	 *
	 * @return array<string,mixed>
	 *
	 * @spec openspec/changes/expenses-category-mapping/tasks.md#task-3.2
	 */
	private function withBackReference(array $source, array $reference): array {
		if ($reference['schema'] !== 'ExpenseClaimEntry') {
			return $source;
		}

		$field = (string)($reference['parameters']['backReferenceField'] ?? '');
		if ($field !== '' && $field !== 'glTransactionId') {
			$source[$field] = (string)$reference['transactionId'];
		}

		return $source;
	}//end withBackReference()

	/**
	 * The expense claim mapper over the resolver.
	 *
	 * @return ExpenseClaimPosting
	 *
	 * @throws RuntimeException When no resolver was injected.
	 *
	 * @spec openspec/changes/expenses-category-mapping/tasks.md#task-3.2
	 */
	private function expenseClaimPosting(): ExpenseClaimPosting {
		if ($this->expenseAccounts === null) {
			throw new RuntimeException('An expense claim cannot be posted: no expense account resolver is available.');
		}

		return new ExpenseClaimPosting(
			objectService: $this->objectService,
			register: $this->register(),
			accounts: $this->expenseAccounts,
			inputVatAccount: $this->account(key: self::CFG_INPUT_VAT_ACCOUNT)
		);
	}//end expenseClaimPosting()

	/**
	 * JournalEntry: its `lines` already carry account, side and amount.
	 *
	 * @param array<string,mixed> $entry The JournalEntry.
	 * @param string $sourceId The JournalEntry id.
	 *
	 * @return array{header: array<string,mixed>, lines: list<array<string,mixed>>}
	 */
	private function mapJournalEntry(array $entry, string $sourceId): array {
		$lines  = [];
		$shares = new DeductibleShareSplitter(
			objectService: $this->objectService,
			register: $this->register(),
			administrationId: (string)($entry['administrationId'] ?? '')
		);
		foreach ((array)($entry['lines'] ?? []) as $line) {
			if (is_array($line) === false) {
				throw new RuntimeException('A journal entry line is not an object.');
			}

			$mapped = [
				'accountNumber' => (string)($line['accountNumber'] ?? ''),
				'side' => (string)($line['side'] ?? ''),
				'cents' => $this->cents(amount: ($line['amount'] ?? 0)),
				'description' => (string)($line['description'] ?? ($entry['description'] ?? '')),
			];
			// The line's cost centre, cost carrier and project reach the GL
			// line (ledger-booking-rules: restrictions and segment reports read
			// them; ledger-journal-line-dimensions REQ-LJD-001).
			foreach (self::LINE_DIMENSIONS as $dimension) {
				if ((string)($line[$dimension] ?? '') !== '') {
					$mapped[$dimension] = (string)$line[$dimension];
				}
			}

			// A rate typed on the line wins over the booking-date rate (REQ-BFX-003).
			$mapped = array_merge($mapped, self::typedRateFields(line: $line));
			array_push($lines, ...$this->splitJournalLine(mapped: $mapped, line: $line, shares: $shares));
		}//end foreach

		return [
			'header' => [
				'transactionNumber' => 'JE-' . (string)($entry['journalNumber'] ?? $sourceId),
				'postingDate' => (string)($entry['entryDate'] ?? date('Y-m-d')),
				'description' => (string)($entry['description'] ?? ('Journal entry ' . ($entry['journalNumber'] ?? $sourceId))),
				'journalType' => 'manual',
				'journalEntryId' => $sourceId,
			],
			'lines' => $lines,
		];
	}//end mapJournalEntry()

	/**
	 * A journal line on a partly deductible account, in its deductible and
	 * private shares (REQ-TVRD-004). With a `taxCode` the VAT on the private
	 * share moves from the input VAT account to the private-share account;
	 * without one the line's own amount is split and the entry's VAT lines
	 * are left as entered.
	 *
	 * @param array<string,mixed>     $mapped The mapped posting line.
	 * @param array<string,mixed>     $line   The journal entry line.
	 * @param DeductibleShareSplitter $shares The administration's deductible shares.
	 *
	 * @return list<array<string,mixed>> The posting lines; the mapped line alone at 100 percent.
	 *
	 * @spec openspec/changes/archive/2026-11-24-tax-vat-rates-and-deductibility/tasks.md#task-3.2
	 */
	private function splitJournalLine(array $mapped, array $line, DeductibleShareSplitter $shares): array {
		$percentage = $shares->percentage(line: $line);
		if ($percentage >= DeductibleShareSplitter::FULL) {
			return [$mapped];
		}

		$vat      = $this->vatStamper();
		$code     = $vat->purchaseTariff(line: $line);
		$vatCents = null;
		if ($code !== '' && $vat->isReverseCharge(code: $code) === false) {
			$vatCents = $vat->vatCents(baseCents: (int)$mapped['cents'], rate: $vat->ratePercentage(code: $code));
		}

		$split = $shares->split(costLine: $mapped, percentage: $percentage, vatCents: $vatCents);
		$out   = $split['lines'];
		if ($split['privateVat'] !== 0) {
			$out[] = [
				'accountNumber' => $this->account(key: self::CFG_INPUT_VAT_ACCOUNT),
				'side' => self::OPPOSITE_SIDE[(string)$mapped['side']] ?? 'credit',
				'cents' => $split['privateVat'],
				'description' => (string)$mapped['description'] . ' VAT not deductible',
			] + $vat->stamp(code: $code, kind: 'vat', purchase: true);
		}

		// The shares keep the line's dimensions and typed rate.
		$carried = array_intersect_key($mapped, array_flip(self::LINE_DIMENSIONS)) + self::typedRateFields(line: $line);
		return array_map(static fn (array $posting): array => $posting + $carried, $out);
	}//end splitJournalLine()

	/**
	 * ARInvoice: receivables against revenue and output VAT (REQ-LPP-007).
	 *
	 * @param array<string,mixed> $invoice The ARInvoice.
	 * @param string $sourceId The ARInvoice id.
	 *
	 * @return array{header: array<string,mixed>, lines: list<array<string,mixed>>}
	 */
	private function mapArInvoice(array $invoice, string $sourceId): array {
		$number = (string)($invoice['invoiceNumber'] ?? $sourceId);
		$label = 'Sales invoice ' . $number;
		$revenue = $this->account(key: self::CFG_REVENUE_ACCOUNT);
		$advances = $this->account(key: self::CFG_ADVANCES_ACCOUNT);
		if ((string)(($invoice['downPayment'] ?? [])['kind'] ?? '') === 'down-payment') {
			// A down payment is not revenue until delivery: the advance is a liability (REQ-SDP-002).
			$revenue = $advances;
		}

		$lines = [
			[
				'accountNumber' => $this->account(key: self::CFG_AR_CONTROL_ACCOUNT),
				'side' => 'debit',
				'cents' => $this->cents(amount: ($invoice['grossAmount'] ?? 0)),
				'description' => $label,
				'subLedgerType' => 'ar',
				'subLedgerRef' => $sourceId,
			],
		];

		$invoiceLines = (array)($invoice['invoiceLines'] ?? []);
		if ($invoiceLines === []) {
			$lines[] = $this->revenueLine(account: $revenue, amount: ($invoice['netAmount'] ?? 0), description: $label);
		}

		// Each line carries its tariff and box; the VAT is booked per tariff (REQ-VBTW-004).
		$vat    = $this->vatStamper();
		$booked = $this->arInvoiceLineRows(invoiceLines: $invoiceLines, accounts: ['revenue' => $revenue, 'advances' => $advances], label: $label);
		array_push($lines, ...$booked['lines']);
		$groups = $booked['groups'];

		if ($invoiceLines !== []) {
			$documentLevel = $this->arDocumentLevelRows(invoice: $invoice, revenue: $revenue, label: $label, groups: $groups);
			array_push($lines, ...$documentLevel['lines']);
			$groups = $documentLevel['groups'];
		}

		$groups = $this->applyVatBreakdown(groups: $groups, breakdown: (array)($invoice['vatBreakdown'] ?? []));
		foreach ($vat->splitVat(groups: $groups, totalCents: $this->cents(amount: ($invoice['vatAmount'] ?? 0))) as $code => $cents) {
			$lines[] = [
				'accountNumber' => $this->account(key: self::CFG_OUTPUT_VAT_ACCOUNT),
				'side' => 'credit',
				'cents' => $cents,
				'description' => $label . ' VAT',
			] + $vat->stamp(code: (string)$code, kind: 'vat', purchase: false);
		}

		return [
			'header' => [
				'transactionNumber' => 'AR-' . $number,
				'postingDate' => (string)($invoice['invoiceDate'] ?? date('Y-m-d')),
				'description' => $label,
				'journalType' => 'ar-invoice',
			],
			'lines' => $lines,
		];
	}//end mapArInvoice()

	/**
	 * The revenue rows of an ARInvoice's lines and the VAT groups they build.
	 *
	 * @param array<int,mixed>      $invoiceLines The invoice lines.
	 * @param array<string,string>  $accounts     The `revenue` and `advances` account numbers.
	 * @param string                $label        The posting label.
	 *
	 * @return array{lines: list<array<string,mixed>>, groups: array<string,mixed>}
	 */
	private function arInvoiceLineRows(array $invoiceLines, array $accounts, string $label): array {
		$vat    = $this->vatStamper();
		$lines  = [];
		$groups = [];
		foreach ($invoiceLines as $line) {
			if (is_array($line) === false) {
				continue;
			}

			// A deduction line takes a down payment off: its negative net releases the advance (REQ-SDP-003).
			$lineAccount = $accounts['revenue'];
			if ((string)($line['downPaymentInvoiceId'] ?? '') !== '') {
				$lineAccount = $accounts['advances'];
			}

			$code    = $vat->saleTariff(line: $line);
			$lines[] = $this->revenueLine(
				account: $lineAccount,
				amount: ($line['netAmount'] ?? 0),
				description: (string)($line['itemName'] ?? $label)
			) + $vat->stamp(code: $code, kind: 'base', purchase: false);
			$base    = $this->cents(amount: ($line['netAmount'] ?? 0));
			$groups  = $this->addToVatGroup(
				groups: $groups,
				line: ['code' => $code, 'base' => $base, 'vat' => $vat->vatCents(baseCents: $base, rate: ($line['vatRate'] ?? null))]
			);
		}

		return ['lines' => $lines, 'groups' => $groups];
	}//end arInvoiceLineRows()

	/**
	 * The document-level charge and allowance rows of an ARInvoice.
	 *
	 * Charges add to revenue, allowances reduce it (EN 16931 BT-99 / BT-107).
	 * With one tariff on the invoice they sit at that tariff; with several no box is guessed.
	 *
	 * @param array<string,mixed> $invoice The ARInvoice.
	 * @param string              $revenue The revenue account number.
	 * @param string              $label   The posting label.
	 * @param array<string,mixed> $groups  The VAT groups built so far.
	 *
	 * @return array{lines: list<array<string,mixed>>, groups: array<string,mixed>}
	 */
	private function arDocumentLevelRows(array $invoice, string $revenue, string $label, array $groups): array {
		$vat  = $this->vatStamper();
		$only = '';
		if (count($groups) === 1) {
			$only = (string)array_key_first($groups);
		}

		$documentLevel = [
			$label . ' charges' => $this->cents(amount: ($invoice['chargesTotal'] ?? 0)),
			$label . ' allowances' => -$this->cents(amount: ($invoice['allowancesTotal'] ?? 0)),
		];
		$lines = [];
		foreach ($documentLevel as $description => $cents) {
			$lines[] = $this->revenueLine(account: $revenue, amount: ($cents / 100), description: $description)
				+ $vat->stamp(code: $only, kind: 'base', purchase: false);
			if ($only !== '') {
				$groups[$only]['base'] += $cents;
			}
		}

		return ['lines' => $lines, 'groups' => $groups];
	}//end arDocumentLevelRows()

	/**
	 * APInvoice: expense per line and input VAT against payables.
	 *
	 * @param array<string,mixed> $invoice The APInvoice.
	 * @param string $sourceId The APInvoice id.
	 *
	 * @return array{header: array<string,mixed>, lines: list<array<string,mixed>>}
	 */
	private function mapApInvoice(array $invoice, string $sourceId): array {
		$number = (string)($invoice['invoiceNumber'] ?? $sourceId);
		$label = 'Purchase invoice ' . $number;

		$lines      = [];
		$vat        = $this->vatStamper();
		$shares     = new DeductibleShareSplitter(
			objectService: $this->objectService,
			register: $this->register(),
			administrationId: (string)($invoice['administrationId'] ?? '')
		);
		$groups     = [];
		$reverse    = [];
		$privateVat = 0;
		foreach ((array)($invoice['lines'] ?? []) as $line) {
			if (is_array($line) === false) {
				throw new RuntimeException('A purchase invoice line is not an object.');
			}

			['code' => $code, 'cents' => $cents, 'split' => $split] = $this->apCostLine(line: $line, label: $label, shares: $shares);
			$isReverse = $vat->isReverseCharge(code: $code);
			array_push($lines, ...$split['lines']);
			$privateVat += $split['privateVat'];

			// A reverse-charged line's VAT is not on the supplier's invoice, so it takes no share of it:
			// the buyer self-assesses it at the line's own rate, else the general rate (design D1).
			if ($isReverse === true) {
				$rate = $vat->selfAssessedRate(line: $line);
				if ($rate !== null) {
					$reverse[$code] = (($reverse[$code] ?? 0.0) + (float)$vat->vatCents(baseCents: $cents, rate: $rate));
				}
			}

			if ($isReverse === false) {
				$groups = $this->addToVatGroup(groups: $groups, line: ['code' => $code, 'base' => $split['base'], 'vat' => $split['vat']]);
			}
		}//end foreach

		// Input VAT per tariff, in box 5b (REQ-VBTW-004), less the VAT booked on private shares.
		$inputVat = ($this->cents(amount: ($invoice['taxAmount'] ?? 0)) - $privateVat);
		foreach ($vat->splitVat(groups: $groups, totalCents: $inputVat) as $code => $cents) {
			$lines[] = [
				'accountNumber' => $this->account(key: self::CFG_INPUT_VAT_ACCOUNT),
				'side' => 'debit',
				'cents' => $cents,
				'description' => $label . ' VAT',
			] + $vat->stamp(code: (string)$code, kind: 'vat', purchase: true);
		}

		$lines   = array_merge($lines, $this->reverseChargePair(reverse: $reverse, label: $label));
		$lines[] = [
			'accountNumber' => $this->account(key: self::CFG_AP_CONTROL_ACCOUNT),
			'side' => 'credit',
			'cents' => $this->cents(amount: ($invoice['totalAmount'] ?? 0)),
			'description' => $label,
			'subLedgerType' => 'ap',
			'subLedgerRef' => $sourceId,
		];

		return [
			'header' => [
				'transactionNumber' => 'AP-' . $number,
				'postingDate' => (string)($invoice['invoiceDate'] ?? date('Y-m-d')),
				'description' => $label,
				'journalType' => 'ap-invoice',
			],
			'lines' => $lines,
		];
	}//end mapApInvoice()

	/**
	 * One purchase invoice cost line, split in its deductible share with its
	 * input VAT and, below 100 percent, the private share plus the VAT on it
	 * (REQ-TVRD-004). A reverse-charged line carries no VAT to split.
	 *
	 * @param array<string,mixed>     $line   The purchase invoice line.
	 * @param string                  $label  The document label.
	 * @param DeductibleShareSplitter $shares The administration's deductible shares.
	 *
	 * @return array{code: string, cents: int, split: array<string,mixed>}
	 */
	private function apCostLine(array $line, string $label, DeductibleShareSplitter $shares): array {
		$vat      = $this->vatStamper();
		$code     = $vat->purchaseTariff(line: $line);
		$cents    = $this->cents(amount: ($line['amount'] ?? 0));
		$vatCents = null;
		if ($vat->isReverseCharge(code: $code) === false) {
			$vatCents = $vat->vatCents(baseCents: $cents, rate: $vat->ratePercentage(code: $code));
		}

		$split = $shares->split(
			costLine: [
				'accountNumber' => (string)($line['accountNumber'] ?? ''),
				'side' => 'debit',
				'cents' => $cents,
				'description' => (string)($line['description'] ?? $label),
			] + $vat->stamp(code: $code, kind: 'base', purchase: true),
			percentage: $shares->percentage(line: $line),
			vatCents: $vatCents
		);

		return ['code' => $code, 'cents' => $cents, 'split' => $split];

	}//end apCostLine()

	/**
	 * The VAT a supplier did not charge on a reverse-charged purchase, booked
	 * twice per tariff: deducted in 5b and owed in the tariff's own box (2a,
	 * 4a or 4b), so the net is nil and the return shows both (REQ-VBTW-004,
	 * design D1). The rate is the line's own, else the general rate
	 * ({@see VatLineStamper::selfAssessedRate()}); without a rate to book it
	 * at, nothing is booked and the return's reverse-charge check names the
	 * purchase.
	 *
	 * @param array<string,float> $reverse The unrounded self-assessed VAT in cents per tariff code.
	 * @param string              $label   The document label.
	 *
	 * @return list<array<string,mixed>>
	 *
	 * @spec openspec/changes/tax-vat-return-from-books/tasks.md#task-1.2
	 */
	private function reverseChargePair(array $reverse, string $label): array {
		$vat   = $this->vatStamper();
		$lines = [];
		foreach ($reverse as $code => $unrounded) {
			$cents = (int)round($unrounded);
			if ($cents === 0) {
				continue;
			}

			$lines[] = [
				'accountNumber' => $this->account(key: self::CFG_INPUT_VAT_ACCOUNT),
				'side' => 'debit',
				'cents' => $cents,
				'description' => $label . ' reverse-charged VAT deducted',
			] + $vat->stamp(code: (string)$code, kind: 'vat', purchase: true);
			$lines[] = [
				'accountNumber' => $this->account(key: self::CFG_OUTPUT_VAT_ACCOUNT),
				'side' => 'credit',
				'cents' => $cents,
				'description' => $label . ' reverse-charged VAT owed',
			] + $vat->stampOwed(code: (string)$code);
		}

		return $lines;
	}//end reverseChargePair()

	/**
	 * Book a foreign-currency posting at its rate: each line's amount becomes
	 * the base amount and carries the rate snapshot (REQ-BFX-001..003).
	 *
	 * Lines of a posting in the administration's base currency, or with no
	 * currency, are returned untouched. A line with a typed rate is booked at
	 * it as source manual and needs a reason; the others at the booking-date
	 * rate the resolver picks, which refuses when there is none.
	 *
	 * @param array<string,mixed> $booking  `lines` (normalised, in transaction cents), `header`, and
	 *                                      `keepBalanced`: whether the base amounts must balance.
	 * @param string              $currency The posting's ISO 4217 currency, upper case.
	 *
	 * @return array{lines:array<int,array<string,mixed>>,header:array<string,mixed>,keepBalanced:bool}
	 *
	 * @throws RuntimeException When a rate is missing, a typed rate is invalid or has no reason, or rounding unbalances the entry.
	 *
	 * @spec openspec/changes/archive/2026-11-24-banking-fx-at-booking/tasks.md#task-2.1
	 */
	private function bookAtRate(array $booking, string $currency): array {
		$administrationId = (string)$booking['header']['administrationId'];
		$base = $this->foreignBase(currency: $currency, administrationId: $administrationId);
		if ($base === null) {
			return $booking;
		}

		$this->booking     = [
			'currency' => $currency,
			'base' => $base,
			'date' => substr((string)$booking['header']['postingDate'], 0, 10),
			'administrationId' => $administrationId,
		];
		$this->bookingRate = null;
		foreach ($booking['lines'] as $index => $line) {
			$booking['lines'][$index] = $this->bookedLine(line: $line, number: ($index + 1));
		}

		if ($booking['keepBalanced'] === true) {
			$this->assertBalancedInBase(lines: $booking['lines'], label: (string)$booking['header']['description']);
		}

		$booking['header']['currency'] = $base;
		return $booking;

	}//end bookAtRate()

	/**
	 * The administration's base currency when the posting is in another one, else null.
	 *
	 * @param string $currency         The posting's currency, upper case; '' when it names none.
	 * @param string $administrationId The administration.
	 *
	 * @return string|null The base currency to book in, or null to leave the posting as it is.
	 *
	 * @spec openspec/changes/archive/2026-11-24-banking-fx-at-booking/tasks.md#task-2.1
	 */
	private function foreignBase(string $currency, string $administrationId): ?string {
		if ($currency === '') {
			return null;
		}

		$base = $this->fxResolver()->baseCurrencyFor(administrationId: $administrationId);
		if ($currency === $base) {
			return null;
		}

		return $base;

	}//end foreignBase()

	/**
	 * One line booked at its rate: the amount in base cents, the rate snapshot under `fx`.
	 *
	 * @param array<string,mixed> $line   The line, in transaction cents.
	 * @param int                 $number Its 1-based position, for the messages.
	 *
	 * @return array<string,mixed>
	 *
	 * @throws RuntimeException When the typed rate is invalid or no booking-date rate exists.
	 *
	 * @spec openspec/changes/archive/2026-11-24-banking-fx-at-booking/tasks.md#task-2.1
	 */
	private function bookedLine(array $line, int $number): array {
		$snapshot  = ($this->typedRate(line: $line, number: $number) ?? $this->bookingDateRate());
		$baseCents = FxAtBookingResolver::toBaseCents(cents: (int)$line['cents'], rate: $snapshot['rate']);
		$line['fx'] = [
			'transactionAmount' => (int)$line['cents'],
			'transactionCurrency' => $this->booking['currency'],
			'baseCurrencyAmount' => $baseCents,
			'baseCurrency' => $this->booking['base'],
			'fxRate' => $snapshot['rate'],
			'fxRateSource' => $snapshot['source'],
			'fxRateDate' => $snapshot['date'],
		];
		$line['cents'] = $baseCents;
		unset($line['typedFxRate'], $line['fxRateReason']);
		return $line;

	}//end bookedLine()

	/**
	 * The booking-date rate of the posting being booked, looked up once.
	 *
	 * @return array{rate:float,source:string,date:string}
	 *
	 * @throws RuntimeException When no usable rate exists.
	 *
	 * @spec openspec/changes/archive/2026-11-24-banking-fx-at-booking/tasks.md#task-2.1
	 */
	private function bookingDateRate(): array {
		$this->bookingRate ??= $this->fxResolver()->resolve(
			transactionCurrency: $this->booking['currency'],
			baseCurrency: $this->booking['base'],
			date: $this->booking['date'],
			administrationId: $this->booking['administrationId']
		);

		return $this->bookingRate;

	}//end bookingDateRate()

	/**
	 * The snapshot of a rate typed on the line, or null when none is typed.
	 *
	 * @param array<string,mixed> $line   The line.
	 * @param int                 $number Its 1-based position, for the message.
	 *
	 * @return array{rate:float,source:string,date:string}|null
	 *
	 * @throws RuntimeException When the typed rate is not positive or has no reason.
	 *
	 * @spec openspec/changes/archive/2026-11-24-banking-fx-at-booking/tasks.md#task-2.2
	 */
	private function typedRate(array $line, int $number): ?array {
		if (array_key_exists('typedFxRate', $line) === false) {
			return null;
		}

		self::assertTypedRate(line: $line, number: $number);
		return ['rate' => (float)$line['typedFxRate'], 'source' => 'manual', 'date' => $this->booking['date']];

	}//end typedRate()

	/**
	 * Refuse a typed rate that is not a positive number or has no reason.
	 *
	 * @param array<string,mixed> $line   The line, carrying `typedFxRate`.
	 * @param int                 $number Its 1-based position, for the message.
	 *
	 * @return void
	 *
	 * @throws RuntimeException When the typed rate is not positive or has no reason.
	 *
	 * @spec openspec/changes/archive/2026-11-24-banking-fx-at-booking/tasks.md#task-2.2
	 */
	private static function assertTypedRate(array $line, int $number): void {
		if (is_numeric($line['typedFxRate']) === false || (float)$line['typedFxRate'] <= 0.0) {
			throw new RuntimeException(sprintf('The exchange rate typed on line %d must be a positive number.', $number));
		}

		if (trim((string)($line['fxRateReason'] ?? '')) === '') {
			throw new RuntimeException(sprintf('The exchange rate typed on line %d needs a reason.', $number));
		}

	}//end assertTypedRate()

	/**
	 * The typed-rate fields a journal-entry line carries to booking, or none.
	 *
	 * @param array<string,mixed> $line The journal-entry line.
	 *
	 * @return array<string,mixed> `typedFxRate` and `fxRateReason`, or empty when no rate is typed.
	 *
	 * @spec openspec/changes/archive/2026-11-24-banking-fx-at-booking/tasks.md#task-2.2
	 */
	private static function typedRateFields(array $line): array {
		$rate = ($line['fxRate'] ?? null);
		if ($rate === null || $rate === '') {
			return [];
		}

		return ['typedFxRate' => $rate, 'fxRateReason' => (string)($line['fxRateReason'] ?? '')];

	}//end typedRateFields()

	/**
	 * The rate snapshot columns a booked line writes onto its GL line.
	 *
	 * @param array<string,mixed> $line The booked line.
	 *
	 * @return array<string,mixed>
	 *
	 * @spec openspec/changes/archive/2026-11-24-banking-fx-at-booking/tasks.md#task-2.1
	 */
	private static function fxColumns(array $line): array {
		$fx = array_intersect_key((array)($line['fx'] ?? []), array_flip(self::FX_FIELDS));
		return array_filter($fx, static fn (mixed $value): bool => $value !== null);

	}//end fxColumns()

	/**
	 * Refuse when the base amounts no longer balance after rounding, naming the difference.
	 *
	 * @param array<int,array<string,mixed>> $lines The lines in base cents.
	 * @param string                         $label The posting's description.
	 *
	 * @return void
	 *
	 * @throws RuntimeException When debit and credit differ.
	 *
	 * @spec openspec/changes/archive/2026-11-24-banking-fx-at-booking/tasks.md#task-2.1
	 */
	private function assertBalancedInBase(array $lines, string $label): void {
		$debit  = 0;
		$credit = 0;
		foreach ($lines as $line) {
			if ($line['side'] === 'debit') {
				$debit += (int)$line['cents'];
				continue;
			}

			$credit += (int)$line['cents'];
		}

		if ($debit !== $credit) {
			throw new RuntimeException(
				sprintf(
					'%s does not balance in %s after booking at the exchange rate: debit %.2f, credit %.2f, difference %.2f. '
					. 'Type the rate on the lines or correct the amounts.',
					$label,
					$this->booking['base'],
					($debit / 100),
					($credit / 100),
					(abs($debit - $credit) / 100)
				)
			);
		}

	}//end assertBalancedInBase()

	/**
	 * The booking-date rate resolver, built on first use when not injected.
	 *
	 * @return FxAtBookingResolver
	 */
	private function fxResolver(): FxAtBookingResolver {
		if ($this->fxResolver === null) {
			$this->fxResolver = new FxAtBookingResolver(objectService: $this->objectService, appConfig: $this->appConfig);
		}

		return $this->fxResolver;

	}//end fxResolver()

	/**
	 * The tariff, box and VAT split for this posting.
	 *
	 * @return VatLineStamper
	 */
	private function vatStamper(): VatLineStamper {
		if ($this->vatStamper === null) {
			$this->vatStamper = new VatLineStamper(objectService: $this->objectService, register: $this->register());
		}

		return $this->vatStamper;
	}//end vatStamper()

	/**
	 * Add a line's base and VAT to its tariff's group.
	 *
	 * @param array<string, array{base: int, vat: float|null}> $groups The groups so far, in document order.
	 * @param array{code: string, base: int, vat: float|null}  $line   The tariff code, empty for a line without one
	 *                                                                 ('code'), the line's base ('base') and its VAT,
	 *                                                                 null when its rate is unknown ('vat').
	 *
	 * @return array<string, array{base: int, vat: float|null}>
	 *
	 * @spec openspec/changes/tax-vat-return-from-books/tasks.md#task-1.2
	 */
	private function addToVatGroup(array $groups, array $line): array {
		$code     = (string)$line['code'];
		$vatCents = $line['vat'];
		$group    = ($groups[$code] ?? ['base' => 0, 'vat' => null]);
		$group['base'] += (int)$line['base'];
		if ($vatCents !== null) {
			$group['vat'] = (($group['vat'] ?? 0.0) + (float)$vatCents);
		}

		$groups[$code] = $group;
		return $groups;
	}//end addToVatGroup()

	/**
	 * Take the VAT a sales invoice says it charged per tariff (EN 16931 BG-23)
	 * over a recalculation.
	 *
	 * @param array<string, array{base: int, vat: float|null}> $groups    The groups.
	 * @param array<int|string, mixed>                         $breakdown The invoice's vatBreakdown.
	 *
	 * @return array<string, array{base: int, vat: float|null}>
	 *
	 * @spec openspec/changes/tax-vat-return-from-books/tasks.md#task-1.2
	 */
	private function applyVatBreakdown(array $groups, array $breakdown): array {
		$charged = [];
		foreach ($breakdown as $group) {
			if (is_array($group) === false) {
				continue;
			}

			$code = $this->vatStamper()->saleTariff(line: ['vatCategory' => ($group['category'] ?? ''), 'vatRate' => ($group['rate'] ?? null)]);
			if ($code !== '' && isset($groups[$code]) === true) {
				$charged[$code] = (($charged[$code] ?? 0) + $this->cents(amount: ($group['taxAmount'] ?? 0)));
			}
		}

		foreach ($charged as $code => $cents) {
			$groups[$code]['vat'] = (float)$cents;
		}

		return $groups;
	}//end applyVatBreakdown()

	/**
	 * A revenue credit line.
	 *
	 * @param string $account The revenue account.
	 * @param mixed $amount The amount in euros (negative flips it to a debit).
	 * @param string $description The line description.
	 *
	 * @return array<string,mixed>
	 */
	private function revenueLine(string $account, mixed $amount, string $description): array {
		return [
			'accountNumber' => $account,
			'side' => 'credit',
			'cents' => $this->cents(amount: $amount),
			'description' => $description,
		];
	}//end revenueLine()

	/**
	 * Drop zero lines and turn a negative amount into a positive one on the
	 * other side, so every written GLLine carries a positive amount.
	 *
	 * @param list<array<string,mixed>> $lines The mapped lines.
	 *
	 * @return list<array<string,mixed>>
	 */
	private function normaliseLines(array $lines): array {
		$out = [];
		foreach ($lines as $line) {
			$cents = (int)$line['cents'];
			if ($cents === 0) {
				continue;
			}

			if (in_array($line['side'], ['debit', 'credit'], true) === false) {
				throw new RuntimeException(sprintf('A posting line has side "%s"; it must be debit or credit.', (string)$line['side']));
			}

			if ((string)$line['accountNumber'] === '') {
				throw new RuntimeException('A posting line has no account number.');
			}

			if ($cents < 0) {
				$line['side'] = self::OPPOSITE_SIDE[$line['side']];
				$cents = -$cents;
			}

			$line['cents'] = $cents;
			$out[] = $line;
		}

		return $out;
	}//end normaliseLines()

	/**
	 * Refuse a posting whose debits and credits differ, or that is empty.
	 *
	 * @param list<array<string,mixed>> $lines The normalised lines.
	 * @param string $label What is being posted, for the message.
	 *
	 * @return void
	 *
	 * @throws RuntimeException When the posting does not balance.
	 */
	private function assertBalanced(array $lines, string $label): void {
		$debit = 0;
		$credit = 0;
		foreach ($lines as $line) {
			if ($line['side'] === 'debit') {
				$debit += (int)$line['cents'];
				continue;
			}

			$credit += (int)$line['cents'];
		}

		if ($debit === 0 || $debit !== $credit) {
			throw new RuntimeException(
				sprintf(
					'%s is not balanced and was not posted: debit %.2f, credit %.2f.',
					$label,
					($debit / 100),
					($credit / 100)
				)
			);
		}
	}//end assertBalanced()

	/**
	 * Write the transaction and its lines; undo the header when a line fails,
	 * so a failed post leaves no half-written transaction behind.
	 *
	 * @param array<string,mixed> $header The GLTransaction header.
	 * @param list<array<string,mixed>> $lines The normalised lines.
	 * @param string $sourceId The source id, for the log.
	 *
	 * @return string The new GLTransaction id.
	 */
	private function write(array $header, array $lines, string $sourceId): string {
		$register = $this->register();
		$transactionId = $this->idOf(
			saved: $this->objectService->saveObject(
				object: $header,
				options: new ObjectSaveOptions(target: new ObjectFindTarget(register: $register, schema: 'GLTransaction'))
			)->jsonSerialize()
		);
		if ($transactionId === '') {
			throw new RuntimeException(sprintf('The ledger transaction for %s was not saved.', (string)$header['sourceReference']));
		}

		$written = [];
		try {
			foreach ($lines as $index => $line) {
				$row = [
					'transactionId' => $transactionId,
					'lineNumber' => ($index + 1),
					'accountNumber' => (string)$line['accountNumber'],
					'side' => (string)$line['side'],
					'amount' => round(((int)$line['cents'] / 100), 2),
					'currency' => (string)$header['currency'],
					'periodId' => (string)$header['periodId'],
					'administrationId' => (string)$header['administrationId'],
					'description' => (string)($line['description'] ?? ''),
				];
				foreach (self::LINE_DIMENSIONS as $dimension) {
					if (isset($line[$dimension]) === true) {
						$row[$dimension] = (string)$line[$dimension];
					}
				}

				foreach (['vatTariffCode', 'vatReturnBox', 'vatAmountKind', 'taxTreatment'] as $vatField) {
					if (isset($line[$vatField]) === true) {
						$row[$vatField] = (string)$line[$vatField];
					}
				}

				$row = array_merge($row, self::fxColumns(line: $line));

				if (isset($line['subLedgerType']) === true) {
					$row['subLedgerType'] = (string)$line['subLedgerType'];
					$row['subLedgerRef'] = (string)$line['subLedgerRef'];
				}

				$written[] = $this->idOf(
					saved: $this->objectService->saveObject(
						object: $row,
						options: new ObjectSaveOptions(target: new ObjectFindTarget(register: $register, schema: 'GLLine'))
					)->jsonSerialize()
				);
			}//end foreach
		} catch (\Throwable $e) {
			$this->rollBack(transactionId: $transactionId, lineIds: $written);
			$this->logger->error(
				'MaterialiseGlTransactionAction: a GL line failed; the transaction was withdrawn',
				['sourceId' => $sourceId, 'transactionId' => $transactionId, 'exception' => $e->getMessage()]
			);
			throw new RuntimeException(message: 'The ledger transaction could not be written: ' . $e->getMessage(), previous: $e);
		}//end try

		return $transactionId;
	}//end write()

	/**
	 * Remove a partially written transaction and its lines, best effort.
	 *
	 * @param string $transactionId The GLTransaction id.
	 * @param list<string> $lineIds The GLLine ids already written.
	 *
	 * @return void
	 */
	private function rollBack(string $transactionId, array $lineIds): void {
		$register = $this->register();
		foreach (array_filter($lineIds) as $lineId) {
			try {
				$this->objectService->deleteObject(
					new ObjectDeletion(uuid: $lineId, target: new ObjectFindTarget(register: $register, schema: 'GLLine'))
				);
			} catch (\Throwable $e) {
				$this->logger->error('MaterialiseGlTransactionAction: could not withdraw GL line ' . $lineId, ['exception' => $e->getMessage()]);
			}
		}

		try {
			$this->objectService->deleteObject(
				new ObjectDeletion(uuid: $transactionId, target: new ObjectFindTarget(register: $register, schema: 'GLTransaction'))
			);
		} catch (\Throwable $e) {
			$this->logger->error('MaterialiseGlTransactionAction: could not withdraw GL transaction ' . $transactionId, ['exception' => $e->getMessage()]);
		}
	}//end rollBack()

	/**
	 * The id of a GLTransaction already booked for this source, or ''.
	 *
	 * @param string $sourceReference `<Schema>:<id>`.
	 *
	 * @return string
	 */
	private function findExistingTransaction(string $sourceReference): string {
		$rows = $this->objectService
			->setRegister($this->register())
			->setSchema('GLTransaction')
			->findAll(['filters' => ['sourceReference' => $sourceReference], 'limit' => 1]);

		foreach ($rows as $row) {
			$data = $row;
			if (is_object($row) === true && method_exists($row, 'jsonSerialize') === true) {
				$data = $row->jsonSerialize();
			}

			if (is_array($data) === true && ($data['sourceReference'] ?? null) === $sourceReference) {
				return $this->idOf(saved: $data);
			}
		}

		return '';
	}//end findExistingTransaction()

	/**
	 * The fiscal period id: the source's own, else YYYY-MM of the posting date.
	 *
	 * @param array<string,mixed> $object The source.
	 * @param string $postingDate The posting date.
	 *
	 * @return string
	 */
	private function periodId(array $object, string $postingDate): string {
		$own = (string)($object['periodId'] ?? '');
		if ($own !== '') {
			return $own;
		}

		if (preg_match('/^(\d{4})-(\d{2})/', $postingDate, $matches) === 1) {
			return $matches[1] . '-' . $matches[2];
		}

		return date('Y-m');
	}//end periodId()

	/**
	 * An amount in euros as integer cents.
	 *
	 * @param mixed $amount The amount.
	 *
	 * @return int
	 */
	private function cents(mixed $amount): int {
		if (is_numeric($amount) === false) {
			return 0;
		}

		return Cents::of(amount: $amount);
	}//end cents()

	/**
	 * The id of a saved or found object.
	 *
	 * @param mixed $saved The serialised object.
	 *
	 * @return string
	 */
	private function idOf(mixed $saved): string {
		if (is_array($saved) === false) {
			return '';
		}

		return (string)($saved['id'] ?? ($saved['@self']['id'] ?? ''));
	}//end idOf()

	/**
	 * A configured account number, falling back to the RGS 3.5 MKB default.
	 *
	 * @param string $key The app-config key.
	 *
	 * @return string
	 */
	private function account(string $key): string {
		$configured = trim($this->appConfig->getValueString(AppIdentity::APP_ID, $key, ''));
		if ($configured !== '') {
			return $configured;
		}

		return self::DEFAULT_ACCOUNTS[$key];
	}//end account()

	/**
	 * The posting user id, `system` outside a session.
	 *
	 * @return string
	 */
	private function actor(): string {
		$user = $this->userSession?->getUser();
		if ($user === null) {
			return 'system';
		}

		return $user->getUID();
	}//end actor()

	/**
	 * The configured register slug.
	 *
	 * @return string
	 */
	private function register(): string {
		return RegisterSlug::of(config: $this->appConfig);
	}//end register()
}//end class
