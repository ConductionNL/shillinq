<?php

/**
 * Unit tests for IntegrationContractRegistrar.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Integration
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

namespace OCA\Shillinq\Tests\Unit\Integration;

use OCA\Shillinq\Integration\IntegrationContractRegistrar;
use OCP\AppFramework\Bootstrap\IRegistrationContext;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Pins the registrations IntegrationContractRegistrar makes.
 */
#[CoversClass(\OCA\Shillinq\Integration\IntegrationContractRegistrar::class)]
final class IntegrationContractRegistrarTest extends TestCase {

	/**
	 * Each leaf provider contract is aliased to its implementation, in order.
	 *
	 * @return void
	 */
	public function testRegister(): void {
		$context = $this->createMock(IRegistrationContext::class);
		$aliases = [];
		$context->expects(self::exactly(3))->method('registerServiceAlias')->willReturnCallback(
			static function (string $alias, string $target) use (&$aliases): void {
				$aliases[$alias] = $target;
			}
		);
		(new IntegrationContractRegistrar())->register($context);

		self::assertSame(
			[
				'OCA\\Shillinq\\Kernel\\Contracts\\ContractLeafProviderInterface' => 'OCA\\Shillinq\\Integration\\ContractLeafProvider',
				'OCA\\Shillinq\\Kernel\\Contracts\\FinancialDocumentLeafProviderInterface' => 'OCA\\Shillinq\\Integration\\FinancialDocumentLeafProvider',
				'OCA\\Shillinq\\Kernel\\Contracts\\PaymentRequestLeafProviderInterface' => 'OCA\\Shillinq\\Integration\\PaymentRequestLeafProvider',
			],
			$aliases
		);

	}//end testRegister()
}//end class
