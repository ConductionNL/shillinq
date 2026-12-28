<?php

/**
 * Shillinq DownPaymentService
 *
 * A down payment on an order is an ARInvoice of type code 386 for part of the
 * order, split over the order's VAT rates in proportion; the final invoice of
 * the order takes every issued down payment off as negative lines at the down
 * payment's own net and VAT (sales-down-payments REQ-SDP-001, REQ-SDP-003,
 * REQ-SDP-004, REQ-SDP-005). The posting of both is MaterialiseGlTransactionAction's;
 * the check and the stamp on issue run through DownPaymentGuard.
 *
 * Amounts are computed in whole cents, so the final invoice's VAT is the
 * order's VAT minus what the down payments charged, to the cent.
 *
 * @category Service
 * @package  OCA\Shillinq\Service\Sales
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/bookkeeping-accounts-receivable-core/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Service\Sales;

use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectPatch;
use OCA\Shillinq\Kernel\Contracts\DownPaymentServiceInterface;
use OCA\Shillinq\Service\RegisterLocation;
use OCA\Shillinq\Util\ObjectIdentifier;
use OCP\IL10N;
use OutOfBoundsException;
use Psr\Log\LoggerInterface;
use OCA\Shillinq\Kernel\Exception\DownPaymentRefusedException;
use OCA\Shillinq\Support\Cents;

/**
 * Raises down payments on an order and deducts them on its final invoice.
 *
 * @spec openspec/specs/bookkeeping-accounts-receivable-core/spec.md
 *
 * @SuppressWarnings(PHPMD.ExcessiveClassComplexity) Raise, deduct, check and stamp share one set of amount rules.
 * @SuppressWarnings(PHPMD.TooManyMethods) The total is the sum of small private steps; each method stays under the method thresholds.
 */
class DownPaymentService implements DownPaymentServiceInterface {
	/**
	 * UNTDID 1001 code of a prepayment invoice.
	 *
	 * @var string
	 */
	public const TYPE_CODE = '386';

	/**
	 * States in which a down payment has been issued and can be deducted.
	 *
	 * @var list<string>
	 */
	private const DEDUCTIBLE_STATES = ['issued', 'paid', 'overdue', 'disputed'];

	/**
	 * The EN 16931 specification identifier (BT-24) a down payment states.
	 *
	 * @var string
	 */
	private const SPECIFICATION_ID = 'urn:cen.eu:en16931:2017';

	/**
	 * Constructor.
	 *
	 * @param ObjectServiceInterface $objectService OpenRegister's object surface.
	 * @param RegisterLocation        $registerLocation Where the register lives (slug + OpenRegister availability).
	 * @param IL10N                  $l10n          Line texts on the invoice.
	 * @param LoggerInterface        $logger        Logger.
	 * @param InvoiceParties         $parties       The seller and buyer fields an issued invoice states.
	 */
	public function __construct(
		private readonly ObjectServiceInterface $objectService,
		private readonly RegisterLocation $registerLocation,
		private readonly IL10N $l10n,
		private readonly LoggerInterface $logger,
		private readonly InvoiceParties $parties=new InvoiceParties(),
	) {

	}//end __construct()

	/**
	 * Read an ARInvoice by uuid or invoice number.
	 *
	 * @param string $invoiceId The uuid or number.
	 *
	 * @return array<string,mixed>
	 *
	 * @throws OutOfBoundsException When there is no such invoice.
	 *
	 * @spec openspec/specs/bookkeeping-accounts-receivable-core/spec.md
	 */
	public function findInvoice(string $invoiceId): array {
		$invoice = ObjectIdentifier::findOne(scoped: $this->scoped(schema: 'ARInvoice'), id: $invoiceId, fallbackProperty: 'invoiceNumber');
		if ($invoice === null) {
			throw new OutOfBoundsException('invoice ' . $invoiceId . ' not found');
		}

		return (ObjectIdentifier::recordWithId(candidate: $invoice) ?? $invoice);

	}//end findInvoice()

	/**
	 * Raise a draft down-payment invoice on an order (REQ-SDP-001).
	 *
	 * @param array<string,mixed> $request administrationId, customerId, orderReference, orderLabel,
	 *                                     orderVatBreakdown (when shillinq cannot read the order),
	 *                                     percentage or amount, invoiceNumber, invoiceDate, dueDate.
	 *
	 * @return array<string,mixed> The saved draft invoice.
	 *
	 * @throws DownPaymentRefusedException When the request cannot make a down payment.
	 *
	 * @spec openspec/specs/bookkeeping-accounts-receivable-core/spec.md
	 */
	public function raise(array $request): array {
		$order = $this->orderOf(request: $request);
		$lines = $this->downPaymentLines(
			breakdown: $order['breakdown'],
			order: ['cents' => $order['cents'], 'targetCents' => $order['targetCents'], 'label' => $order['label']]
		);
		$invoice = array_merge(
			$this->draftHead(request: $request, order: $order + ['lines' => $lines]),
			self::totalsOf(lines: $lines),
			// The parties and specification the issue guard checks (EN 16931
			// BT-24, BG-4, BG-7), as a quick draft states them: without them a
			// raised down payment could never be issued, and so never deducted.
			['specificationId' => self::SPECIFICATION_ID],
			$this->partiesOf(order: $order)
		);

		return $this->saveRaised(invoice: $invoice, orderReference: $order['reference']);

	}//end raise()

