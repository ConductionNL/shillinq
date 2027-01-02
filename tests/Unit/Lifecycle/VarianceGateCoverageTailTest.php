<?php

/**
 * Coverage tail tests for VarianceGate.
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

use OCA\Shillinq\Lifecycle\VarianceGate;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use ReflectionMethod;

/**
 * Threshold defaults without an administration, and integer cent conversion.
 */
#[CoversClass(\OCA\Shillinq\Lifecycle\VarianceGate::class)]
#[UsesClass(\OCA\Shillinq\Support\Cents::class)]
final class VarianceGateCoverageTailTest extends TestCase {

	/**
	 * Build the gate with a container that must never be consulted.
	 *
	 * @return VarianceGate
	 */
	private function gate(): VarianceGate {
		$container = $this->createMock(ContainerInterface::class);
		$container->expects($this->never())->method('get');
		return new VarianceGate($container, $this->createMock(IAppConfig::class), $this->createMock(LoggerInterface::class));
	}

	/**
	 * An empty administration id returns the declared defaults without any lookup.
	 *
	 * @return void
	 */
	public function testThresholdsWithoutAdministrationReturnDefaults(): void {
		$gate   = $this->gate();
		$method = new ReflectionMethod($gate, 'thresholds');
		$this->assertSame([5.0, 500.0], $method->invoke($gate, ''));
	}

	/**
	 * Integers are multiplied by 100; floats go through Cents.
	 *
	 * @return void
	 */
	public function testCentsHandlesIntegersAndFloats(): void {
		$gate   = $this->gate();
		$method = new ReflectionMethod($gate, 'cents');
		$this->assertSame(700, $method->invoke($gate, 7));
		$this->assertSame(-300, $method->invoke($gate, -3));
		$this->assertSame(1234, $method->invoke($gate, 12.34));
	}
}
