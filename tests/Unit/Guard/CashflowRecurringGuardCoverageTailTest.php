<?php

/**
 * Coverage tail tests for CashflowRecurringGuard.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Guard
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

namespace OCA\Shillinq\Tests\Unit\Guard;

use OCA\Shillinq\Guard\CashflowRecurringGuard;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionMethod;

/**
 * A recurring item without validFrom is not checked against the contract window.
 */
#[CoversClass(\OCA\Shillinq\Guard\CashflowRecurringGuard::class)]
final class CashflowRecurringGuardCoverageTailTest extends TestCase {

	/**
	 * A recurring item without validFrom is not checked against the contract window.
	 *
	 * @return void
	 */
	public function testMissingValidFromIsNotCheckedAgainstContract(): void {
		$subject = (new ReflectionClass(CashflowRecurringGuard::class))->newInstanceWithoutConstructor();
		$method  = new ReflectionMethod($subject, 'startsWithinContract');
		$this->assertTrue($method->invoke($subject, ['validFrom' => ''], ['startDate' => '2026-01-01', 'endDate' => '2026-12-31']));
		$this->assertTrue($method->invoke($subject, [], ['startDate' => '2026-01-01']));
	}
}
