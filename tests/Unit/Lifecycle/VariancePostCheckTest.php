<?php

/**
 * Unit tests for VariancePostCheck.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Lifecycle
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

namespace OCA\Shillinq\Tests\Unit\Lifecycle;

use OCA\Shillinq\Lifecycle\VariancePostCheck;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The count id, thresholds and active reasons of one variance post check.
 *
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 */
#[CoversClass(VariancePostCheck::class)]
final class VariancePostCheckTest extends TestCase {

	/**
	 * The count id, both thresholds and the active reasons are carried as given.
	 *
	 * @return void
	 */
	public function testTheValuesAreCarriedAsGiven(): void {
		$check = new VariancePostCheck(countId: 'count-1', qtyThresholdPct: 2.5, valueThresholdAbs: 150.0, activeReasons: ['damaged', 'miscount']);

		self::assertSame('count-1', $check->countId);
		self::assertSame(2.5, $check->qtyThresholdPct);
		self::assertSame(150.0, $check->valueThresholdAbs);
		self::assertSame(['damaged', 'miscount'], $check->activeReasons);
	}//end testTheValuesAreCarriedAsGiven()

	/**
	 * A check cannot be changed after construction.
	 *
	 * @return void
	 */
	public function testACheckIsReadonly(): void {
		$check = new VariancePostCheck(countId: 'count-1', qtyThresholdPct: 0.0, valueThresholdAbs: 0.0, activeReasons: []);

		$this->expectException(\Error::class);
		$check->countId = 'count-2';
	}//end testACheckIsReadonly()
}//end class