	/**
	 * The order a down-payment request names, with its figures.
	 *
	 * @param array<string,mixed> $request The raise request.
	 *
	 * @return array<string,mixed> administrationId, customerId, reference, breakdown, cents,
	 *                             percentage, amount, targetCents and label.
	 *
	 * @throws DownPaymentRefusedException When the request names no order or no parties.
	 */
	private function orderOf(array $request): array {
		$ids = self::orderIds(request: $request);
		$order = $this->readOrder(orderReference: $ids['reference'], administrationId: $ids['administrationId']);
		$breakdown = self::orderBreakdown(order: $order, request: $request);

		return $ids + ['breakdown' => $breakdown] + self::askedFigures(request: $request, breakdown: $breakdown) + [
			'label' => self::orderLabelFor(request: $request, order: $order, orderReference: $ids['reference']),
		];

	}//end orderOf()

	/**
	 * The administration, customer and order a request names, all required.
	 *
	 * @param array<string,mixed> $request The raise request.
	 *
	 * @return array{administrationId: string, customerId: string, reference: string} The trimmed ids.
	 *
	 * @throws DownPaymentRefusedException When one is missing.
	 */
	private static function orderIds(array $request): array {
		$ids = [
			'administrationId' => trim((string)($request['administrationId'] ?? '')),
			'customerId' => trim((string)($request['customerId'] ?? '')),
			'reference' => trim((string)($request['orderReference'] ?? '')),
		];
		self::requireOrderParties(administrationId: $ids['administrationId'], customerId: $ids['customerId'], orderReference: $ids['reference']);

		return $ids;

	}//end orderIds()

	/**
	 * The order total and the share of it asked for, in cents.
	 *
	 * @param array<string,mixed>            $request   The raise request.
	 * @param array<int,array<string,mixed>> $breakdown The order's net per VAT rate.
	 *
	 * @return array{cents: int, percentage: float|null, amount: float|null, targetCents: int} The figures.
	 *
	 * @throws DownPaymentRefusedException When the request asks nothing, or more than the order.
	 */
	private static function askedFigures(array $request, array $breakdown): array {
		$orderCents = array_sum(array_column($breakdown, 'cents'));
		$percentage = self::numberOrNull(value: $request['percentage'] ?? null);
		$amount = self::numberOrNull(value: $request['amount'] ?? null);

		return [
			'cents' => $orderCents,
			'percentage' => $percentage,
			'amount' => $amount,
			'targetCents' => self::targetCents(orderCents: $orderCents, percentage: $percentage, amount: $amount),
		];

	}//end askedFigures()

	/**
	 * The draft invoice's head, lines and down-payment block, in the stored key order.
	 *
	 * @param array<string,mixed> $request The raise request.
	 * @param array<string,mixed> $order   The order, from orderOf(), with its 'lines'.
	 *
	 * @return array<string,mixed> The invoice before its totals and parties.
	 */
	private function draftHead(array $request, array $order): array {
		$invoiceDate = self::dateOr(value: $request['invoiceDate'] ?? null, fallback: gmdate('Y-m-d'));
		$given = (string)($request['invoiceNumber'] ?? '');
		$number = $this->invoiceNumber(given: $given, administrationId: $order['administrationId'], invoiceDate: $invoiceDate);

		return [
			'administrationId' => $order['administrationId'],
			'customerId' => $order['customerId'],
			'invoiceNumber' => $number,
			'invoiceDate' => $invoiceDate,
		] + self::draftTerms(request: $request, invoiceDate: $invoiceDate) + [
			'invoiceLines' => $order['lines'],
			'downPayment' => self::downPaymentBlock(order: $order),
		];

	}//end draftHead()

	/**
	 * The due date, period and fixed kind of a draft down-payment invoice.
	 *
	 * @param array<string,mixed> $request     The raise request.
	 * @param string              $invoiceDate The invoice date.
	 *
	 * @return array<string,mixed> dueDate, periodId, currency, lifecycleState, invoiceType, invoiceTypeCode.
	 */
	private static function draftTerms(array $request, string $invoiceDate): array {
		return [
			'dueDate' => self::dateOr(value: $request['dueDate'] ?? null, fallback: gmdate('Y-m-d', ((int)strtotime($invoiceDate) + (14 * 86400)))),
			'periodId' => substr($invoiceDate, 0, 7),
			'currency' => 'EUR',
			'lifecycleState' => 'draft',
			'invoiceType' => 'standard',
			'invoiceTypeCode' => self::TYPE_CODE,
		];

	}//end draftTerms()

	/**
	 * The invoice's downPayment block: the order it is on and what was asked.
	 *
	 * A nested null fails the validator (nullable is not honoured below the
	 * top level), so an absent percentage or amount is left out.
	 *
	 * @param array<string,mixed> $order The order, from orderOf().
	 *
	 * @return array<string,mixed> The block.
	 */
	private static function downPaymentBlock(array $order): array {
		return array_filter(
			[
				'kind' => 'down-payment',
				'orderReference' => $order['reference'],
				'orderLabel' => $order['label'],
				'orderNetTotal' => self::euros(cents: $order['cents']),
				'orderVatBreakdown' => self::netPerRate(breakdown: $order['breakdown']),
				'percentage' => $order['percentage'],
				'amount' => $order['amount'],
			],
			static fn (mixed $value): bool => $value !== null
		);

	}//end downPaymentBlock()

	/**
	 * The order's net per VAT rate in euros, as the downPayment block states it.
	 *
	 * @param array<int,array<string,mixed>> $breakdown The order's net per VAT rate, in cents.
	 *
	 * @return array<int,array{rate: mixed, net: float}> The rates.
	 */
	private static function netPerRate(array $breakdown): array {
		return array_map(
			static fn (array $rate): array => ['rate' => $rate['rate'], 'net' => self::euros(cents: $rate['cents'])],
			$breakdown
		);

	}//end netPerRate()

