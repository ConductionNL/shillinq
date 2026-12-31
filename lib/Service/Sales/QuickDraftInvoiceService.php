<?php

/**
 * Quick Draft Invoice Service
 *
 * Saves a draft sales invoice from the quick-draft dialog. The browser sends
 * the customer, the dates, a reference and the lines; the server checks the
 * customer belongs to the administration, totals the lines, gives the draft
 * a provisional number and stamps administration and lifecycle state.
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
 * @spec openspec/specs/shillinq-invoice-quick-draft/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Service\Sales;

use DateTimeImmutable;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\Shillinq\Kernel\Contracts\QuickDraftInvoiceServiceInterface;
use OCA\Shillinq\Service\PaymentTerm;
use OCA\Shillinq\Service\RegisterLocation;
use OCA\Shillinq\Util\ObjectIdentifier;
use OCP\Security\ISecureRandom;
use Throwable;
use OCA\Shillinq\Kernel\Exception\QuickDraftRefusedException;
use OCA\Shillinq\Support\Cents;

/**
 * Drafts an ARInvoice on the server.
 *
 * @spec openspec/specs/shillinq-invoice-quick-draft/spec.md
 */
class QuickDraftInvoiceService implements QuickDraftInvoiceServiceInterface {

	/**
	 * How often a provisional number is drawn before giving up.
	 *
	 * @var int
	 */
	private const NUMBER_ATTEMPTS = 5;

	/**
	 * Invoice type code (BT-3, UNTDID 1001): a commercial invoice.
	 *
	 * @var string
	 */
	private const TYPE_CODE = '380';

	/**
	 * Specification identifier (BT-24): the EN 16931 core.
	 *
	 * @var string
	 */
	private const SPECIFICATION_ID = 'urn:cen.eu:en16931:2017';

	/**
	 * Constructor.
	 *
	 * @param ObjectServiceInterface $objectService OpenRegister's object service (ADR-083).
	 * @param RegisterLocation        $registerLocation Where the register lives (slug + OpenRegister availability).
	 * @param ISecureRandom          $random        The provisional number's suffix.
	 * @param InvoiceParties         $parties       The seller and buyer fields an issued invoice states.
	 * @param PaymentTerm            $paymentTerm   The default payment term for a customer without one.
	 */
	public function __construct(
		private readonly ObjectServiceInterface $objectService,
		private readonly RegisterLocation $registerLocation,
		private readonly ISecureRandom $random,
		private readonly InvoiceParties $parties,
		private readonly PaymentTerm $paymentTerm,
	) {
	}//end __construct()

	/**
	 * Save a draft invoice for a customer of the administration.
	 *
	 * @param string              $administrationId The caller's administration, resolved on the server.
	 * @param array<string,mixed> $request          customerId, invoiceDate, dueDate, reference, glAccount, lines.
	 *
	 * @return array<string,mixed> The saved invoice with its id.
	 *
	 * @throws QuickDraftRefusedException When the request cannot become a draft.
	 *
	 * @spec openspec/specs/shillinq-invoice-quick-draft/spec.md
	 */
	public function draft(string $administrationId, array $request): array {
		// A draft queued on the phone carries the id the phone gave it, and may
		// be sent again when a sync was cut off after the save. The second send
		// is answered with the draft the first one made (REQ-PMP-003).
		$clientId = self::clientId(value: $request['clientId'] ?? null);
		if ($clientId !== null && $administrationId !== '') {
			$existing = $this->draftWithClientId(administrationId: $administrationId, clientId: $clientId);
			if ($existing !== null) {
				return $existing;
			}
		}

		$customer    = $this->draftCustomer(administrationId: $administrationId, request: $request);
		$invoiceDate = self::requiredInvoiceDate(request: $request);
		$lines       = self::requiredLines(request: $request);
		$dueDate     = $this->dueDateFor(request: $request, invoiceDate: $invoiceDate, customer: $customer);

		$invoice = array_merge(
			[
				'invoiceNumber' => $this->provisionalNumber(administrationId: $administrationId, invoiceDate: $invoiceDate),
				'administrationId' => $administrationId,
				'periodId' => substr($invoiceDate, 0, 7),
				// ARInvoice.customerId holds the CustomerMaster's object UUID, not
				// its per-administration code (a code fails the uuid format).
				'customerId' => ObjectIdentifier::resolve(saved: $customer),
				'invoiceDate' => $invoiceDate,
				'dueDate' => $dueDate,
				'currency' => 'EUR',
				'lifecycleState' => 'draft',
				'customerReference' => trim((string)($request['reference'] ?? '')),
				'invoiceTypeCode' => self::TYPE_CODE,
				'specificationId' => self::SPECIFICATION_ID,
				'invoiceLines' => $lines,
			],
			self::totals(lines: $lines),
			// The parties as the issue guard checks them (EN 16931 BG-4, BG-7).
			$this->parties->seller(administration: $this->administration(administrationId: $administrationId)),
			$this->parties->buyer(customer: $customer)
		);

		if ($clientId !== null) {
			$invoice['clientId'] = $clientId;
		}

		$saved = ObjectIdentifier::recordWithId(candidate: $this->scoped(schema: 'ARInvoice')->saveObject($invoice));
		$invoice['id'] = (string)($saved['id'] ?? '');

		return $invoice;
	}//end draft()

