<?php

/**
 * Shillinq PurchaseInvoiceBooking
 *
 * A purchase invoice as a booking of type 1 (invoice received), for BookingJournal (design D8, task 8.4).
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

use InvalidArgumentException;
use OCA\Shillinq\Service\Vat\VatLineStamper;
use OCA\Shillinq\Support\Cents;

/**
 * Each invoice line on its own account, with the VAT code of its tariff for purchases, the invoice's
 * input VAT per tariff stated on the lines, and payables as the main ledger.
 *
 * A reverse-charged line states the VAT the buyer self-assesses (its own rate, else the general rate),
 * because the supplier charged none; its code books that VAT on both sides. The deductible-share split
 * (REQ-TVRD-004) is not applied here: it stays a step after the journal (design D8).
 *
 * @SuppressWarnings(PHPMD.StaticAccess) Pure helpers (cents, VAT code lookup, allocation) with no state to inject.
 *
 * @spec openspec/changes/ledger-booking-types/tasks.md#task-8
 */
final class PurchaseInvoiceBooking {

	/**
	 * Constructor.
	 *
	 * @param VatLineStamper       $stamper The tariffs, rates and VAT split of the administration.
	 * @param array<string,mixed> $context `codes` (linked VAT codes by code), `ledgers` (AccountLedgers)
	 *                                     and `accounts` (account numbers by role: `payables`).
	 */
	public function __construct(
		private readonly VatLineStamper $stamper,
		private readonly array $context,
	) {
	}//end __construct()

	/**
	 * The invoice as a type 1 booking.
	 *
	 * @param array<string,mixed> $invoice  The APInvoice.
	 * @param string              $sourceId The APInvoice id.
	 *
	 * @return array<string,mixed> The booking for BookingJournal.
	 *
	 * @spec openspec/changes/ledger-booking-types/tasks.md#task-8
	 */
	public function booking(array $invoice, string $sourceId): array {
		$label = 'Purchase invoice '.(string) ($invoice['invoiceNumber'] ?? $sourceId);
		$lines = array_map(fn (mixed $line): array => $this->line(line: $line, label: $label), array_values((array) ($invoice['lines'] ?? [])));
		$main  = ['accountNumber' => $this->accountOf(role: 'payables'), 'description' => $label, 'subLedgerType' => 'ap', 'subLedgerRef' => $sourceId];

		return [
			'type'         => BookingType::InvoiceReceived->value,
			'mainLedgerId' => $this->ledgerOf(accountNumber: $this->accountOf(role: 'payables')),
			'mainCarry'    => $main,
			'inExVat'      => 'ex',
			'lines'        => StatedVatAllocation::allocate(lines: $lines, totals: $this->vatTotals(invoice: $invoice, lines: $lines)),
		];
	}//end booking()

	/**
	 * One invoice line on its own account, with its VAT code; a reverse-charged line states its self-assessed VAT.
	 *
	 * @param mixed  $line  The APInvoice line.
	 * @param string $label The document label.
	 *
	 * @return array<string,mixed>
	 */
	private function line(mixed $line, string $label): array {
		if (is_array($line) === false) {
			throw new InvalidArgumentException(message: 'A purchase invoice line is not an object.');
		}

		$tariff  = $this->stamper->purchaseTariff(line: $line);
		$account = (string) ($line['accountNumber'] ?? '');
		$carry   = ['accountNumber' => $account, 'description' => (string) ($line['description'] ?? $label)];
		$amount  = Cents::fromEuros(amount: ($line['amount'] ?? 0));
		$booked  = ['ledgerId' => $this->ledgerOf(accountNumber: $account), 'amount' => $amount];

		$carry  += $this->stamper->stamp(code: $tariff, kind: 'base', purchase: true);

		return $booked + ['carry' => $carry] + $this->codeOf(tariff: $tariff, line: $line);
	}//end line()

	/**
	 * The line's VAT code by tariff for purchases, and a reverse-charged line's self-assessed VAT.
	 *
	 * @param string              $tariff The line's tariff; empty books no VAT.
	 * @param array<string,mixed> $line   The APInvoice line.
	 *
	 * @return array<string,mixed>
	 */
	private function codeOf(string $tariff, array $line): array {
		if ($tariff === '') {
			return [];
		}

		$use  = ['tariffCode' => $tariff, 'direction' => 'input'];
		$code = ['vatCode' => VatCodeTable::codeFor(codes: (array) $this->context['codes'], use: $use), 'tariff' => $tariff];
		if ($this->stamper->isReverseCharge(code: $tariff) === false) {
			return $code;
		}

		$rate = $this->stamper->selfAssessedRate(line: $line);
		$vat  = $this->stamper->vatCents(baseCents: Cents::fromEuros(amount: ($line['amount'] ?? 0)), rate: $rate);

		return $code + ['reverse' => true, 'vatAmount' => (int) round((float) $vat)];
	}//end codeOf()

	/**
	 * The invoice's input VAT per code: its `taxAmount` split over the charged tariffs; reverse charge takes no share.
	 *
	 * @param array<string,mixed>            $invoice The APInvoice.
	 * @param array<int,array<string,mixed>> $lines   The booking lines.
	 *
	 * @return array<string,int>
	 */
	private function vatTotals(array $invoice, array $lines): array {
		$charged = array_filter($lines, static fn (array $line): bool => isset($line['tariff']) === true && isset($line['reverse']) === false);
		$split   = $this->stamper->splitVat(groups: $this->groups(lines: $charged), totalCents: Cents::fromEuros(amount: ($invoice['taxAmount'] ?? 0)));
		$codes   = array_column($charged, 'vatCode', 'tariff');
		$totals  = [];
		foreach ($codes as $tariff => $code) {
			$totals[$code] = (($totals[$code] ?? 0) + (int) ($split[$tariff] ?? 0));
		}

		return $totals;
	}//end vatTotals()

	/**
	 * Base and recalculated VAT per tariff, the weights for splitting the invoice's VAT.
	 *
	 * @param array<int,array<string,mixed>> $lines The charged booking lines.
	 *
	 * @return array<string,array{base:int,vat:float|null}>
	 */
	private function groups(array $lines): array {
		$groups = [];
		foreach ($lines as $line) {
			$group = ($groups[$line['tariff']] ?? ['base' => 0, 'vat' => 0.0]);
			$vat   = (float) $this->stamper->vatCents(baseCents: (int) $line['amount'], rate: $this->stamper->ratePercentage(code: (string) $line['tariff']));
			$groups[$line['tariff']] = ['base' => ($group['base'] + (int) $line['amount']), 'vat' => ($group['vat'] + $vat)];
		}

		return $groups;
	}//end groups()

	/**
	 * The ledger identity of an account number.
	 *
	 * @param string $accountNumber The account number.
	 *
	 * @return string
	 */
	private function ledgerOf(string $accountNumber): string {
		$ledgers = $this->context['ledgers'];
		assert($ledgers instanceof AccountLedgers);

		return $ledgers->ledgerIdOf(accountNumber: $accountNumber);
	}//end ledgerOf()

	/**
	 * The account number of a role.
	 *
	 * @param string $role The role.
	 *
	 * @return string
	 */
	private function accountOf(string $role): string {
		return (string) ($this->context['accounts'][$role] ?? '');
	}//end accountOf()
}//end class
