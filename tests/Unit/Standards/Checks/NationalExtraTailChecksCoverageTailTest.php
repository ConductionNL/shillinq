<?php

/**
 * Coverage tail tests for NationalExtraTailChecks.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Standards\Checks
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

namespace OCA\Shillinq\Tests\Unit\Standards\Checks;

use OCA\Shillinq\Standards\Checks\NationalExtraTailChecks;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

/**
 * Blank needle and blank date guards.
 */
#[CoversClass(\OCA\Shillinq\Standards\Checks\NationalExtraTailChecks::class)]
final class NationalExtraTailChecksCoverageTailTest extends TestCase {

	/**
	 * A blank needle never matches; a present one matches case-insensitively.
	 *
	 * @return void
	 */
	public function testContainsWithBlankNeedleIsFalse(): void {
		$method = new ReflectionMethod(NationalExtraTailChecks::class, 'contains');
		$this->assertFalse($method->invoke(null, 'anything', '   '));
		$this->assertTrue($method->invoke(null, 'Some Text', 'text'));
	}

	/**
	 * A whitespace-only date is null.
	 *
	 * @return void
	 */
	public function testDateOfBlankIsNull(): void {
		$method = new ReflectionMethod(NationalExtraTailChecks::class, 'dateOf');
		$this->assertNull($method->invoke(null, '  '));
	}
}
