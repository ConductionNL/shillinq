<?php

/**
 * Unit tests for the RefusesUnreadyRequests trait.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec exclude Shared refusal helper, covered through the controllers that use it.
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Support;

use OCA\Shillinq\Kernel\Contracts\RegisterLocationInterface;
use OCA\Shillinq\Support\RefusesUnreadyRequests;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use PHPUnit\Framework\Attributes\CoversTrait;
use PHPUnit\Framework\TestCase;

/**
 * Tests the refusal that comes before any lookup.
 */
#[CoversTrait(RefusesUnreadyRequests::class)]
class RefusesUnreadyRequestsTest extends TestCase {

	/**
	 * An object that uses the trait over a register that is or is not available.
	 *
	 * @param boolean $available Whether OpenRegister is available.
	 *
	 * @return object An object whose `refuse()` calls the trait's refusal.
	 */
	private function refuser(bool $available): object {
		$settings = $this->createStub(type: RegisterLocationInterface::class);
		$settings->method(constraint: 'isOpenRegisterAvailable')->willReturn(value: $available);

		return new class($settings) {
			use RefusesUnreadyRequests;

			/**
			 * Constructor.
			 *
			 * @param RegisterLocationInterface $settings Where the register lives.
			 */
			public function __construct(private readonly RegisterLocationInterface $settings) {
			}//end __construct()

			/**
			 * Call the trait's refusal.
			 *
			 * @param mixed  $userId        The signed-in user id or null.
			 * @param string $appointmentId The appointment id.
			 *
			 * @return JSONResponse|null
			 */
			public function refuse(mixed $userId, string $appointmentId): ?JSONResponse {
				return $this->refusalBeforeLookup(userId: $userId, appointmentId: $appointmentId);
			}//end refuse()
		};
	}//end refuser()

	/**
	 * Nobody signed in is refused with 401 before anything else is checked.
	 *
	 * @return void
	 */
	public function testNoUserIsUnauthorised(): void {
		$response = $this->refuser(available: false)->refuse(null, '');

		$this->assertSame(expected: Http::STATUS_UNAUTHORIZED, actual: $response?->getStatus());
		$this->assertSame(expected: ['error' => 'Not authenticated'], actual: $response?->getData());
	}//end testNoUserIsUnauthorised()

	/**
	 * An empty appointment id is a bad request, even when OpenRegister is down.
	 *
	 * @return void
	 */
	public function testEmptyIdIsABadRequest(): void {
		$response = $this->refuser(available: false)->refuse('alice', '');

		$this->assertSame(expected: Http::STATUS_BAD_REQUEST, actual: $response?->getStatus());
		$this->assertSame(expected: ['error' => 'appointmentId is required'], actual: $response?->getData());
	}//end testEmptyIdIsABadRequest()

	/**
	 * A valid request while OpenRegister is unavailable gets 503.
	 *
	 * @return void
	 */
	public function testUnavailableRegisterIsServiceUnavailable(): void {
		$response = $this->refuser(available: false)->refuse('alice', 'a-1');

		$this->assertSame(expected: Http::STATUS_SERVICE_UNAVAILABLE, actual: $response?->getStatus());
		$this->assertSame(expected: ['error' => 'OpenRegister unavailable'], actual: $response?->getData());
	}//end testUnavailableRegisterIsServiceUnavailable()

	/**
	 * A signed-in request with an id and an available register is not refused.
	 *
	 * @return void
	 */
	public function testReadyRequestIsNotRefused(): void {
		$this->assertNull(actual: $this->refuser(available: true)->refuse('alice', 'a-1'));
	}//end testReadyRequestIsNotRefused()
}//end class
