<?php

/**
 * Unit tests for PaymentPlanContractRegistrar.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\PaymentPlan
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

namespace OCA\Shillinq\Tests\Unit\PaymentPlan;

use OCA\Shillinq\Kernel\Contracts\PaymentPlanBankMatcherInterface;
use OCA\Shillinq\Kernel\Contracts\PaymentPlanScheduleInterface;
use OCA\Shillinq\Kernel\Contracts\PaymentPlanServiceInterface;
use OCA\Shillinq\PaymentPlan\PaymentPlanBankMatcher;
use OCA\Shillinq\PaymentPlan\PaymentPlanSchedule;
use OCA\Shillinq\PaymentPlan\PaymentPlanService;
use OCA\Shillinq\PaymentPlan\PaymentPlanContractRegistrar;
use OCP\AppFramework\Bootstrap\IRegistrationContext;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\Shillinq\PaymentPlan\PaymentPlanContractRegistrar::class)]
final class PaymentPlanContractRegistrarTest extends TestCase {
	/**
	 * Every PaymentPlan contract is aliased to exactly its implementation.
	 *
	 * @return void
	 */
	public function testEachContractIsBoundToItsImplementation(): void {
		$aliases = [];
		$context = $this->createMock(IRegistrationContext::class);
		$context->expects($this->exactly(3))->method('registerServiceAlias')->willReturnCallback(
			static function (string $alias, string $target) use (&$aliases): void {
				$aliases[$alias] = $target;
			}
		);

		(new PaymentPlanContractRegistrar())->register($context);

		$this->assertSame(
			[
				PaymentPlanBankMatcherInterface::class => PaymentPlanBankMatcher::class,
				PaymentPlanScheduleInterface::class => PaymentPlanSchedule::class,
				PaymentPlanServiceInterface::class => PaymentPlanService::class,
			],
			$aliases
		);
	}//end testEachContractIsBoundToItsImplementation()
}//end class
