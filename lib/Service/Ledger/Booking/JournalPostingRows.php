<?php

/**
 * Shillinq JournalPostingRows
 *
 * Turns balanced journal lines into the posting rows the ledger writer stores (design D8b, task 8.3c3c).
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

use OCA\Shillinq\Service\Vat\VatLineStamper;

/**
 * Journal lines, in transaction cents, as posting rows.
 *
 * A net or main line already carries its account number, description and
 * VAT stamps. A generated VAT line names only its ledger and the VAT code it
 * came from: it gets the ledger's account number, the document's label and
 * the VAT stamp of the code's tariff. The amount moves to `cents`, which the
 * foreign-currency step and the writer read; ledger, side and amount are
 * never changed.
 *
 * @spec openspec/changes/ledger-booking-types/tasks.md#task-8
 */
final class JournalPostingRows {

	/**
	 * Wire the stamper and the document's context.
	 *
	 * @param VatLineStamper      $stamper The VAT stamper (tariff to return box).
	 * @param array<string,mixed> $context `codes` (VatCodeTable codes), `ledgers` (AccountLedgers) and `label`.
	 *
	 * @spec openspec/changes/ledger-booking-types/tasks.md#task-8
	 */
	public function __construct(
		private readonly VatLineStamper $stamper,
		private readonly array $context,
	) {
	}//end __construct()

	/**
	 * The posting rows of journal lines.
	 *
	 * @param array<int,array<string,mixed>> $lines Journal lines: `ledgerId`, `side`, `amount` (cents) and carried fields.
	 *
	 * @return list<array<string,mixed>>
	 *
	 * @spec openspec/changes/ledger-booking-types/tasks.md#task-8
	 */
	public function rows(array $lines): array {
		return array_values(array_map(fn (array $line): array => $this->row(line: $line), $lines));
	}//end rows()

	/**
	 * One posting row.
	 *
	 * @param array<string,mixed> $line A journal line.
	 *
	 * @return array<string,mixed>
	 */
	private function row(array $line): array {
		if (isset($line['accountNumber']) === false) {
			$line = $this->vatRow(line: $line);
		}

		$line['cents'] = (int) $line['amount'];
		unset($line['amount']);

		return $line;
	}//end row()

	/**
	 * A generated VAT line with its account number, label and the stamp of its code's tariff; a reverse charge's
	 * owed line (on the code's `reverseChargeLedgerId`) is stamped in the box of the tariff that owes it.
	 *
	 * @param array<string,mixed> $line A VAT line: `ledgerId`, `side`, `amount`, `vatCode`.
	 *
	 * @return array<string,mixed>
	 */
	private function vatRow(array $line): array {
		$ledgers = $this->context['ledgers'];
		assert($ledgers instanceof AccountLedgers);
		$code    = (array) ($this->context['codes'][(string) ($line['vatCode'] ?? '')] ?? []);
		$tariff  = (string) ($code['tariffCode'] ?? '');
		$named   = ['accountNumber' => $ledgers->accountNumberOf(ledgerId: (string) $line['ledgerId']), 'description' => $this->context['label'].' VAT'];
		if (($code['reverseChargeLedgerId'] ?? null) === $line['ledgerId']) {
			return $line + ['description' => $this->context['label'].' reverse-charged VAT owed'] + $named + $this->stamper->stampOwed(code: $tariff);
		}

		return $line + $named + $this->stamper->stamp(code: $tariff, kind: 'vat', purchase: (($code['direction'] ?? '') === 'input'));
	}//end vatRow()
}//end class
