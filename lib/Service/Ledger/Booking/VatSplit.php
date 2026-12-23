<?php

/**
 * Shillinq VatSplit
 *
 * Splits a line amount into net and VAT, in cents (REQ-LBT-002, design D2).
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
 * @spec openspec/changes/ledger-booking-types/tasks.md#task-1
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Service\Ledger\Booking;

/**
 * Net and VAT of an amount, rounded half away from zero per line.
 *
 * @spec openspec/specs/bookkeeping-journal-entries/spec.md
 */
final class VatSplit {

	/**
	 * Split an amount that excludes VAT: the VAT is added on top.
	 *
	 * @param int   $cents The net amount in cents, non-negative.
	 * @param float $rate  The VAT rate in percent.
	 *
	 * @return array{0:int,1:int} Net and VAT in cents.
	 *
	 * @spec openspec/specs/bookkeeping-journal-entries/spec.md
	 */
	public static function excluding(int $cents, float $rate): array {
		$vat = (int) round(num: ($cents * $rate / 100), precision: 0, mode: PHP_ROUND_HALF_UP);

		return [$cents, $vat];
	}//end excluding()

	/**
	 * Split an amount that includes VAT: the VAT is taken out of it.
	 *
	 * @param int   $cents The gross amount in cents, non-negative.
	 * @param float $rate  The VAT rate in percent.
	 *
	 * @return array{0:int,1:int} Net and VAT in cents.
	 *
	 * @spec openspec/specs/bookkeeping-journal-entries/spec.md
	 */
	public static function including(int $cents, float $rate): array {
		$net = (int) round(num: ($cents * 100 / (100 + $rate)), precision: 0, mode: PHP_ROUND_HALF_UP);

		return [$net, ($cents - $net)];
	}//end including()
}//end class
