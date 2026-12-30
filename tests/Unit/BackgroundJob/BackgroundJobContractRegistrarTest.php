<?php

/**
 * Unit tests for BackgroundJobContractRegistrar.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\BackgroundJob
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

namespace OCA\Shillinq\Tests\Unit\BackgroundJob;

use OCA\Shillinq\BackgroundJob\BackgroundJobContractRegistrar;
use OCP\AppFramework\Bootstrap\IRegistrationContext;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Pins the registrations BackgroundJobContractRegistrar makes.
 */
#[CoversClass(\OCA\Shillinq\BackgroundJob\BackgroundJobContractRegistrar::class)]
final class BackgroundJobContractRegistrarTest extends TestCase {

	/**
	 * It currently registers nothing.
	 *
	 * @return void
	 */
	public function testRegister(): void {
		$context = $this->createMock(IRegistrationContext::class);
		$context->expects(self::never())->method('registerServiceAlias');
		$context->expects(self::never())->method('registerService');
		$context->expects(self::never())->method('registerEventListener');
		(new BackgroundJobContractRegistrar())->register($context);

	}//end testRegister()
}//end class
