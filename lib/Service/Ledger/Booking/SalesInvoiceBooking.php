<?php

/**
 * Shillinq SalesInvoiceBooking
 *
 * A sales invoice as a booking of type 2 (invoice sent), for BookingJournal (design D8, task 8.3).
 *
 * @category Service
 * @package  OCA\Shillinq\Service\Ledger\Booking
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/ledger-booking-types/tasks.md#task-8
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Service\Ledger\Booking;

use DomainException;
use InvalidArgumentException;
use OCA\Shillinq\Service\Vat\VatLineStamper;
use OCA\Shillinq\Support\Cents;

/**
 * The invoice lines on revenue (or advances, for a down-payment deduction), each with its VAT code,
 * the document's VAT per tariff stated on them, and receivables as the main ledger.
 *
 * Document-level charges add to revenue and allowances reduce it (EN 16931 BT-99 / BT-107); with
 * one tariff on the invoice they carry its VAT code, with several no code is guessed. A down payment books
 * on advances; an invoice without lines takes its VAT code from its single breakdown group (task 8.3c3).
 *
 * @spec openspec/changes/ledger-booking-types/tasks.md#task-8
 *
 * @SuppressWarnings(PHPMD.StaticAccess) Pure helpers (cents, VAT code lookup, allocation) with no state to inject.
 */
final class SalesInvoiceBooking {

	/**
	 * Hold the tariff stamper and the administration's booking context.
	 *
	 * @param VatLineStamper      $stamper The tariff and VAT-return box stamper.
	 * @param array<string,mixed> $context `codes` (linked VAT codes, as VatCodeTable answers them), `ledgers`
	 *                                     (AccountLedgers) and `accounts` (`receivables`, `revenue`, `advances` numbers).
	 *
	 * @spec openspec/changes/ledger-booking-types/tasks.md#task-8
	 */
	public function __construct(
		private readonly VatLineStamper $stamper,
		private readonly array $context,
	) {
	}//end __construct()

	/**
	 * The invoice as a type 2 booking.
	 *
	 * @param array<string,mixed> $invoice  The ARInvoice.
	 * @param string              $sourceId The ARInvoice id, the receivables sub-ledger reference.
	 *
	 * @return array<string,mixed>
	 *
	 * @throws DomainException          When an account number names no ledger, or more than one.
	 * @throws InvalidArgumentException When a line's tariff has no linked output VAT code, or more than one.
	 *
	 * @spec openspec/changes/ledger-booking-types/tasks.md#task-8
	 */
	public function booking(array $invoice, string $sourceId): array {
		$label    = 'Sales invoice '.(string) ($invoice['invoiceNumber'] ?? $sourceId);
		$document = ['invoice' => $invoice, 'label' => $label, 'revenue' => self::revenueRole(invoice: $invoice)];
		$booked   = array_values((array) ($invoice['invoiceLines'] ?? []));
		$lines    = array_map(fn (mixed $line): array => $this->line(line: (array) $line, document: $document), $booked);
		if ($lines === []) {
			return $this->linelessBooking(document: $document, sourceId: $sourceId);
		}

		array_push($lines, ...$this->documentLines(document: $document, lines: $lines));

		return $this->typed(document: $document + ['sourceId' => $sourceId], lines: $lines);
	}//end booking()

	/**
	 * The type 2 booking around its revenue lines, receivables with its sub-ledger as the main line.
	 *
	 * @param array<string,mixed>            $document The invoice, its label, revenue role and source id.
	 * @param array<int,array<string,mixed>> $lines    The revenue lines, before their stated VAT.
	 *
	 * @return array<string,mixed>
	 */
	private function typed(array $document, array $lines): array {
		$invoice  = $document['invoice'];
		$label    = $document['label'];
		$sourceId = $document['sourceId'];
		$main   = ['accountNumber' => $this->accountOf(role: 'receivables'), 'description' => $label, 'subLedgerType' => 'ar', 'subLedgerRef' => $sourceId];

		return [
			'type'         => BookingType::InvoiceSent->value,
			'mainLedgerId' => $this->ledgerOf(role: 'receivables'),
			'mainCarry'    => $main,
			'inExVat'      => 'ex',
			'lines'        => StatedVatAllocation::allocate(lines: $lines, totals: $this->vatTotals(invoice: $invoice, lines: $lines)),
		];
	}//end typed()

