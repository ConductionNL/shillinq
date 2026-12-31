<?php

/**
 * Unit tests for PaymentRunContractRegistrar.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\PaymentRun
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

namespace OCA\Shillinq\Tests\Unit\PaymentRun;

use OCA\Shillinq\Kernel\Contracts\PaymentBlockCheckerInterface;
use OCA\Shillinq\Kernel\Contracts\PaymentRunExportServiceInterface;
use OCA\Shillinq\Kernel\Contracts\PaymentRunProposalServiceInterface;
use OCA\Shillinq\Kernel\Contracts\PaymentRunReconciliationServiceInterface;
use OCA\Shillinq\Kernel\Contracts\PaymentRunSubmissionServiceInterface;
use OCA\Shillinq\PaymentRun\PaymentBlockChecker;
use OCA\Shillinq\PaymentRun\PaymentRunExportService;
use OCA\Shillinq\PaymentRun\PaymentRunProposalService;
use OCA\Shillinq\PaymentRun\PaymentRunProviderSubmission;
use OCA\Shillinq\PaymentRun\PaymentRunReconciliationService;
use OCA\Shillinq\PaymentRun\PaymentRunContractRegistrar;
use OCP\AppFramework\Bootstrap\IRegistrationContext;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\Shillinq\PaymentRun\PaymentRunContractRegistrar::class)]
final class PaymentRunContractRegistrarTest extends TestCase {
	/**
	 * Every PaymentRun contract is aliased to exactly its implementation.
	 *
	 * @return void
	 */
	public function testEachContractIsBoundToItsImplementation(): void {
		$aliases = [];
		$context = $this->createMock(IRegistrationContext::class);
		$context->expects($this->exactly(5))->method('registerServiceAlias')->willReturnCallback(
			static function (string $alias, string $target) use (&$aliases): void {
				$aliases[$alias] = $target;
			}
		);

		(new PaymentRunContractRegistrar())->register($context);

		$this->assertSame(
			[
				PaymentBlockCheckerInterface::class => PaymentBlockChecker::class,
				PaymentRunExportServiceInterface::class => PaymentRunExportService::class,
				PaymentRunProposalServiceInterface::class => PaymentRunProposalService::class,
				PaymentRunReconciliationServiceInterface::class => PaymentRunReconciliationService::class,
				PaymentRunSubmissionServiceInterface::class => PaymentRunProviderSubmission::class,
			],
			$aliases
		);
	}//end testEachContractIsBoundToItsImplementation()
}//end class
