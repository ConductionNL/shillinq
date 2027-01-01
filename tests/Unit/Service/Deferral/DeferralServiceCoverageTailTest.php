<?php

/**
 * Coverage tail tests for DeferralService.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Service\Deferral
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

namespace OCA\Shillinq\Tests\Unit\Service\Deferral;

use OCA\Shillinq\Service\Deferral\DeferralService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionMethod;

/**
 * A release without periodEnd and with a malformed periodId has no period end.
 */
#[CoversClass(\OCA\Shillinq\Service\Deferral\DeferralService::class)]
final class DeferralServiceCoverageTailTest extends TestCase {

	/**
	 * A release without periodEnd and with a malformed periodId has no period end.
	 *
	 * @return void
	 */
	public function testReleaseWithoutUsablePeriodHasNoEnd(): void {
		$subject = (new ReflectionClass(DeferralService::class))->newInstanceWithoutConstructor();
		$method  = new ReflectionMethod($subject, 'periodEnd');
		$this->assertNull($method->invoke($subject, ['periodId' => '2026-Q1']));
		$this->assertNull($method->invoke($subject, []));
		$this->assertSame('2026-02-28', $method->invoke($subject, ['periodId' => '2026-02']));
	}
}