	/**
	 * The seller and buyer of the down payment, from the stored administration and customer.
	 *
	 * @param array<string,mixed> $order The order, from orderOf().
	 *
	 * @return array<string,mixed> The seller and buyer fields.
	 */
	private function partiesOf(array $order): array {
		return array_merge(
			$this->parties->seller(
				administration: $this->stored(schema: 'Administration', id: $order['administrationId'], fallbackProperty: 'administrationCode')
			),
			$this->parties->buyer(customer: $this->stored(schema: 'CustomerMaster', id: $order['customerId'], fallbackProperty: 'customerId'))
		);

	}//end partiesOf()

	/**
	 * Save the draft and log it.
	 *
	 * @param array<string,mixed> $invoice        The draft invoice.
	 * @param string              $orderReference The order it is on.
	 *
	 * @return array<string,mixed> The invoice with its id.
	 */
	private function saveRaised(array $invoice, string $orderReference): array {
		$saved = ObjectIdentifier::recordWithId(candidate: $this->scoped(schema: 'ARInvoice')->saveObject($invoice));
		$invoice['id'] = (string)($saved['id'] ?? '');
		$this->logger->info(
			'DownPaymentService: down payment raised',
			['invoiceId' => $invoice['id'], 'orderReference' => $orderReference, 'net' => $invoice['netAmount']]
		);

		return $invoice;

	}//end saveRaised()

	/**
	 * Refuse a down payment without an administration, a customer or an order.
	 *
	 * @param string $administrationId The trimmed administrationId.
	 * @param string $customerId       The trimmed customerId.
	 * @param string $orderReference   The trimmed orderReference.
	 *
	 * @return void
	 *
	 * @throws DownPaymentRefusedException When one of them is empty.
	 *
	 * @spec openspec/specs/bookkeeping-accounts-receivable-core/spec.md
	 */
	private static function requireOrderParties(string $administrationId, string $customerId, string $orderReference): void {
		if ($administrationId === '' || $customerId === '' || $orderReference === '') {
			throw new DownPaymentRefusedException(template: 'Choose the customer and the order.');
		}
	}//end requireOrderParties()

	/**
	 * The order's net totals per VAT rate: read from the order, else as given in the request.
	 *
	 * @param array<string,mixed> $order   The order as readOrder() returns it.
	 * @param array<string,mixed> $request The raise request.
	 *
	 * @return array<mixed> The breakdown.
	 *
	 * @throws DownPaymentRefusedException When neither source has a breakdown.
	 *
	 * @spec openspec/specs/bookkeeping-accounts-receivable-core/spec.md
	 */
	private static function orderBreakdown(array $order, array $request): array {
		$breakdown = $order['breakdown'];
		if ($breakdown === []) {
			$breakdown = self::breakdownOf(given: $request['orderVatBreakdown'] ?? []);
		}

		if ($breakdown === []) {
			throw new DownPaymentRefusedException(template: 'Enter the order\'s net total per VAT rate: shillinq cannot read this order.');
		}

		return $breakdown;
	}//end orderBreakdown()

	/**
	 * The order label: as given, else the order's own label, else its reference.
	 *
	 * @param array<string,mixed> $request        The raise request.
	 * @param array<string,mixed> $order          The order as readOrder() returns it.
	 * @param string              $orderReference The order reference.
	 *
	 * @return string The label.
	 *
	 * @spec openspec/specs/bookkeeping-accounts-receivable-core/spec.md
	 */
	private static function orderLabelFor(array $request, array $order, string $orderReference): string {
		$orderLabel = trim((string)($request['orderLabel'] ?? ''));
		if ($orderLabel === '') {
			$orderLabel = $order['label'];
		}

		if ($orderLabel === '') {
			$orderLabel = $orderReference;
		}

		return $orderLabel;
	}//end orderLabelFor()

	/**
	 * The issued down payments of the invoice's customer that no invoice has
	 * deducted, optionally for one order (REQ-SDP-003).
	 *
	 * @param array<string,mixed> $invoice        The (final) invoice.
	 * @param string              $orderReference Only this order; '' for every order.
	 *
	 * @return list<array<string,mixed>>
	 *
	 * @spec openspec/specs/bookkeeping-accounts-receivable-core/spec.md
	 */
	public function openDownPayments(array $invoice, string $orderReference = ''): array {
		$ownId = (string)($invoice['id'] ?? '');
		$open = [];
		foreach ($this->downPaymentsOf(invoice: $invoice) as $downPayment) {
			$group = (array)($downPayment['downPayment'] ?? []);
			if (in_array((string)($downPayment['lifecycleState'] ?? ''), self::DEDUCTIBLE_STATES, true) === false) {
				continue;
			}

			if ((string)($group['deductedOnInvoiceId'] ?? '') !== '' || (string)($downPayment['id'] ?? '') === $ownId) {
				continue;
			}

			if ($orderReference !== '' && (string)($group['orderReference'] ?? '') !== $orderReference) {
				continue;
			}

			$open[] = $downPayment;
		}

		return $open;

	}//end openDownPayments()

