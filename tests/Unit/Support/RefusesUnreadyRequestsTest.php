<?php

/**
 * Unit tests for RefusesUnreadyRequests.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Support
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Support;

use OCA\Shillinq\Support\RefusesUnreadyRequests;
use OCP\AppFramework\Http;
use PHPUnit\Framework\TestCase;

/**
 * The refusal a controller gives before it looks an appointment request up.
 */
final class RefusesUnreadyRequestsTest extends TestCase {

	/**
	 * A caller with a user id, an appointment id and a reachable register gets no refusal.
	 *
	 * @return void
	 */
	public function testAReadyRequestIsNotRefused(): void {
		self::assertNull($this->refusal(userId: 'alice', appointmentId: 'a-1', available: true));
	}//end testAReadyRequestIsNotRefused()

	/**
	 * An anonymous caller is refused with 401 before anything else is checked.
	 *
	 * @return void
	 */
	public function testAnAnonymousCallerIsRefusedWith401(): void {
		$response = $this->refusal(userId: null, appointmentId: '', available: false);

		self::assertNotNull($response);
		self::assertSame(Http::STATUS_UNAUTHORIZED, $response->getStatus());
		self::assertSame(['error' => 'Not authenticated'], $response->getData());
	}//end testAnAnonymousCallerIsRefusedWith401()

	/**
	 * A signed-in caller without an appointment id is refused with 400.
	 *
	 * @return void
	 */
	public function testAMissingAppointmentIdIsRefusedWith400(): void {
		$response = $this->refusal(userId: 'alice', appointmentId: '', available: false);

		self::assertNotNull($response);
		self::assertSame(Http::STATUS_BAD_REQUEST, $response->getStatus());
		self::assertSame(['error' => 'appointmentId is required'], $response->getData());
	}//end testAMissingAppointmentIdIsRefusedWith400()

	/**
	 * A valid request is refused with 503 while OpenRegister is unavailable.
	 *
	 * @return void
	 */
	public function testAnUnavailableRegisterIsRefusedWith503(): void {
		$response = $this->refusal(userId: 'alice', appointmentId: 'a-1', available: false);

		self::assertNotNull($response);
		self::assertSame(Http::STATUS_SERVICE_UNAVAILABLE, $response->getStatus());
		self::assertSame(['error' => 'OpenRegister unavailable'], $response->getData());
	}//end testAnUnavailableRegisterIsRefusedWith503()

	/**
	 * Run the trait's refusal on a host object whose settings answer as given.
	 *
	 * @param mixed  $userId        The caller, null when anonymous.
	 * @param string $appointmentId The appointment id.
	 * @param bool   $available     Whether OpenRegister answers.
	 *
	 * @return \OCP\AppFramework\Http\JSONResponse|null The refusal.
	 */
	private function refusal(mixed $userId, string $appointmentId, bool $available): ?\OCP\AppFramework\Http\JSONResponse {
		$host = new class($available) {
			use RefusesUnreadyRequests;

			/**
			 * The settings the trait reads.
			 *
			 * @var object
			 */
			public object $settings;

			/**
			 * @param bool $available Whether OpenRegister answers.
			 */
			public function __construct(bool $available) {
				$this->settings = new class($available) {
					/**
					 * @param bool $available Whether OpenRegister answers.
					 */
					public function __construct(private bool $available) {
					}

					/**
					 * @return bool Whether OpenRegister answers.
					 */
					public function isOpenRegisterAvailable(): bool {
						return $this->available;
					}
				};
			}

			/**
			 * @param mixed  $userId        The caller.
			 * @param string $appointmentId The appointment id.
			 *
			 * @return \OCP\AppFramework\Http\JSONResponse|null The refusal.
			 */
			public function run(mixed $userId, string $appointmentId): ?\OCP\AppFramework\Http\JSONResponse {
				return $this->refusalBeforeLookup(userId: $userId, appointmentId: $appointmentId);
			}
		};

		return $host->run(userId: $userId, appointmentId: $appointmentId);
	}//end refusal()
}//end class
