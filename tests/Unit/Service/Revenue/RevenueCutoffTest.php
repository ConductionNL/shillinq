<?php

/**
 * Unit tests for RevenueCutoff.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Service\Revenue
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

namespace OCA\Shillinq\Tests\Unit\Service\Revenue;

use OCA\Shillinq\Service\Revenue\RevenueCutoff;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The revenue one period recognises, carried as given and unchangeable.
 *
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 */
#[CoversClass(RevenueCutoff::class)]
final class RevenueCutoffTest extends TestCase {

	/**
	 * The administration, period, entry date and cents are carried as given.
	 *
	 * @return void
	 */
	public function testTheValuesAreCarriedAsGiven(): void {
		$cutoff = new RevenueCutoff(administrationId: 'adm-1', periodId: '2026-12', entryDate: '2026-12-31', cents: 125050);

		self::assertSame('adm-1', $cutoff->administrationId);
		self::assertSame('2026-12', $cutoff->periodId);
		self::assertSame('2026-12-31', $cutoff->entryDate);
		self::assertSame(125050, $cutoff->cents);
	}//end testTheValuesAreCarriedAsGiven()

	/**
	 * A cutoff cannot be changed after construction.
	 *
	 * @return void
	 */
	public function testACutoffIsReadonly(): void {
		$cutoff = new RevenueCutoff(administrationId: 'adm-1', periodId: '2026-12', entryDate: '2026-12-31', cents: 0);

		$this->expectException(\Error::class);
		$cutoff->cents = 100;
	}//end testACutoffIsReadonly()
}//end class