	/**
	 * An invoice without lines: its net on revenue (or advances, for a down payment) as one line, which takes
	 * its VAT code from the invoice's own single VAT breakdown group. VAT without exactly one group is refused:
	 * no code is guessed, because the code decides the VAT return box (design D8, task 8.3c3).
	 *
	 * @param array<string,mixed> $document The invoice, its label and revenue role.
	 * @param string              $sourceId The ARInvoice id.
	 *
	 * @return array<string,mixed>
	 *
	 * @throws InvalidArgumentException When the invoice states VAT but not exactly one breakdown group.
	 */
	private function linelessBooking(array $document, string $sourceId): array {
		$invoice = $document['invoice'];
		$line    = $this->line(line: ['netAmount' => ($invoice['netAmount'] ?? 0)] + $this->onlyGroup(invoice: $invoice), document: $document);
		if (isset($line['vatCode']) === false && self::cents(amount: ($invoice['vatAmount'] ?? 0)) !== 0) {
			$message = sprintf('Sales invoice %s states VAT without lines or exactly one VAT breakdown group: name its tariff.', $document['label']);
			throw new InvalidArgumentException(message: $message);
		}

		return $this->typed(document: $document + ['sourceId' => $sourceId], lines: [$line]);
	}//end linelessBooking()

	/**
	 * The category and rate of the invoice's only VAT breakdown group, nothing with none or several.
	 *
	 * @param array<string,mixed> $invoice The ARInvoice.
	 *
	 * @return array<string,mixed>
	 */
	private function onlyGroup(array $invoice): array {
		$groups = array_values(array_filter((array) ($invoice['vatBreakdown'] ?? []), 'is_array'));
		if (count($groups) !== 1) {
			return [];
		}

		return ['vatCategory' => ($groups[0]['category'] ?? ''), 'vatRate' => ($groups[0]['rate'] ?? null)];
	}//end onlyGroup()

	/**
	 * The account role an invoice's revenue books on: advances for a down payment, which is not revenue until delivery.
	 *
	 * @param array<string,mixed> $invoice The ARInvoice.
	 *
	 * @return string
	 */
	private static function revenueRole(array $invoice): string {
		$downPayment = (array) ($invoice['downPayment'] ?? []);
		if ((string) ($downPayment['kind'] ?? '') === 'down-payment') {
			return 'advances';
		}

		return 'revenue';
	}//end revenueRole()

	/**
	 * One invoice line: its ledger, net amount, VAT code and the stamps it carries.
	 *
	 * @param array<string,mixed> $line     The ARInvoice line.
	 * @param array<string,mixed> $document The invoice's posting label and revenue role.
	 *
	 * @return array<string,mixed>
	 */
	private function line(array $line, array $document): array {
		$label  = $document['label'];
		$role   = $document['revenue'];
		$tariff = $this->stamper->saleTariff(line: $line);
		if ((string) ($line['downPaymentInvoiceId'] ?? '') !== '') {
			$role = 'advances';
		}

		$described = (string) ($line['itemName'] ?? $label);
		$carry     = ['accountNumber' => $this->accountOf(role: $role), 'description' => $described];
		$carry    += $this->stamper->stamp(code: $tariff, kind: 'base', purchase: false);
		$amount    = self::cents(amount: ($line['netAmount'] ?? 0));
		$booked    = ['ledgerId' => $this->ledgerOf(role: $role), 'amount' => $amount, 'carry' => $carry];

		return $booked + $this->codeOf(tariff: $tariff, rate: ($line['vatRate'] ?? null));
	}//end line()

