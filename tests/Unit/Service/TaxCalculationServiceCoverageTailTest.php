<?php

/**
 * Coverage tail tests for TaxCalculationService.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Service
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

namespace OCA\Shillinq\Tests\Unit\Service;

use OCA\Shillinq\Service\TaxCalculationService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionMethod;

/**
 * A loss with nothing remaining utilises nothing.
 */
#[CoversClass(\OCA\Shillinq\Service\TaxCalculationService::class)]
#[UsesClass(\OCA\Shillinq\Service\TaxCalculationHelper::class)]
final class TaxCalculationServiceCoverageTailTest extends TestCase {

	/**
	 * A loss with nothing remaining utilises nothing.
	 *
	 * @return void
	 */
	public function testExhaustedLossUtilisesNothing(): void {
		$subject = (new ReflectionClass(TaxCalculationService::class))->newInstanceWithoutConstructor();
		$method  = new ReflectionMethod($subject, 'utiliseLoss');
		\Closure::bind(function (): void {
			$this->helper = new \OCA\Shillinq\Service\TaxCalculationHelper();
		}, $subject, TaxCalculationService::class)();
		$this->assertSame(0, $method->invoke($subject, ['remainingAmount' => 0], 100000));
	}
}