	/**
	 * Make a draft invoice the final invoice of an order: one negative line per
	 * open down payment and VAT rate, the totals reduced, each down payment
	 * referenced (REQ-SDP-003). Saved on the draft.
	 *
	 * @param array<string,mixed> $invoice        The draft invoice.
	 * @param string              $orderReference The order.
	 *
	 * @return array<string,mixed> The invoice as saved.
	 *
	 * @throws DownPaymentRefusedException When the invoice is not a draft or nothing is open.
	 *
	 * @spec openspec/specs/bookkeeping-accounts-receivable-core/spec.md
	 */
	public function deductOnto(array $invoice, string $orderReference): array {
		self::requireDeductingDraft(invoice: $invoice);

		$open = $this->undeductedDownPayments(invoice: $invoice, orderReference: $orderReference);

		$lines = (array)($invoice['invoiceLines'] ?? []);
		$deductions = (array)(($invoice['downPayment'] ?? [])['deductions'] ?? []);
		$references = (array)($invoice['precedingInvoiceReferences'] ?? []);
		$orderLabel = '';
		foreach ($open as $downPayment) {
			$orderLabel = (string)(($downPayment['downPayment'] ?? [])['orderLabel'] ?? $orderReference);
			foreach ($this->chargedPerRate(downPayment: $downPayment) as $rate) {
				$deductions[] = self::deductionOf(downPayment: $downPayment, rate: $rate);
				$lines[] = $this->deductionLine(downPayment: $downPayment, rate: $rate, position: (count($lines) + 1));
			}

			$references[] = ['reference' => (string)($downPayment['invoiceNumber'] ?? ''), 'issueDate' => (string)($downPayment['invoiceDate'] ?? '')];
		}

		$earlier = count((array)(($invoice['downPayment'] ?? [])['deductions'] ?? []));
		$patch = self::reduceTotals(invoice: $invoice, deductions: array_slice($deductions, $earlier));
		$patch['invoiceLines'] = $lines;
		$patch['precedingInvoiceReferences'] = $references;
		$patch['downPayment'] = [
			'kind' => 'final',
			'orderReference' => $orderReference,
			'orderLabel' => $orderLabel,
			'deductions' => $deductions,
		];

		$this->scoped(schema: 'ARInvoice')->patchObject(new ObjectPatch(objectId: (string)$invoice['id'], data: $patch));
		return array_merge($invoice, $patch);

	}//end deductOnto()

	/**
	 * Refuse deducting onto an invoice that is not a draft, or that is itself a down payment.
	 *
	 * @param array<string,mixed> $invoice The invoice to deduct onto.
	 *
	 * @return void
	 *
	 * @throws DownPaymentRefusedException When the invoice cannot take deductions.
	 *
	 * @spec openspec/specs/bookkeeping-accounts-receivable-core/spec.md
	 */
	private static function requireDeductingDraft(array $invoice): void {
		if ((string)($invoice['lifecycleState'] ?? '') !== 'draft') {
			throw new DownPaymentRefusedException(template: 'Down payments can only be deducted on a draft invoice.');
		}

		if ((string)($invoice['invoiceTypeCode'] ?? '') === self::TYPE_CODE) {
			throw new DownPaymentRefusedException(template: 'A down-payment invoice cannot deduct other down payments.');
		}
	}//end requireDeductingDraft()

	/**
	 * The open down payments of the order that this invoice has not deducted yet.
	 *
	 * @param array<string,mixed> $invoice        The draft invoice.
	 * @param string              $orderReference The order.
	 *
	 * @return list<array<string,mixed>>
	 *
	 * @throws DownPaymentRefusedException When none is left to deduct.
	 *
	 * @spec openspec/specs/bookkeeping-accounts-receivable-core/spec.md
	 */
	private function undeductedDownPayments(array $invoice, string $orderReference): array {
		$already = array_column((array)(($invoice['downPayment'] ?? [])['deductions'] ?? []), 'invoiceId');
		$open = array_values(
			array_filter(
				$this->openDownPayments(invoice: $invoice, orderReference: $orderReference),
				static fn (array $downPayment): bool => in_array((string)$downPayment['id'], $already, true) === false
			)
		);
		if ($open === []) {
			throw new DownPaymentRefusedException(template: 'This customer has no issued down payment on this order left to deduct.');
		}

		return $open;
	}//end undeductedDownPayments()

	/**
	 * One deduction entry: a down payment's charged net and VAT at one rate.
	 *
	 * @param array<string,mixed> $downPayment The down-payment invoice.
	 * @param array<string,mixed> $rate        One chargedPerRate() entry (rate, net and vat cents).
	 *
	 * @return array<string,mixed>
	 *
	 * @spec openspec/specs/bookkeeping-accounts-receivable-core/spec.md
	 */
	private static function deductionOf(array $downPayment, array $rate): array {
		return [
			'invoiceId' => (string)$downPayment['id'],
			'invoiceNumber' => (string)($downPayment['invoiceNumber'] ?? ''),
			'rate' => $rate['rate'],
			'net' => self::euros(cents: $rate['net']),
			'vat' => self::euros(cents: $rate['vat']),
		];
	}//end deductionOf()

	/**
	 * Refuse to issue a final invoice whose down payment was already deducted
	 * on another invoice, or whose deductions exceed its total (REQ-SDP-004).
	 *
	 * @param array<string,mixed> $invoice The invoice being issued.
	 *
	 * @return void
	 *
	 * @throws DownPaymentRefusedException When the invoice may not be issued.
	 *
	 * @spec openspec/specs/bookkeeping-accounts-receivable-core/spec.md
	 */
	public function requireOpenDeductions(array $invoice): void {
		$deductions = self::deductionsOf(invoice: $invoice);
		if ($deductions === []) {
			return;
		}

		if (self::cents(amount: $invoice['grossAmount'] ?? 0) < 0) {
			throw new DownPaymentRefusedException(template: 'The down payments deducted exceed the invoice total.');
		}

		$ownId = (string)($invoice['id'] ?? '');
		foreach (array_unique(array_column($deductions, 'invoiceId')) as $downPaymentId) {
			$this->requireDeductibleBy(downPaymentId: $downPaymentId, invoice: $invoice, ownId: $ownId);
		}

	}//end requireOpenDeductions()

