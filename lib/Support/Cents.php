<?php

/**
 * Cents — a money amount in whole cents, the same on every PHP version.
 *
 * The idiom Cents::of(amount: $amount) changed meaning in PHP 8.4: round() no
 * longer pre-rounds, so 1.005 * 100 (100.49999999999999 in binary) gives 100
 * cents on 8.4 and 101 on 8.3. Rounding the product to 6 decimals first takes
 * the binary noise away before the half-up step, which is what every caller
 * meant.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Support
 * @package  OCA\Shillinq\Support
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Shillinq\Support;

use OCA\Shillinq\Support\Cents;

/**
 * One conversion of a money amount to whole cents.
 *
 * @spec exclude infrastructure utility with no feature requirement of its own; it is
 *   exercised through the trial balance, purchase order and interest rules that call it
 */
final class Cents {

	/**
	 * A money amount (float, int, numeric string or null) in whole cents, half away from zero.
	 *
	 * @param mixed $amount The amount in euro.
	 *
	 * @return int Whole cents.
	 *
	 * @spec exclude infrastructure utility; see the class docblock
	 */
	public static function of(mixed $amount): int {
		if (is_numeric($amount) === false) {
			return 0;
		}

		return (int)round(round((float)$amount * 100, 6));
	}//end of()
}//end class
