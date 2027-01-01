<?php

/**
 * Unit tests for BudgetContractRegistrar.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Budget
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

namespace OCA\Shillinq\Tests\Unit\Budget;

use OCA\Shillinq\Budget\BudgetContractRegistrar;
use OCA\Shillinq\Budget\BudgetEditingService;
use OCA\Shillinq\Kernel\Contracts\BudgetEditingServiceInterface;
use OCP\AppFramework\Bootstrap\IRegistrationContext;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The budget editing contract resolves to its implementation.
 *
 *
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 */
#[CoversClass(\OCA\Shillinq\Budget\BudgetContractRegistrar::class)]
final class BudgetContractRegistrarTest extends TestCase {

	/**
	 * The interface is aliased to the service, once.
	 *
	 * @return void
	 */
	public function testTheEditingContractIsAliasedToTheService(): void {
		$context = $this->createMock(IRegistrationContext::class);
		$context->expects(self::once())
			->method('registerServiceAlias')
			->with(BudgetEditingServiceInterface::class, BudgetEditingService::class);

		(new BudgetContractRegistrar())->register($context);

	}//end testTheEditingContractIsAliasedToTheService()
}//end class