	/**
	 * Refuse a deducted down payment that another invoice already deducted or that belongs to another customer.
	 *
	 * @param mixed               $downPaymentId The deducted down payment's id.
	 * @param array<string,mixed> $invoice       The invoice being issued.
	 * @param string              $ownId         The invoice's own id.
	 *
	 * @return void
	 *
	 * @throws DownPaymentRefusedException When the down payment may not be deducted here.
	 *
	 * @spec openspec/specs/bookkeeping-accounts-receivable-core/spec.md
	 */
	private function requireDeductibleBy(mixed $downPaymentId, array $invoice, string $ownId): void {
		$downPayment = $this->findDownPayment(downPaymentId: (string)$downPaymentId);
		$group = (array)($downPayment['downPayment'] ?? []);
		$deductedOn = (string)($group['deductedOnInvoiceId'] ?? '');
		if ($deductedOn !== '' && $deductedOn !== $ownId) {
			throw new DownPaymentRefusedException(
				template: 'Down payment %1$s was already deducted on invoice %2$s.',
				parameters: [(string)($downPayment['invoiceNumber'] ?? $downPaymentId), (string)($group['deductedOnInvoiceNumber'] ?? $deductedOn)]
			);
		}

		if ((string)($downPayment['customerId'] ?? '') !== (string)($invoice['customerId'] ?? '')) {
			throw new DownPaymentRefusedException(
				template: 'Down payment %1$s belongs to another customer.',
				parameters: [(string)($downPayment['invoiceNumber'] ?? $downPaymentId)]
			);
		}
	}//end requireDeductibleBy()

	/**
	 * Record on each down payment the final invoice that deducted it (REQ-SDP-004).
	 *
	 * @param array<string,mixed> $invoice The issued final invoice.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/bookkeeping-accounts-receivable-core/spec.md
	 */
	public function stampDeductions(array $invoice): void {
		foreach (array_unique(array_column(self::deductionsOf(invoice: $invoice), 'invoiceId')) as $downPaymentId) {
			$downPayment = $this->findDownPayment(downPaymentId: (string)$downPaymentId);
			$group = (array)($downPayment['downPayment'] ?? []);
			$group['deductedOnInvoiceId'] = (string)($invoice['id'] ?? '');
			$group['deductedOnInvoiceNumber'] = (string)($invoice['invoiceNumber'] ?? '');
			$this->scoped(schema: 'ARInvoice')->patchObject(new ObjectPatch(objectId: (string)$downPayment['id'], data: ['downPayment' => $group]));
		}

	}//end stampDeductions()

	/**
	 * Every down payment of the invoice's order with its amount, paid state
	 * and the invoice that deducted it (REQ-SDP-005).
	 *
	 * @param array<string,mixed> $invoice A down-payment or final invoice.
	 *
	 * @return list<array<string,mixed>>
	 *
	 * @spec openspec/specs/bookkeeping-accounts-receivable-core/spec.md
	 */
	public function position(array $invoice): array {
		$orderReference = (string)(($invoice['downPayment'] ?? [])['orderReference'] ?? '');
		if ($orderReference === '') {
			return [];
		}

		$rows = [];
		foreach ($this->downPaymentsOf(invoice: $invoice) as $downPayment) {
			$group = (array)($downPayment['downPayment'] ?? []);
			if ((string)($group['orderReference'] ?? '') !== $orderReference) {
				continue;
			}

			$rows[] = [
				'id' => (string)$downPayment['id'],
				'invoiceNumber' => (string)($downPayment['invoiceNumber'] ?? ''),
				'invoiceDate' => (string)($downPayment['invoiceDate'] ?? ''),
				'grossAmount' => (float)($downPayment['grossAmount'] ?? 0),
				'lifecycleState' => (string)($downPayment['lifecycleState'] ?? ''),
				'paid' => ($downPayment['lifecycleState'] ?? '') === 'paid',
				'deductedOnInvoiceId' => (string)($group['deductedOnInvoiceId'] ?? ''),
				'deductedOnInvoiceNumber' => (string)($group['deductedOnInvoiceNumber'] ?? ''),
			];
		}

		usort($rows, static fn (array $left, array $right): int => strcmp($left['invoiceNumber'], $right['invoiceNumber']));
		return $rows;

	}//end position()

	/**
	 * The down-payment invoices of the invoice's administration and customer.
	 *
	 * @param array<string,mixed> $invoice The invoice.
	 *
	 * @return list<array<string,mixed>>
	 */
	private function downPaymentsOf(array $invoice): array {
		$rows = $this->scoped(schema: 'ARInvoice')->findAll(
			[
				'filters' => [
					'administrationId' => (string)($invoice['administrationId'] ?? ''),
					'customerId' => (string)($invoice['customerId'] ?? ''),
					'invoiceTypeCode' => self::TYPE_CODE,
				],
			]
		);

		$out = [];
		foreach ($rows as $row) {
			$record = ObjectIdentifier::recordWithId(candidate: $row);
			if ($record !== null && (string)(($record['downPayment'] ?? [])['kind'] ?? '') === 'down-payment') {
				$out[] = $record;
			}
		}

		return $out;

	}//end downPaymentsOf()

	/**
	 * Read one deducted down payment.
	 *
	 * @param string $downPaymentId The down-payment invoice id.
	 *
	 * @return array<string,mixed>
	 *
	 * @throws DownPaymentRefusedException When it no longer exists.
	 */
	private function findDownPayment(string $downPaymentId): array {
		try {
			return $this->findInvoice(invoiceId: $downPaymentId);
		} catch (OutOfBoundsException $e) {
			throw new DownPaymentRefusedException(template: 'Down payment %1$s no longer exists.', parameters: [$downPaymentId]);
		}

	}//end findDownPayment()

