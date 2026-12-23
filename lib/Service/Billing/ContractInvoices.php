<?php

/**
 * Contract invoices
 *
 * The ARInvoice payloads of a signed contract (lane contract-flow, step 2b):
 * one draft invoice per entry of the ContractBillingPlan, at signing and on
 * the yearly run. A contract here is a pipelinq salesContract as its accepted
 * quote made it: signedAt, valuePerInterval (the monthly price), oneOffValue,
 * quoteKind (hosting, build, stripCard), currency, title.
 *
 * Each invoice gets a provisional number made of the contract id, the plan
 * entry's kind and its first month, so writing the same plan twice finds the
 * invoice it already wrote instead of billing the client again.
 *
 * Pure: it builds payloads; ContractInvoiceWriter stores them.
 *
 * @category Service
 * @package  OCA\Shillinq\Service\Billing
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/recurring-invoicing/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Service\Billing;

use DateTimeImmutable;
use Exception;

/**
 * Builds the draft ARInvoices of a signed contract and of its yearly run.
 *
 * @SuppressWarnings(PHPMD.StaticAccess) ContractBillingPlan's rules are pure static functions, called as such.
 *
 * @spec openspec/specs/recurring-invoicing/spec.md
 */
class ContractInvoices {

	/**
	 * Days between the invoice date and its due date when the contract names none.
	 *
	 * @var int
	 */
	public const DEFAULT_TERM_DAYS = 14;

	/**
	 * The VAT rate of a contract line when the contract names none, in percent.
	 *
	 * @var int
	 */
	public const DEFAULT_VAT_RATE = 21;

	/**
	 * The line text per plan entry kind; %s is the contract title.
	 *
	 * @var array<string, string>
	 */
	private const LINE_TEXT = [
		'oneOff'     => '%s: one-off',
		'restOfYear' => '%s: %d months',
		'nextYear'   => '%s: 12 months',
	];

	/**
	 * Constructor.
	 *
	 * @param ContractInvoiceContext $context The contract id, customer and billing day.
	 */
	public function __construct(
		private readonly ContractInvoiceContext $context,
	) {
	}//end __construct()

	/**
	 * The invoices a contract gets when it is signed.
	 *
	 * @param array<string, mixed> $contract The salesContract.
	 *
	 * @return list<array<string, mixed>> The ARInvoice payloads; none for a contract without a signing date.
	 *
	 * @spec openspec/specs/recurring-invoicing/spec.md
	 */
	public function atSigning(array $contract): array {
		$signedAt = self::date(value: (string) ($contract['signedAt'] ?? ''));
		if ($signedAt === null || $this->context->contractId === '') {
			return [];
		}

		$invoices = [];
		foreach (ContractBillingPlan::atSigning(contract: $contract, billingDay: $this->context->billingDay) as $entry) {
			$invoices[] = $this->payload(contract: $contract, entry: ['invoiceDate' => $signedAt] + $entry);
		}

		return $invoices;
	}//end atSigning()

	/**
	 * The yearly invoice of a contract on the billing day: twelve months of the next year.
	 *
	 * Null for a contract without a monthly price, or one that is not active.
	 *
	 * @param array<string, mixed> $contract The salesContract.
	 * @param DateTimeImmutable    $today    The billing day.
	 *
	 * @return array<string, mixed>|null The ARInvoice payload.
	 *
	 * @spec openspec/specs/recurring-invoicing/spec.md
	 */
	public function yearly(array $contract, DateTimeImmutable $today): ?array {
		$monthly = (float) ($contract['valuePerInterval'] ?? 0);
		if ($monthly <= 0.0 || $this->context->contractId === '' || ($contract['status'] ?? 'active') !== 'active') {
			return null;
		}

		$entry = ContractBillingPlan::year(year: ((int) $today->format('Y') + 1), monthly: $monthly);
		return $this->payload(contract: $contract, entry: ['invoiceDate' => $today] + $entry);
	}//end yearly()

	/**
	 * The provisional, per-contract unique number of one plan entry's invoice.
	 *
	 * @param string               $contractId The contract id.
	 * @param array<string, mixed> $entry      The plan entry.
	 *
	 * @return string Such as CON-1A2B3C4D-RESTOFYEAR-202603.
	 *
	 * @spec openspec/specs/recurring-invoicing/spec.md
	 */
	public static function number(string $contractId, array $entry): string {
		return sprintf(
			'CON-%s-%s-%s',
			strtoupper(substr(str_replace('-', '', $contractId), 0, 8)),
			strtoupper((string) ($entry['kind'] ?? '')),
			str_replace('-', '', substr((string) ($entry['periodStart'] ?? ''), 0, 7))
		);
	}//end number()

