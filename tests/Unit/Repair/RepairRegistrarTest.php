<?php

/**
 * Unit tests for RepairRegistrar.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Repair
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

namespace OCA\Shillinq\Tests\Unit\Repair;

use OCA\Shillinq\Repair\RepairRegistrar;
use OCP\AppFramework\Bootstrap\IRegistrationContext;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Pins the registrations RepairRegistrar makes.
 */
#[CoversClass(\OCA\Shillinq\Repair\RepairRegistrar::class)]
final class RepairRegistrarTest extends TestCase {

	/**
	 * The value migration port is aliased to its database implementation.
	 *
	 * @return void
	 */
	public function testRegister(): void {
		$context = $this->createMock(IRegistrationContext::class);
		$context->expects(self::once())->method('registerServiceAlias')->with(
			'OCA\\Shillinq\\Repair\\ValueMigrationPort',
			'OCA\\Shillinq\\Repair\\DbValueMigrationPort'
		);
		(new RepairRegistrar())->register($context);

	}//end testRegister()
}//end class