	/**
	 * The order's label and net total per VAT rate, when it is a shillinq
	 * OrderPrimitive with lines (design.md D2).
	 *
	 * @param string $orderReference   The order id.
	 * @param string $administrationId The administration it must belong to.
	 *
	 * @return array{label: string, breakdown: list<array{rate: float, cents: int}>}
	 */
	private function readOrder(string $orderReference, string $administrationId): array {
		$order = ObjectIdentifier::findOne(scoped: $this->scoped(schema: 'OrderPrimitive'), id: $orderReference, fallbackProperty: 'orderNumber');
		$order = ObjectIdentifier::recordWithId(candidate: $order);
		if ($order === null || (string)($order['administrationId'] ?? '') !== $administrationId) {
			return ['label' => '', 'breakdown' => []];
		}

		$perRate = [];
		$orderLines = $this->scoped(schema: 'OrderLine')->findAll(['filters' => ['orderId' => (string)$order['id']]]);
		foreach ($orderLines as $row) {
			$line = (ObjectIdentifier::recordWithId(candidate: $row) ?? []);
			$rate = self::rateOf(value: $line['vatRate'] ?? 0);
			$key = (string)$rate;
			$perRate[$key] = [
				'rate' => $rate,
				'cents' => (($perRate[$key]['cents'] ?? 0) + self::cents(amount: $line['lineAmount'] ?? 0)),
			];
		}

		return [
			'label' => (string)($order['orderNumber'] ?? ''),
			'breakdown' => array_values(array_filter($perRate, static fn (array $rate): bool => $rate['cents'] > 0)),
		];

	}//end readOrder()

	/**
	 * The breakdown the user entered, in cents.
	 *
	 * @param mixed $given The request's orderVatBreakdown.
	 *
	 * @return list<array{rate: float, cents: int}>
	 */
	private static function breakdownOf(mixed $given): array {
		$out = [];
		foreach ((array)$given as $entry) {
			if (is_array($entry) === false) {
				continue;
			}

			$cents = self::cents(amount: $entry['net'] ?? 0);
			if ($cents > 0) {
				$out[] = ['rate' => self::rateOf(value: $entry['rate'] ?? 0), 'cents' => $cents];
			}
		}

		return $out;

	}//end breakdownOf()

	/**
	 * The down payment's net in cents.
	 *
	 * @param int        $orderCents The order's net total.
	 * @param float|null $percentage The percentage asked.
	 * @param float|null $amount     The fixed net amount asked.
	 *
	 * @return int
	 *
	 * @throws DownPaymentRefusedException When the request asks nothing, or more than the order.
	 */
	private static function targetCents(int $orderCents, ?float $percentage, ?float $amount): int {
		$target = self::requestedCents(orderCents: $orderCents, percentage: $percentage, amount: $amount);
		if ($target <= 0) {
			throw new DownPaymentRefusedException(template: 'Enter a percentage or an amount above zero.');
		}

		if ($target > $orderCents) {
			throw new DownPaymentRefusedException(
				template: 'A down payment cannot be more than the order\'s net total of %1$s.',
				parameters: ['EUR ' . number_format(($orderCents / 100), 2, '.', ',')]
			);
		}

		return $target;

	}//end targetCents()

	/**
	 * The requested down payment in cents: the percentage of the order when given, else the amount, else 0.
	 *
	 * @param int        $orderCents The order's net total in cents.
	 * @param float|null $percentage The requested percentage.
	 * @param float|null $amount     The requested amount.
	 *
	 * @return int The requested cents.
	 */
	private static function requestedCents(int $orderCents, ?float $percentage, ?float $amount): int {
		if ($percentage !== null) {
			return (int)round($orderCents * $percentage / 100);
		}

		if ($amount !== null) {
			return self::cents(amount: $amount);
		}

		return 0;
	}//end requestedCents()

	/**
	 * One invoice line per VAT rate, the target split in proportion; the last
	 * rate takes the rounding remainder so the lines add up to the target.
	 *
	 * @param list<array{rate: float, cents: int}> $breakdown The order per rate.
	 * @param array{cents: int, targetCents: int, label: string} $order The order's net total, the down payment's net and the order's name.
	 *
	 * @return list<array<string,mixed>>
	 */
	private function downPaymentLines(array $breakdown, array $order): array {
		$orderCents  = $order['cents'];
		$targetCents = $order['targetCents'];
		$orderLabel  = $order['label'];
		$lines = [];
		$left = $targetCents;
		$last = (count($breakdown) - 1);
		foreach ($breakdown as $index => $rate) {
			$share = $left;
			if ($index < $last) {
				$share = (int)round($targetCents * $rate['cents'] / $orderCents);
			}

			$left -= $share;
			$net = self::euros(cents: $share);
			$lines[] = [
				'lineId' => (string)($index + 1),
				'quantity' => 1,
				'unitCode' => 'C62',
				'itemName' => $this->l10n->t('Down payment on order %1$s', [$orderLabel]),
				'netPrice' => $net,
				'netAmount' => $net,
				'vatCategory' => self::categoryOf(rate: $rate['rate']),
				'vatRate' => $rate['rate'],
			];
		}

		return $lines;

	}//end downPaymentLines()

