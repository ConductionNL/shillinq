<?php

/**
 * Coverage tail tests for VatPositionController.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Controller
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

namespace OCA\Shillinq\Tests\Unit\Controller;

use OCA\Shillinq\Controller\VatPositionController;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionMethod;

/**
 * Non-array boxes are passed through without a row id.
 */
#[CoversClass(\OCA\Shillinq\Controller\VatPositionController::class)]
final class VatPositionControllerCoverageTailTest extends TestCase {

	/**
	 * Non-array boxes are passed through without a row id.
	 *
	 * @return void
	 */
	public function testNonArrayBoxesAreLeftUntouched(): void {
		$subject = (new ReflectionClass(VatPositionController::class))->newInstanceWithoutConstructor();
		$method  = new ReflectionMethod($subject, 'withRowIds');
		$result = $method->invoke($subject, ['junk', ['returnBox' => '1a', 'type' => 'output', 'taxRate' => 21]]);
		$this->assertSame('junk', $result[0]);
		$this->assertSame('1a-output-21', $result[1]['id']);
	}
}