	/**
	 * The requested customer, refused without an administration or when it is not part of it.
	 *
	 * @param string              $administrationId The administration the invoice is drafted in.
	 * @param array<string,mixed> $request          The quick draft request.
	 *
	 * @return array<string,mixed>
	 *
	 * @throws QuickDraftRefusedException When there is no administration or the customer is outside it.
	 */
	private function draftCustomer(string $administrationId, array $request): array {
		if ($administrationId === '') {
			throw new QuickDraftRefusedException(message: 'Choose an administration before drafting an invoice.');
		}

		$customer = $this->customer(administrationId: $administrationId, customerId: trim((string)($request['customerId'] ?? '')));
		if ($customer === null) {
			throw new QuickDraftRefusedException(message: 'This customer is not part of your administration.');
		}

		return $customer;
	}//end draftCustomer()

	/**
	 * The invoice date, refused when it is not a valid date.
	 *
	 * @param array<string,mixed> $request The quick draft request.
	 *
	 * @return string
	 *
	 * @throws QuickDraftRefusedException When the invoice date is not valid.
	 */
	private static function requiredInvoiceDate(array $request): string {
		$invoiceDate = trim((string)($request['invoiceDate'] ?? ''));
		if (self::isDate(value: $invoiceDate) === false) {
			throw new QuickDraftRefusedException(message: 'Enter a valid invoice date.');
		}

		return $invoiceDate;
	}//end requiredInvoiceDate()

	/**
	 * The invoice lines, refused when none has a description and a price.
	 *
	 * @param array<string,mixed> $request The quick draft request.
	 *
	 * @return list<array<string,mixed>>
	 *
	 * @throws QuickDraftRefusedException When there are no usable lines.
	 */
	private static function requiredLines(array $request): array {
		$lines = self::lines(given: $request['lines'] ?? [], glAccount: trim((string)($request['glAccount'] ?? '')));
		if ($lines === []) {
			throw new QuickDraftRefusedException(message: 'Add at least one line with a description and a price.');
		}

		return $lines;
	}//end requiredLines()

	/**
	 * The requested due date, else the invoice date plus the customer's payment term.
	 *
	 * @param array<string,mixed> $request     The quick draft request.
	 * @param string              $invoiceDate The invoice date.
	 * @param array<string,mixed> $customer    The customer.
	 *
	 * @return string
	 */
	private function dueDateFor(array $request, string $invoiceDate, array $customer): string {
		$dueDate = trim((string)($request['dueDate'] ?? ''));
		if (self::isDate(value: $dueDate) === false || $dueDate < $invoiceDate) {
			$dueDate = self::addDays(date: $invoiceDate, days: $this->customerTermDays(customer: $customer));
		}

		return $dueDate;
	}//end dueDateFor()

	/**
	 * The customer's payment term in days: CustomerMaster.paymentTermDays (0 to
	 * 365, as InvoiceGenerationService and InvoiceBatchService read it), else
	 * the days in a free-form paymentTerms such as `net14`, else the default.
	 *
	 * @param array<string,mixed> $customer The customer.
	 *
	 * @return int
	 */
	private function customerTermDays(array $customer): int {
		$days = $this->paymentTerm->validDays(value: ($customer['paymentTermDays'] ?? null));
		if ($days !== null) {
			return $days;
		}

		return $this->termDays(terms: (string)($customer['paymentTerms'] ?? ''));
	}//end customerTermDays()