	/**
	 * Net, VAT and gross of a set of lines, with the VAT breakdown per rate.
	 *
	 * @param list<array<string,mixed>> $lines The invoice lines.
	 *
	 * @return array<string,mixed>
	 */
	private static function totalsOf(array $lines): array {
		$perRate = [];
		foreach ($lines as $line) {
			$key = (string)$line['vatRate'];
			$net = (($perRate[$key]['net'] ?? 0) + self::cents(amount: $line['netAmount']));
			$perRate[$key] = ['rate' => (float)$line['vatRate'], 'net' => $net];
		}

		$netCents = 0;
		$vatCents = 0;
		$breakdown = [];
		foreach ($perRate as $rate) {
			$vat = (int)round($rate['net'] * $rate['rate']);
			$netCents += $rate['net'];
			$vatCents += $vat;
			// BG-23 carries the rate in percent (BT-119), the lines as a fraction (ArInvoiceUblMapper).
			$breakdown[] = [
				'category' => self::categoryOf(rate: $rate['rate']),
				'rate' => round(($rate['rate'] * 100), 2),
				'taxableAmount' => self::euros(cents: $rate['net']),
				'taxAmount' => self::euros(cents: $vat),
			];
		}

		return [
			'netAmount' => self::euros(cents: $netCents),
			'lineNetTotal' => self::euros(cents: $netCents),
			'vatAmount' => self::euros(cents: $vatCents),
			'grossAmount' => self::euros(cents: ($netCents + $vatCents)),
			'amountDue' => self::euros(cents: ($netCents + $vatCents)),
			'vatBreakdown' => $breakdown,
		];

	}//end totalsOf()

	/**
	 * What a down payment charged per VAT rate: its VAT breakdown, else its lines.
	 *
	 * @param array<string,mixed> $downPayment The down-payment invoice.
	 *
	 * @return list<array{rate: float, net: int, vat: int}>
	 */
	private function chargedPerRate(array $downPayment): array {
		$out = [];
		foreach ((array)($downPayment['vatBreakdown'] ?? []) as $group) {
			if (is_array($group) === true && self::cents(amount: $group['taxableAmount'] ?? 0) !== 0) {
				$out[] = [
					'rate' => self::rateOf(value: $group['rate'] ?? 0),
					'net' => self::cents(amount: $group['taxableAmount']),
					'vat' => self::cents(amount: $group['taxAmount'] ?? 0),
				];
			}
		}

		if ($out !== []) {
			return $out;
		}

		foreach ((array)($downPayment['invoiceLines'] ?? []) as $line) {
			if (is_array($line) === true) {
				$rate = self::rateOf(value: $line['vatRate'] ?? 0);
				$net = self::cents(amount: $line['netAmount'] ?? 0);
				$out[] = ['rate' => $rate, 'net' => $net, 'vat' => (int)round($net * $rate)];
			}
		}

		return $out;

	}//end chargedPerRate()

	/**
	 * A negative line that takes one rate of a down payment off.
	 *
	 * @param array<string,mixed>                   $downPayment The down payment.
	 * @param array{rate: float, net: int, vat: int} $rate        What it charged at one rate.
	 * @param int                                   $position    The line number.
	 *
	 * @return array<string,mixed>
	 */
	private function deductionLine(array $downPayment, array $rate, int $position): array {
		return [
			'lineId' => (string)$position,
			'quantity' => -1,
			'unitCode' => 'C62',
			'itemName' => $this->l10n->t('Down payment %1$s deducted', [(string)($downPayment['invoiceNumber'] ?? '')]),
			'netPrice' => self::euros(cents: $rate['net']),
			'netAmount' => self::euros(cents: -$rate['net']),
			'vatCategory' => self::categoryOf(rate: $rate['rate']),
			'vatRate' => $rate['rate'],
			'downPaymentInvoiceId' => (string)$downPayment['id'],
		];

	}//end deductionLine()

	/**
	 * The final invoice's totals less the new deductions.
	 *
	 * @param array<string,mixed>             $invoice    The draft invoice.
	 * @param list<array<string,mixed>>       $deductions The deductions added now.
	 *
	 * @return array<string,mixed>
	 */
	private static function reduceTotals(array $invoice, array $deductions): array {
		[$netCents, $vatCents, $perRate] = self::sumDeductions(deductions: $deductions);

		$gross = (self::cents(amount: $invoice['grossAmount'] ?? 0) - $netCents - $vatCents);
		$paid = self::cents(amount: $invoice['paidAmount'] ?? 0);
		$patch = [
			'netAmount' => self::euros(cents: (self::cents(amount: $invoice['netAmount'] ?? 0) - $netCents)),
			'vatAmount' => self::euros(cents: (self::cents(amount: $invoice['vatAmount'] ?? 0) - $vatCents)),
			'grossAmount' => self::euros(cents: $gross),
			'amountDue' => self::euros(cents: ($gross - $paid)),
		];
		if (is_numeric($invoice['lineNetTotal'] ?? null) === true) {
			$patch['lineNetTotal'] = self::euros(cents: (self::cents(amount: $invoice['lineNetTotal']) - $netCents));
		}

		$breakdown = self::reduceBreakdown(invoice: $invoice, perRate: $perRate);

		if ($breakdown !== []) {
			$patch['vatBreakdown'] = $breakdown;
		}

		return $patch;

	}//end reduceTotals()

