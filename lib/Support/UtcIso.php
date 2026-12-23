<?php

/**
 * Shillinq UtcIso
 *
 * A moment as UTC ISO-8601 (`2026-12-23T20:00:00Z`), whatever zone it was
 * given in, without changing the value the caller holds.
 *
 * @category Support
 * @package  OCA\Shillinq\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Support;

use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;

/**
 * Formats a moment as UTC ISO-8601.
 *
 * @spec exclude infrastructure utility with no feature requirement of its own; it is
 *   exercised through the features that call it
 */
final class UtcIso {

	/**
	 * The moment in UTC as `Y-m-d\TH:i:s\Z`.
	 *
	 * @param DateTimeInterface $moment The moment, in any zone.
	 *
	 * @return string
	 *
	 * @spec exclude infrastructure utility with no feature requirement of its own; it is
	 *   exercised through the features that call it
	 */
	public static function format(DateTimeInterface $moment): string {
		return DateTimeImmutable::createFromInterface($moment)
			->setTimezone(new DateTimeZone('UTC'))
			->format('Y-m-d\TH:i:s\Z');
	}//end format()
}//end class