	/**
	 * The draft ARInvoice of one plan entry.
	 *
	 * @param array<string, mixed> $contract The contract.
	 * @param array<string, mixed> $entry    The plan entry, with its invoiceDate.
	 *
	 * @return array<string, mixed> The payload.
	 */
	private function payload(array $contract, array $entry): array {
		$line = self::line(contract: $contract, entry: $entry);
		return $this->header(contract: $contract, entry: $entry) + self::amounts(line: $line) + ['invoiceLines' => [$line]];
	}//end payload()

	/**
	 * The number, dates, customer and state of a plan entry's invoice.
	 *
	 * @param array<string, mixed> $contract The contract.
	 * @param array<string, mixed> $entry    The plan entry, with its invoiceDate.
	 *
	 * @return array<string, mixed>
	 */
	private function header(array $contract, array $entry): array {
		$date = $entry['invoiceDate'];
		return [
			'invoiceNumber'  => self::number(contractId: $this->context->contractId, entry: $entry),
			'periodId'       => $date->format('Y-m'),
			'billingPeriod'  => substr((string) $entry['periodStart'], 0, 7),
			'customerId'     => $this->context->customerId,
			'invoiceDate'    => $date->format('Y-m-d'),
			'dueDate'        => $date->modify('+'.self::termDays(contract: $contract).' days')->format('Y-m-d'),
			'currency'       => (string) ($contract['currency'] ?? 'EUR'),
			'lifecycleState' => 'draft',
		];
	}//end header()

	/**
	 * The net, VAT and gross amounts of an invoice with one line.
	 *
	 * @param array<string, mixed> $line The line.
	 *
	 * @return array{netAmount: float, vatAmount: float, grossAmount: float}
	 */
	private static function amounts(array $line): array {
		$net = (float) $line['netAmount'];
		$vat = round($net * (int) $line['vatRate'] / 100, 2);
		return ['netAmount' => $net, 'vatAmount' => $vat, 'grossAmount' => round($net + $vat, 2)];
	}//end amounts()

	/**
	 * The one invoice line of a plan entry.
	 *
	 * @param array<string, mixed> $contract The contract.
	 * @param array<string, mixed> $entry    The plan entry.
	 *
	 * @return array<string, mixed>
	 */
	private static function line(array $contract, array $entry): array {
		$rate = (int) ($contract['vatRate'] ?? self::DEFAULT_VAT_RATE);
		$net  = round((float) $entry['amount'], 2);
		return [
			'lineId'      => '1',
			'itemName'    => self::lineText(contract: $contract, entry: $entry),
			'quantity'    => 1.0,
			'unitCode'    => 'C62',
			'netPrice'    => $net,
			'netAmount'   => $net,
			'vatRate'     => $rate,
			'vatCategory' => self::vatCategory(rate: $rate),
		] + self::period(entry: $entry);
	}//end line()

	/**
	 * The period a plan entry bills.
	 *
	 * @param array<string, mixed> $entry The plan entry.
	 *
	 * @return array{periodStart: string, periodEnd: string}
	 */
	private static function period(array $entry): array {
		return ['periodStart' => (string) $entry['periodStart'], 'periodEnd' => (string) $entry['periodEnd']];
	}//end period()

	/**
	 * The payment term in days: the contract's own, else 14.
	 *
	 * @param array<string, mixed> $contract The contract.
	 *
	 * @return int
	 */
	private static function termDays(array $contract): int {
		$term = (int) ($contract['paymentTermDays'] ?? self::DEFAULT_TERM_DAYS);
		if ($term < 0) {
			return self::DEFAULT_TERM_DAYS;
		}

		return $term;
	}//end termDays()

	/**
	 * The line text of a plan entry, with the strip card's validity when it has one.
	 *
	 * @param array<string, mixed> $contract The contract.
	 * @param array<string, mixed> $entry    The plan entry.
	 *
	 * @return string
	 */
	private static function lineText(array $contract, array $entry): string {
		$title = trim((string) ($contract['title'] ?? ''));
		if ($title === '') {
			$title = 'Contract';
		}

		$text = sprintf(self::LINE_TEXT[(string) $entry['kind']] ?? '%s', $title, (int) ($entry['months'] ?? 0));
		if (isset($entry['validUntil']) === true) {
			$text .= ', valid until '.$entry['validUntil'];
		}

		return $text.' ('.$entry['periodStart'].' - '.$entry['periodEnd'].')';
	}//end lineText()

	/**
	 * The EN 16931 VAT category: S for a standard rate, Z at zero.
	 *
	 * @param int $rate The rate in percent.
	 *
	 * @return string
	 */
	private static function vatCategory(int $rate): string {
		if ($rate > 0) {
			return 'S';
		}

		return 'Z';
	}//end vatCategory()

	/**
	 * A date value, or null when it is empty or not a date.
	 *
	 * @param string $value The value.
	 *
	 * @return DateTimeImmutable|null
	 */
	private static function date(string $value): ?DateTimeImmutable {
		if (trim($value) === '') {
			return null;
		}

		try {
			return new DateTimeImmutable($value);
		} catch (Exception) {
			return null;
		}
	}//end date()
}//end class
