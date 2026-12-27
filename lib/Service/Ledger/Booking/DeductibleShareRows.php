<?php

/**
 * Shillinq DeductibleShareRows
 *
 * The deductible-share split of a purchase's posting rows, as a step after the journal (design D8, task 8.4b).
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

use OCA\Shillinq\Service\Ledger\DeductibleShareSplitter;
use OCA\Shillinq\Service\Vat\VatLineStamper;
use RuntimeException;

/**
 * Each cost row below 100 percent deductible keeps its deductible share; the private share and the VAT
 * on it move to the account's private-share account (REQ-TVRD-004), and that VAT leaves the input VAT
 * row the journal generated right after the cost row. The entry stays balanced: what the input VAT row
 * gives up, the private-share row takes.
 *
 * @spec openspec/changes/ledger-booking-types/tasks.md#task-8
 */
final class DeductibleShareRows {

	/**
	 * Hold the administration's deductible shares and its tariffs.
	 *
	 * @param DeductibleShareSplitter $shares  The deductible percentage and private-share account per cost account.
	 * @param VatLineStamper          $stamper The tariffs and rates.
	 *
	 * @spec openspec/changes/ledger-booking-types/tasks.md#task-8
	 */
	public function __construct(
		private readonly DeductibleShareSplitter $shares,
		private readonly VatLineStamper $stamper,
	) {
	}//end __construct()

	/**
	 * The rows with every cost row split in its deductible and private share.
	 *
	 * @param array<int,array<string,mixed>> $rows Posting rows in journal order, `cents` per row.
	 *
	 * @return list<array<string,mixed>>
	 *
	 * @spec openspec/changes/ledger-booking-types/tasks.md#task-8
	 */
	public function rows(array $rows): array {
		$split = [];
		$owed  = 0;
		foreach ($rows as $row) {
			if (self::isCost(row: $row) === true) {
				['lines' => $lines, 'privateVat' => $vat] = $this->split(row: $row);
				array_push($split, ...$lines);
				$owed += $vat;
				continue;
			}

			$split[] = self::lessPrivateVat(row: $row, owed: $owed);
			$owed    = self::stillOwed(row: $row, owed: $owed);
		}

		return self::settled(rows: $split, owed: $owed);
	}//end rows()

	/**
	 * The split rows, once every private share's VAT came off an input VAT row.
	 *
	 * @param list<array<string,mixed>> $rows The split rows.
	 * @param int                       $owed The private share's VAT no input VAT row took.
	 *
	 * @return list<array<string,mixed>>
	 *
	 * @throws RuntimeException When VAT on a private share is left over: the entry would not balance.
	 */
	private static function settled(array $rows, int $owed): array {
		if ($owed !== 0) {
			throw new RuntimeException(message: sprintf('%d cents of VAT on a private share have no input VAT row to come off.', $owed));
		}

		return $rows;
	}//end settled()

	/**
	 * One cost row split by its percentage; its VAT is recalculated at its tariff's rate, as the private share's VAT is.
	 *
	 * @param array<string,mixed> $row A cost row.
	 *
	 * @return array{lines: list<array<string,mixed>>, privateVat: int}
	 */
	private function split(array $row): array {
		$percentage = $this->shares->percentage(line: $row);
		unset($row['deductiblePercentage']);
		$tariff = (string) ($row['vatTariffCode'] ?? '');
		$vat    = null;
		if ($this->stamper->isReverseCharge(code: $tariff) === false) {
			$vat = $this->stamper->vatCents(baseCents: (int) $row['cents'], rate: $this->stamper->ratePercentage(code: $tariff));
		}

		$split = $this->shares->split(costLine: $row, percentage: $percentage, vatCents: $vat);

		return ['lines' => $split['lines'], 'privateVat' => (int) $split['privateVat']];
	}//end split()

	/**
	 * Whether a row is a cost row: on an account, not the main (sub-ledger) row and not a VAT row.
	 *
	 * @param array<string,mixed> $row A posting row.
	 *
	 * @return bool
	 */
	private static function isCost(array $row): bool {
		return isset($row['subLedgerType']) === false && ($row['vatAmountKind'] ?? '') !== 'vat';
	}//end isCost()

	/**
	 * The input VAT row less the private share's VAT still owed; any other row unchanged.
	 *
	 * @param array<string,mixed> $row  A posting row.
	 * @param int                 $owed The private share's VAT the last cost row moved.
	 *
	 * @return array<string,mixed>
	 */
	private static function lessPrivateVat(array $row, int $owed): array {
		if ($owed !== 0 && self::isInputVat(row: $row) === true) {
			$row['cents'] = ((int) $row['cents'] - $owed);
		}

		return $row;
	}//end lessPrivateVat()

	/**
	 * The private share's VAT still to take off: nothing once an input VAT row took it.
	 *
	 * @param array<string,mixed> $row  A posting row.
	 * @param int                 $owed The VAT still owed.
	 *
	 * @return int
	 */
	private static function stillOwed(array $row, int $owed): int {
		if (self::isInputVat(row: $row) === true) {
			return 0;
		}

		return $owed;
	}//end stillOwed()

	/**
	 * Whether a row is the input VAT the journal generated: the first VAT row after a cost row. A reverse charge's
	 * owed row comes second and is never reached with VAT owed, since a reverse-charged line moves none.
	 *
	 * @param array<string,mixed> $row A posting row.
	 *
	 * @return bool
	 */
	private static function isInputVat(array $row): bool {
		return ($row['vatAmountKind'] ?? '') === 'vat';
	}//end isInputVat()
}//end class
