<?php

/**
 * Unit tests for ProjectHoursRegistration.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Listener
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/bookkeeping-consultancy-project-accounting/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Listener;

use OCA\OpenRegister\Event\ObjectCreatedEvent;
use OCA\OpenRegister\Event\ObjectDeletedEvent;
use OCA\OpenRegister\Event\ObjectUpdatedEvent;
use OCA\Shillinq\Listener\AssignmentHoursListener;
use OCA\Shillinq\Listener\PrepaidDrawdownListener;
use OCA\Shillinq\Listener\Registration\ProjectHoursRegistration;
use OCA\Shillinq\Listener\SickDayForecastListener;
use OCP\AppFramework\Bootstrap\IRegistrationContext;
use PHPUnit\Framework\TestCase;

/**
 * The project hours registration listens to the right object events with the right listeners.
 *
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 */
final class ProjectHoursRegistrationTest extends TestCase {

	/**
	 * Hours and drawdown follow create, update and delete; the sick day forecast follows create and update.
	 *
	 * @return void
	 */
	public function testEachListenerIsRegisteredForItsEvents(): void {
		$registered = [];
		$context    = $this->createStub(IRegistrationContext::class);
		$context->method('registerEventListener')->willReturnCallback(
			static function (string $event, string $listener) use (&$registered, $context): IRegistrationContext {
				$registered[$listener][] = $event;
				return $context;
			}
		);

		(new ProjectHoursRegistration())->register(context: $context);

		$all = [ObjectCreatedEvent::class, ObjectUpdatedEvent::class, ObjectDeletedEvent::class];
		$this->assertSame(expected: $all, actual: $registered[AssignmentHoursListener::class]);
		$this->assertSame(expected: $all, actual: $registered[PrepaidDrawdownListener::class]);
		$this->assertSame(expected: [ObjectCreatedEvent::class, ObjectUpdatedEvent::class], actual: $registered[SickDayForecastListener::class]);
		$this->assertCount(expectedCount: 3, haystack: $registered);

	}//end testEachListenerIsRegisteredForItsEvents()
}//end class
