<?php

/**
 * Coverage tail tests for IcpService.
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

use OCA\Shillinq\Service\IcpService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionMethod;

/**
 * A non-iterable OpenRegister result yields no rows.
 */
#[CoversClass(\OCA\Shillinq\Service\IcpService::class)]
final class IcpServiceCoverageTailTest extends TestCase {

	/**
	 * A non-iterable OpenRegister result yields no rows.
	 *
	 * @return void
	 */
	public function testNonIterableRowsAreEmpty(): void {
		$subject = (new ReflectionClass(IcpService::class))->newInstanceWithoutConstructor();
		$method  = new ReflectionMethod($subject, 'rows');
		$this->assertSame([], $method->invoke($subject, 'not-iterable'));
		$this->assertSame([], $method->invoke($subject, null));
		$this->assertSame([['a' => 1]], $method->invoke($subject, [['a' => 1], 'skip']));
	}
}
