<?php

/**
 * Coverage tail tests for ReconciliationResolutionController.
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

use OCA\Shillinq\Controller\ReconciliationResolutionController;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionMethod;

/**
 * Without a session user the actor is "system".
 */
#[CoversClass(\OCA\Shillinq\Controller\ReconciliationResolutionController::class)]
final class ReconciliationResolutionControllerCoverageTailTest extends TestCase {

	/**
	 * Without a session user the actor is "system".
	 *
	 * @return void
	 */
	public function testNoSessionUserResolvesToSystem(): void {
		$subject = (new ReflectionClass(ReconciliationResolutionController::class))->newInstanceWithoutConstructor();
		$method  = new ReflectionMethod($subject, 'resolveActor');
		$session = $this->createMock(\OCP\IUserSession::class);
		$session->expects($this->once())->method('getUser')->willReturn(null);
		\Closure::bind(function ($s): void {
			$this->userSession = $s;
		}, $subject, ReconciliationResolutionController::class)($session);
		$this->assertSame('system', $method->invoke($subject));
	}
}
