<?php

/**
 * KnownCostRunTest — the known-cost run starts empty with a zeroed summary.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Service;

use OCA\Shillinq\Service\KnownCostRun;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Covers OCA\Shillinq\Service\KnownCostRun.
 */
#[CoversClass(KnownCostRun::class)]
final class KnownCostRunTest extends TestCase {

	/**
	 * A new run has no administration, no context and a zeroed summary.
	 *
	 * @return void
	 */
	public function testDefaultsAreEmpty(): void {
		$run = new KnownCostRun();

		self::assertSame(expected: '', actual: $run->administrationId);
		self::assertSame(expected: [], actual: $run->context);
		self::assertSame(
			expected: ['created' => 0, 'updated' => 0, 'overridden' => 0, 'skippedFiscalYears' => []],
			actual: $run->summary
		);
	}//end testDefaultsAreEmpty()

	/**
	 * The run accumulates state written to it.
	 *
	 * @return void
	 */
	public function testStateIsMutable(): void {
		$run = new KnownCostRun();
		$run->administrationId = 'adm-1';
		$run->summary['created']++;

		self::assertSame(expected: 'adm-1', actual: $run->administrationId);
		self::assertSame(expected: 1, actual: $run->summary['created']);
	}//end testStateIsMutable()
}//end class
