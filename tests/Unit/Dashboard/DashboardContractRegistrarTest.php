<?php

/**
 * Unit tests for DashboardContractRegistrar.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Dashboard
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

namespace OCA\Shillinq\Tests\Unit\Dashboard;

use OCA\Shillinq\Dashboard\DashboardContractRegistrar;
use OCP\AppFramework\Bootstrap\IRegistrationContext;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Pins the registrations DashboardContractRegistrar makes.
 */
#[CoversClass(\OCA\Shillinq\Dashboard\DashboardContractRegistrar::class)]
final class DashboardContractRegistrarTest extends TestCase {

	/**
	 * The BBV compliance widget contract is aliased to its implementation.
	 *
	 * @return void
	 */
	public function testRegister(): void {
		$context = $this->createMock(IRegistrationContext::class);
		$context->expects(self::once())->method('registerServiceAlias')->with(
			'OCA\\Shillinq\\Kernel\\Contracts\\BBVComplianceWidgetInterface',
			'OCA\\Shillinq\\Dashboard\\BBVComplianceWidget'
		);
		(new DashboardContractRegistrar())->register($context);

	}//end testRegister()
}//end class
