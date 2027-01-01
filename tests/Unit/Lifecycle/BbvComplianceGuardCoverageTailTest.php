<?php

/**
 * Coverage tail tests for BbvComplianceGuard.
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

use OCA\Shillinq\Lifecycle\BbvComplianceGuard;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionMethod;

/**
 * A blank administration or account number finds no mapping without any lookup.
 */
#[CoversClass(\OCA\Shillinq\Lifecycle\BbvComplianceGuard::class)]
final class BbvComplianceGuardCoverageTailTest extends TestCase {

	/**
	 * A blank administration or account number finds no mapping without any lookup.
	 *
	 * @return void
	 */
	public function testBlankKeysFindNoMapping(): void {
		$subject = (new ReflectionClass(BbvComplianceGuard::class))->newInstanceWithoutConstructor();
		$method  = new ReflectionMethod($subject, 'findMapping');
		$this->assertNull($method->invoke($subject, '', '8000'));
		$this->assertNull($method->invoke($subject, 'adm-1', ''));
	}
}