	/**
	 * The document-level charge and allowance lines of an invoice with lines.
	 *
	 * @param array<string,mixed>                              $document The invoice, its posting label and revenue role.
	 * @param array<int,array<string,mixed>>                   $lines    The booked invoice lines.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	private function documentLines(array $document, array $lines): array {
		$invoice = $document['invoice'];
		$amounts = [
			' charges'    => self::cents(amount: ($invoice['chargesTotal'] ?? 0)),
			' allowances' => -self::cents(amount: ($invoice['allowancesTotal'] ?? 0)),
		];
		$only    = self::onlyCode(lines: $lines);
		$stamp   = $this->stamper->stamp(code: (string) ($only['tariff'] ?? ''), kind: 'base', purchase: false);
		$rows    = [];
		foreach (array_filter($amounts) as $suffix => $cents) {
			$carry  = ['accountNumber' => $this->accountOf(role: $document['revenue']), 'description' => $document['label'].$suffix] + $stamp;
			$rows[] = ['ledgerId' => $this->ledgerOf(role: $document['revenue']), 'amount' => $cents, 'carry' => $carry] + $only;
		}

		return $rows;
	}//end documentLines()

	/**
	 * The VAT code and tariff when the invoice has exactly one tariff, without a rate: the charge counts in its base only.
	 *
	 * @param array<int,array<string,mixed>> $lines The booked invoice lines.
	 *
	 * @return array<string,mixed>
	 */
	private static function onlyCode(array $lines): array {
		$codes = self::codesByTariff(lines: $lines);
		if (count($codes) !== 1) {
			return [];
		}

		return ['vatCode' => reset($codes), 'tariff' => (string) array_key_first($codes), 'vatRate' => null];
	}//end onlyCode()

	/**
	 * The line's VAT code and tariff, nothing for a line that names no tariff.
	 *
	 * @param string $tariff The line's tariff.
	 * @param mixed  $rate   The line's VAT rate, kept to group the document's VAT.
	 *
	 * @return array<string,mixed>
	 *
	 * @throws InvalidArgumentException When the tariff has no linked output VAT code, or more than one;
	 *                                  naming the code when it only waits for its ledger.
	 */
	private function codeOf(string $tariff, mixed $rate): array {
		if ($tariff === '') {
			return [];
		}

		$use = ['tariffCode' => $tariff, 'direction' => 'output'];
		$table = ['codes' => (array) $this->context['codes'], 'awaitingLink' => (array) ($this->context['awaitingLink'] ?? [])];
		VatCodeTable::refuseUnlinked(table: $table, use: $use);
		$code = VatCodeTable::codeFor(codes: (array) $this->context['codes'], use: $use);

		return ['vatCode' => $code, 'tariff' => $tariff, 'vatRate' => $rate];
	}//end codeOf()

	/**
	 * The document's VAT per VAT code: per tariff as the stamper splits the invoice's VAT amount.
	 *
	 * @param array<string,mixed>            $invoice The ARInvoice.
	 * @param array<int,array<string,mixed>> $lines   The booked lines.
	 *
	 * @return array<string,int>
	 */
	private function vatTotals(array $invoice, array $lines): array {
		$total  = self::cents(amount: ($invoice['vatAmount'] ?? 0));
		$groups = $this->charged(groups: $this->groups(lines: $lines), breakdown: (array) ($invoice['vatBreakdown'] ?? []));
		$split  = $this->stamper->splitVat(groups: $groups, totalCents: $total);
		$totals = [];
		foreach (self::codesByTariff(lines: $lines) as $tariff => $code) {
			$totals[$code] = (($totals[$code] ?? 0) + (int) ($split[$tariff] ?? 0));
		}

		return $totals;
	}//end vatTotals()

