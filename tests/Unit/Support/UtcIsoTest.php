<?php

/**
 * Unit tests for UtcIso.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Support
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

namespace OCA\Shillinq\Tests\Unit\Support;

use DateTime;
use DateTimeImmutable;
use DateTimeZone;
use OCA\Shillinq\Support\UtcIso;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * A moment as UTC ISO-8601, whatever zone it was given in.
 */
#[CoversClass(UtcIso::class)]
final class UtcIsoTest extends TestCase {

	/**
	 * An Amsterdam moment renders in UTC, and the caller's value keeps its zone.
	 *
	 * @return void
	 */
	public function testAMomentRendersInUtc(): void {
		$moment = new DateTime('2026-12-23 21:30:05', new DateTimeZone('Europe/Amsterdam'));
		self::assertSame('2026-12-23T20:30:05Z', UtcIso::format(moment: $moment));
		self::assertSame('Europe/Amsterdam', $moment->getTimezone()->getName());

		$immutable = new DateTimeImmutable('2026-07-01 00:00:00', new DateTimeZone('Europe/Amsterdam'));
		self::assertSame('2026-06-30T22:00:00Z', UtcIso::format(moment: $immutable));
	}//end testAMomentRendersInUtc()
}//end class
