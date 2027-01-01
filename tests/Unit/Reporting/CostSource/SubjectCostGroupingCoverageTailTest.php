<?php

/**
 * Coverage tail tests for SubjectCostGrouping.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Reporting\CostSource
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

namespace OCA\Shillinq\Tests\Unit\Reporting\CostSource;

use OCA\Shillinq\Reporting\CostSource\SubjectCostGrouping;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

/**
 * Ordering of two non-empty taakveld codes.
 */
#[CoversClass(\OCA\Shillinq\Reporting\CostSource\SubjectCostGrouping::class)]
final class SubjectCostGroupingCoverageTailTest extends TestCase {

	/**
	 * Two non-empty codes compare naturally per segment.
	 *
	 * @return void
	 */
	public function testNonEmptyCodesCompareNaturally(): void {
		$method = new ReflectionMethod(SubjectCostGrouping::class, 'codeOrder');
		$this->assertLessThan(0, $method->invoke(null, '2.1', '10.1'));
		$this->assertGreaterThan(0, $method->invoke(null, '10.1', '2.1'));
		$this->assertSame(0, $method->invoke(null, '0.1', '0.1'));
		$this->assertGreaterThan(0, $method->invoke(null, '', '0.1'));
	}
}
