<?php

/**
 * Coverage tail tests for InvestmentDeductionService.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Service\InvestmentDeduction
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

namespace OCA\Shillinq\Tests\Unit\Service\InvestmentDeduction;

use OCA\Shillinq\Service\InvestmentDeduction\InvestmentDeductionService;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

/**
 * Non-numeric amounts convert to zero cents.
 *
 * @covers \OCA\Shillinq\Service\InvestmentDeduction\InvestmentDeductionService
 * @uses   \OCA\Shillinq\Support\Cents
 */
final class InvestmentDeductionServiceCoverageTailTest extends TestCase {

	/**
	 * Non-numeric input is zero; numeric input is converted.
	 *
	 * @return void
	 */
	public function testCentsOfNonNumericIsZero(): void {
		$method = new ReflectionMethod(InvestmentDeductionService::class, 'cents');
		$this->assertSame(0, $method->invoke(null, 'n/a'));
		$this->assertSame(0, $method->invoke(null, []));
		$this->assertSame(350, $method->invoke(null, '3.5'));
	}
}