	/**
	 * The customer, by business key or id, only when it is the administration's.
	 *
	 * @param string $administrationId The administration.
	 * @param string $customerId       The customer's key or id.
	 *
	 * @return array<string,mixed>|null
	 */
	private function customer(string $administrationId, string $customerId): ?array {
		if ($customerId === '') {
			return null;
		}

		try {
			$row = ObjectIdentifier::findOne(scoped: $this->scoped(schema: 'CustomerMaster'), id: $customerId, fallbackProperty: 'customerId');
		} catch (Throwable $e) {
			return null;
		}

		if ($row === null || (string)($row['administrationId'] ?? '') !== $administrationId) {
			return null;
		}

		return $row;
	}//end customer()

	/**
	 * The administration the invoice is sent by, by object id or code; [] when
	 * it cannot be read, so the draft still saves and the issue guard names
	 * the seller fields it lacks.
	 *
	 * @param string $administrationId The administration's id or code.
	 *
	 * @return array<string,mixed>
	 */
	private function administration(string $administrationId): array {
		try {
			return (ObjectIdentifier::findOne(
				scoped: $this->scoped(schema: 'Administration'),
				id: $administrationId,
				fallbackProperty: 'administrationCode'
			) ?? []);
		} catch (Throwable $e) {
			return [];
		}
	}//end administration()

	/**
	 * The lines with a description or a price, in the EN 16931 BG-25 shape.
	 * Empty when none has both a description and a price.
	 *
	 * @param mixed  $given     The lines the browser sent.
	 * @param string $glAccount The draft's default ledger account.
	 *
	 * @return list<array<string,mixed>>
	 *
	 * @throws QuickDraftRefusedException When a line has an unusable number.
	 */
	private static function lines(mixed $given, string $glAccount): array {
		$lines = [];
		$priced = false;
		foreach ((array)$given as $line) {
			if (is_array($line) === false) {
				continue;
			}

			$built = self::line(line: $line, lineId: (string)(count($lines) + 1), glAccount: $glAccount);
			if ($built === null) {
				continue;
			}

			$lines[] = $built;
			$priced = ($priced === true || ($built['itemName'] !== '' && $built['netPrice'] > 0));
		}

		if ($priced === false) {
			return [];
		}

		return $lines;
	}//end lines()

	/**
	 * One line, or null when it has neither a description nor a price.
	 *
	 * @param array<string,mixed> $line      The line the browser sent.
	 * @param string              $lineId    The line's position.
	 * @param string              $glAccount The draft's default ledger account.
	 *
	 * @return array<string,mixed>|null
	 *
	 * @throws QuickDraftRefusedException When the line has an unusable number.
	 */
	private static function line(array $line, string $lineId, string $glAccount): ?array {
		$description = trim((string)($line['description'] ?? ''));
		[$quantity, $price, $rate] = self::lineFigures(line: $line);
		if ($description === '' && (float)$price <= 0) {
			return null;
		}

		self::assertVatRate(rate: (float)$rate);

		return array_merge([
			'lineId' => $lineId,
			'itemName' => $description,
			'quantity' => (float)$quantity,
			'unitCode' => 'C62',
			'netPrice' => (float)$price,
			'netAmount' => round((float)$quantity * (float)$price, 2),
			'vatRate' => (float)$rate,
			'vatCategory' => self::vatCategory(rate: (float)$rate),
			'glAccount' => self::nullIfEmpty(value: self::lineGlAccount(line: $line, fallback: $glAccount)),
		], self::lineProduct(line: $line));
	}//end line()

	/**
	 * The product a line was picked from and its item code (BT-155), each
	 * only when the browser sent one: a line typed by hand carries neither.
	 *
	 * @param array<string,mixed> $line The line the browser sent.
	 *
	 * @return array<string,string> `productId` and `sellersItemId`, where given.
	 *
	 * @spec openspec/changes/archive/2026-11-30-invoice-line-product-variant/specs/shillinq-invoice-quick-draft/spec.md#requirement-req-iqd-010-a-quick-draft-line-can-be-picked-from-the-product-master-with-its-variant
	 */
	private static function lineProduct(array $line): array {
		$product = [];
		foreach (['productId', 'sellersItemId'] as $key) {
			$value = $line[$key] ?? null;
			if (is_scalar($value) === false) {
				continue;
			}

			$value = trim((string)$value);
			if ($value !== '') {
				$product[$key] = mb_substr($value, 0, 100);
			}
		}

		return $product;
	}//end lineProduct()

