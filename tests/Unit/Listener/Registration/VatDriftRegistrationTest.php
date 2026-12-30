<?php

/**
 * Unit tests for VatDriftRegistration.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Listener\Registration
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

namespace OCA\Shillinq\Tests\Unit\Listener\Registration;

use OCA\Shillinq\Listener\Registration\VatDriftRegistration;
use OCP\AppFramework\Bootstrap\IRegistrationContext;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Pins the registrations VatDriftRegistration makes.
 */
#[CoversClass(\OCA\Shillinq\Listener\Registration\VatDriftRegistration::class)]
final class VatDriftRegistrationTest extends TestCase {

	/**
	 * The period closed drift listener follows object updates.
	 *
	 * @return void
	 */
	public function testRegister(): void {
		$context = $this->createMock(IRegistrationContext::class);
		$context->expects(self::once())->method('registerEventListener')->with(
			'OCA\\OpenRegister\\Event\\ObjectUpdatedEvent',
			'OCA\\Shillinq\\Listener\\PeriodClosedDriftListener'
		);
		(new VatDriftRegistration())->register($context);

	}//end testRegister()
}//end class
