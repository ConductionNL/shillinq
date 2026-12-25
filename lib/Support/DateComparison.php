<?php

/**
 * Date comparison
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Support
 * @package  OCA\Shillinq\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Shillinq\Support;

use DateTimeImmutable;
use Throwable;

/**
 * Order of two dates given as strings.
 *
 * @spec exclude infrastructure utility with no feature requirement of its own; it is
 *   exercised through the BBV compliance guard that calls it
 */
final class DateComparison {

	/**
	 * Whether the first date lies before the second; false when either does not parse.
	 *
	 * @param string $earlierRaw The date expected to come first.
	 * @param string $laterRaw   The date expected to come second.
	 *
	 * @return bool
	 *
	 * @spec exclude infrastructure utility, exercised through the BBV compliance guard
	 */
	public function precedes(string $earlierRaw, string $laterRaw): bool {
		try {
			$earlier = new DateTimeImmutable(datetime: $earlierRaw);
			$later = new DateTimeImmutable(datetime: $laterRaw);
		} catch (Throwable $e) {
			return false;
		}

		return $earlier < $later;
	}//end precedes()
}//end class