	/**
	 * The line's quantity (1 by default), unit price and VAT rate (0 by
	 * default), as sent.
	 *
	 * @param array<string,mixed> $line The line the browser sent.
	 *
	 * @return array{0:mixed,1:mixed,2:mixed}
	 *
	 * @throws QuickDraftRefusedException When one of them is not a number.
	 */
	private static function lineFigures(array $line): array {
		$quantity = $line['quantity'] ?? 1;
		$price = $line['unitPrice'] ?? 0;
		$rate = $line['vatRate'] ?? 0;
		if (is_numeric($quantity) === false || is_numeric($price) === false || is_numeric($rate) === false) {
			throw new QuickDraftRefusedException(message: 'Every line needs a number for quantity, price and VAT rate.');
		}

		return [$quantity, $price, $rate];
	}//end lineFigures()

	/**
	 * Refuse a VAT rate outside 0..100 percent.
	 *
	 * @param float $rate The VAT rate.
	 *
	 * @return void
	 *
	 * @throws QuickDraftRefusedException When the rate is out of range.
	 */
	private static function assertVatRate(float $rate): void {
		if ($rate < 0 || $rate > 100) {
			throw new QuickDraftRefusedException(message: 'A VAT rate lies between 0 and 100 percent.');
		}
	}//end assertVatRate()

	/**
	 * The line's own ledger account, else the draft's.
	 *
	 * @param array<string,mixed> $line     The line the browser sent.
	 * @param string              $fallback The draft's default ledger account.
	 *
	 * @return string
	 */
	private static function lineGlAccount(array $line, string $fallback): string {
		$lineGlAccount = trim((string)($line['glAccount'] ?? ''));
		if ($lineGlAccount === '') {
			return $fallback;
		}

		return $lineGlAccount;
	}//end lineGlAccount()

	/**
	 * The VAT category of a rate: standard (S) above 0, zero-rated (Z) at 0.
	 *
	 * @param float $rate The VAT rate.
	 *
	 * @return string
	 */
	private static function vatCategory(float $rate): string {
		if ($rate > 0) {
			return 'S';
		}

		return 'Z';
	}//end vatCategory()

	/**
	 * Null for an empty string, else the string.
	 *
	 * @param string $value The value.
	 *
	 * @return string|null
	 */
	private static function nullIfEmpty(string $value): ?string {
		if ($value === '') {
			return null;
		}

		return $value;
	}//end nullIfEmpty()

	/**
	 * Net, VAT and gross, the line net total (BT-106) and one VAT breakdown
	 * group per rate (BG-23): VAT is rounded once per rate, as EN 16931 does.
	 *
	 * @param list<array<string,mixed>> $lines The lines.
	 *
	 * @return array{netAmount: float, lineNetTotal: float, vatAmount: float, grossAmount: float, vatBreakdown: list<array<string,mixed>>}
	 *
	 * @spec openspec/specs/shillinq-invoice-quick-draft/spec.md
	 */
	private static function totals(array $lines): array {
		$netCentsPerRate = [];
		foreach ($lines as $line) {
			$key = (string)$line['vatRate'];
			$netCentsPerRate[$key] = (($netCentsPerRate[$key] ?? 0) + Cents::fromEuros(amount: $line['netAmount']));
		}

		$netCents = 0;
		$vatCents = 0;
		$breakdown = [];
		foreach ($netCentsPerRate as $rate => $cents) {
			$tax = (int)round($cents * (float)$rate / 100);
			$netCents += $cents;
			$vatCents += $tax;
			$breakdown[] = [
				'category' => self::vatCategory(rate: (float)$rate),
				'rate' => (float)$rate,
				'taxableAmount' => round($cents / 100, 2),
				'taxAmount' => round($tax / 100, 2),
			];
		}

		return [
			'netAmount' => round($netCents / 100, 2),
			'lineNetTotal' => round($netCents / 100, 2),
			'vatAmount' => round($vatCents / 100, 2),
			'grossAmount' => round(($netCents + $vatCents) / 100, 2),
			'vatBreakdown' => $breakdown,
		];
	}//end totals()