	/**
	 * Sum the deductions' net and VAT cents, in total and per rate.
	 *
	 * @param list<array<string,mixed>> $deductions The deductions added now.
	 *
	 * @return array{0:int,1:int,2:array<string,array{0:int,1:int}>} [netCents, vatCents, perRate].
	 */
	private static function sumDeductions(array $deductions): array {
		$netCents = 0;
		$vatCents = 0;
		$perRate = [];
		foreach ($deductions as $deduction) {
			$net = self::cents(amount: $deduction['net']);
			$vat = self::cents(amount: $deduction['vat']);
			$netCents += $net;
			$vatCents += $vat;
			$key = (string)$deduction['rate'];
			$perRate[$key] = [($perRate[$key][0] ?? 0) + $net, ($perRate[$key][1] ?? 0) + $vat];
		}

		return [$netCents, $vatCents, $perRate];
	}//end sumDeductions()

	/**
	 * The invoice's VAT breakdown with the deducted net and VAT taken off each rate.
	 *
	 * @param array<string,mixed>                $invoice The invoice.
	 * @param array<string,array{0:int,1:int}>   $perRate Deducted [net, vat] cents per rate.
	 *
	 * @return list<array<string,mixed>>
	 */
	private static function reduceBreakdown(array $invoice, array $perRate): array {
		$breakdown = [];
		foreach ((array)($invoice['vatBreakdown'] ?? []) as $group) {
			$key = (string)self::rateOf(value: $group['rate'] ?? 0);
			if (isset($perRate[$key]) === true) {
				$group['taxableAmount'] = self::euros(cents: (self::cents(amount: $group['taxableAmount'] ?? 0) - $perRate[$key][0]));
				$group['taxAmount'] = self::euros(cents: (self::cents(amount: $group['taxAmount'] ?? 0) - $perRate[$key][1]));
			}

			$breakdown[] = $group;
		}

		return $breakdown;
	}//end reduceBreakdown()

	/**
	 * The deductions a final invoice carries.
	 *
	 * @param array<string,mixed> $invoice The invoice.
	 *
	 * @return list<array<string,mixed>>
	 */
	private static function deductionsOf(array $invoice): array {
		$group = (array)($invoice['downPayment'] ?? []);
		if (($group['kind'] ?? '') !== 'final') {
			return [];
		}

		return array_values(array_filter((array)($group['deductions'] ?? []), 'is_array'));

	}//end deductionsOf()

	/**
	 * The given invoice number, else the administration's next one for the year.
	 *
	 * @param string $given            The number the user entered.
	 * @param string $administrationId The administration.
	 * @param string $invoiceDate      The invoice date.
	 *
	 * @return string
	 */
	private function invoiceNumber(string $given, string $administrationId, string $invoiceDate): string {
		$given = trim($given);
		if ($given !== '') {
			return $given;
		}

		$count = count($this->scoped(schema: 'ARInvoice')->findAll(['filters' => ['administrationId' => $administrationId]]));
		return sprintf('%s-%04d', substr($invoiceDate, 0, 4), ($count + 1));

	}//end invoiceNumber()

	/**
	 * A VAT rate as a fraction: 21 and 0.21 both mean 21 percent, and 1 is one
	 * percent (no VAT rate is 100 percent).
	 *
	 * @param mixed $value The rate.
	 *
	 * @return float
	 */
	private static function rateOf(mixed $value): float {
		$rate = (float)$value;
		if ($rate >= 1) {
			$rate /= 100;
		}

		return round($rate, 4);

	}//end rateOf()

	/**
	 * UNTDID 5305 category of a rate: standard above zero, zero rated at zero.
	 *
	 * @param float $rate The rate.
	 *
	 * @return string
	 */
	private static function categoryOf(float $rate): string {
		if ($rate > 0) {
			return 'S';
		}

		return 'Z';

	}//end categoryOf()

	/**
	 * A number, or null when absent or empty.
	 *
	 * @param mixed $value The value.
	 *
	 * @return float|null
	 */
	private static function numberOrNull(mixed $value): ?float {
		if (is_numeric($value) === false) {
			return null;
		}

		return (float)$value;

	}//end numberOrNull()

	/**
	 * A Y-m-d date, or the fallback.
	 *
	 * @param mixed  $value    The value.
	 * @param string $fallback The fallback.
	 *
	 * @return string
	 */
	private static function dateOr(mixed $value, string $fallback): string {
		if (is_string($value) === true && preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) === 1) {
			return $value;
		}

		return $fallback;

	}//end dateOr()

	/**
	 * Euros as whole cents.
	 *
	 * @param mixed $amount The amount.
	 *
	 * @return int
	 */
	private static function cents(mixed $amount): int {
		if (is_numeric($amount) === false) {
			return 0;
		}

		return Cents::fromEuros(amount: $amount);

	}//end cents()

	/**
	 * Whole cents as euros.
	 *
	 * @param int $cents The cents.
	 *
	 * @return float
	 */
	private static function euros(int $cents): float {
		return round(($cents / 100), 2);

	}//end euros()

	/**
	 * The object service on one schema of the register.
	 *
	 * @param string $schema The schema slug.
	 *
	 * @return ObjectServiceInterface
	 */
	private function scoped(string $schema): ObjectServiceInterface {
		return $this->objectService->setRegister($this->registerLocation->getRegisterSlug())->setSchema($schema);

	}//end scoped()
	/**
	 * A stored record by id or business key, [] when it cannot be read, so the
	 * down payment still saves and the issue guard names the fields it lacks.
	 *
	 * @param string $schema           The schema slug.
	 * @param string $id               The object id or business key.
	 * @param string $fallbackProperty The business-key property.
	 *
	 * @return array<string,mixed>
	 */
	private function stored(string $schema, string $id, string $fallbackProperty): array {
		try {
			return (ObjectIdentifier::findOne(scoped: $this->scoped(schema: $schema), id: $id, fallbackProperty: $fallbackProperty) ?? []);
		} catch (\Throwable $e) {
			return [];
		}

	}//end stored()
}//end class