	/**
	 * Base and computed VAT per tariff, as the stamper splits the document's VAT over them.
	 *
	 * @param array<int,array<string,mixed>> $lines The booked lines.
	 *
	 * @return array<string,array{base:int,vat:float|null}>
	 */
	private function groups(array $lines): array {
		$groups = [];
		foreach ($lines as $line) {
			if (isset($line['tariff']) === true) {
				$group = ($groups[$line['tariff']] ?? ['base' => 0, 'vat' => null]);
				$vat   = $this->stamper->vatCents(baseCents: (int) $line['amount'], rate: $line['vatRate']);
				$base  = ($group['base'] + (int) $line['amount']);
				$groups[$line['tariff']] = ['base' => $base, 'vat' => self::plus(sum: $group['vat'], add: $vat)];
			}
		}

		return $groups;
	}//end groups()

	/**
	 * The VAT the invoice says it charged per tariff (EN 16931 BG-23) over the recomputed VAT of that tariff's group.
	 *
	 * @param array<string,array{base:int,vat:float|null}> $groups    Base and computed VAT per tariff.
	 * @param array<int|string,mixed>                      $breakdown The invoice's `vatBreakdown`: `category`, `rate`, `taxAmount`.
	 *
	 * @return array<string,array{base:int,vat:float|null}>
	 */
	private function charged(array $groups, array $breakdown): array {
		$charged = [];
		foreach (array_filter($breakdown, 'is_array') as $group) {
			$tariff = $this->stamper->saleTariff(line: ['vatCategory' => ($group['category'] ?? ''), 'vatRate' => ($group['rate'] ?? null)]);
			if (isset($groups[$tariff]) === true) {
				$charged[$tariff] = (($charged[$tariff] ?? 0) + self::cents(amount: ($group['taxAmount'] ?? 0)));
			}
		}

		foreach ($charged as $tariff => $cents) {
			$groups[$tariff]['vat'] = (float) $cents;
		}

		return $groups;
	}//end charged()

	/**
	 * The VAT code each tariff on the invoice books on.
	 *
	 * @param array<int,array<string,mixed>> $lines The booked lines.
	 *
	 * @return array<string,string>
	 */
	private static function codesByTariff(array $lines): array {
		$codes = [];
		foreach ($lines as $line) {
			if (isset($line['tariff']) === true) {
				$codes[(string) $line['tariff']] = (string) $line['vatCode'];
			}
		}

		return $codes;
	}//end codesByTariff()

	/**
	 * A running VAT sum that stays unknown until a rate is known.
	 *
	 * @param float|null $sum The sum so far.
	 * @param float|null $add The line's VAT, null when its rate is unknown.
	 *
	 * @return float|null
	 */
	private static function plus(?float $sum, ?float $add): ?float {
		if ($add === null) {
			return $sum;
		}

		return (($sum ?? 0.0) + $add);
	}//end plus()

	/**
	 * The ledger identity of a configured account role.
	 *
	 * @param string $role `receivables`, `revenue` or `advances`.
	 *
	 * @return string
	 *
	 * @throws DomainException When the account number names no ledger, or more than one.
	 */
	private function ledgerOf(string $role): string {
		$ledgers = $this->context['ledgers'];
		assert($ledgers instanceof AccountLedgers);

		return $ledgers->ledgerIdOf(accountNumber: $this->accountOf(role: $role));
	}//end ledgerOf()

	/**
	 * The configured account number of a role.
	 *
	 * @param string $role `receivables`, `revenue` or `advances`.
	 *
	 * @return string
	 */
	private function accountOf(string $role): string {
		return (string) ($this->context['accounts'][$role] ?? '');
	}//end accountOf()

	/**
	 * An amount in euros as integer cents; anything not numeric is zero.
	 *
	 * @param mixed $amount The amount.
	 *
	 * @return int
	 */
	private static function cents(mixed $amount): int {
		return Cents::fromEuros(amount: $amount);
	}//end cents()
}//end class