	/**
	 * A provisional number not yet used in the administration. The final
	 * sequential number is given when the draft is posted.
	 *
	 * @param string $administrationId The administration.
	 * @param string $invoiceDate      The invoice date.
	 *
	 * @return string
	 *
	 * @throws QuickDraftRefusedException When no free number was drawn.
	 */
	private function provisionalNumber(string $administrationId, string $invoiceDate): string {
		$prefix = 'DRAFT-' . str_replace('-', '', $invoiceDate) . '-';
		for ($attempt = 0; $attempt < self::NUMBER_ATTEMPTS; $attempt++) {
			$number = $prefix . $this->random->generate(8, ISecureRandom::CHAR_LOWER . ISecureRandom::CHAR_DIGITS);
			$taken = $this->scoped(schema: 'ARInvoice')->findAll(
				['filters' => ['administrationId' => $administrationId, 'invoiceNumber' => $number], 'limit' => 1]
			);
			if ($taken === []) {
				return $number;
			}
		}

		throw new QuickDraftRefusedException(message: 'No free draft number was found. Try again.');
	}//end provisionalNumber()

	/**
	 * Days in a payment term such as `net14` or `30`.
	 *
	 * @param string $terms The term.
	 *
	 * @return int
	 */
	private function termDays(string $terms): int {
		if (preg_match('/(\d+)/', $terms, $match) === 1) {
			return (int)$match[1];
		}

		return $this->paymentTerm->defaultDays();
	}//end termDays()

	/**
	 * Whether a value is a calendar date (YYYY-MM-DD).
	 *
	 * @param string $value The value.
	 *
	 * @return bool
	 */
	private static function isDate(string $value): bool {
		if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $value, $part) !== 1) {
			return false;
		}

		return checkdate((int)$part[2], (int)$part[3], (int)$part[1]);
	}//end isDate()

	/**
	 * A date plus a number of days.
	 *
	 * @param string $date The date (YYYY-MM-DD).
	 * @param int    $days The days.
	 *
	 * @return string
	 */
	private static function addDays(string $date, int $days): string {
		return (new DateTimeImmutable($date . 'T00:00:00Z'))->modify('+' . $days . ' days')->format('Y-m-d');
	}//end addDays()

	/**
	 * The client id a request carries, when it is shaped as one.
	 *
	 * Anything else is ignored rather than refused, so a desktop draft, which
	 * sends none, is drafted as before.
	 *
	 * @param mixed $value The requested client id.
	 *
	 * @return string|null The client id, lower case, or null.
	 *
	 * @spec openspec/changes/archive/2026-11-24-platform-mobile-pwa/specs/shillinq-mobile/spec.md#requirement-work-done-offline-is-queued-and-synced-once-req-pmp-003
	 */
	private static function clientId(mixed $value): ?string {
		if (is_string($value) === false) {
			return null;
		}

		$value = strtolower(trim($value));
		if (preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/', $value) !== 1) {
			return null;
		}

		return $value;
	}//end clientId()

	/**
	 * The draft this administration already holds for a client id, or null.
	 *
	 * @param string $administrationId The administration.
	 * @param string $clientId         The client id.
	 *
	 * @return array<string,mixed>|null The stored draft, with its id.
	 *
	 * @spec openspec/changes/archive/2026-11-24-platform-mobile-pwa/specs/shillinq-mobile/spec.md#requirement-work-done-offline-is-queued-and-synced-once-req-pmp-003
	 */
	private function draftWithClientId(string $administrationId, string $clientId): ?array {
		$matches = $this->scoped(schema: 'ARInvoice')->findAll(
			['filters' => ['administrationId' => $administrationId, 'clientId' => $clientId], 'limit' => 1]
		);
		foreach ($matches as $match) {
			$record = ObjectIdentifier::recordWithId(candidate: $match);
			if ($record !== null && $record !== []) {
				return $record;
			}
		}

		return null;
	}//end draftWithClientId()

	/**
	 * The object service on one schema of shillinq's register.
	 *
	 * @param string $schema The schema slug.
	 *
	 * @return ObjectServiceInterface
	 */
	private function scoped(string $schema): ObjectServiceInterface {
		return $this->objectService->setRegister($this->registerLocation->getRegisterSlug())->setSchema($schema);
	}//end scoped()
}//end class
