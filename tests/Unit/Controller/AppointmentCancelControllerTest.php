<?php

/**
 * Unit tests for AppointmentCancelController.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Controller
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/bookings-cancellation-rules/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Controller;

use OCA\Shillinq\Controller\AppointmentCancelController;
use OCA\Shillinq\Service\AdministrationContextService;
use OCA\Shillinq\Service\Booking\AppointmentRefundPayer;
use OCA\Shillinq\Service\CancellationService;
use OCA\Shillinq\Service\RegisterLocation;
use OCP\AppFramework\Http;
use OCP\IRequest;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * Tests for the DELETE /api/v1/appointments/{appointmentId} cancel route.
 *
 * @spec openspec/specs/bookings-cancellation-rules/spec.md
 */
final class AppointmentCancelControllerTest extends TestCase {

	/**
	 * Auth/context mock.
	 *
	 * @var AdministrationContextService&MockObject
	 */
	private AdministrationContextService&MockObject $context;

	/**
	 * Request mock.
	 *
	 * @var IRequest&MockObject
	 */
	private IRequest&MockObject $request;

	/**
	 * Fake ObjectService.
	 *
	 * @var object
	 */
	private object $objects;

	/**
	 * Refund payer mock; hands the appointment back unchanged unless a test says otherwise.
	 *
	 * @var AppointmentRefundPayer&MockObject
	 */
	private AppointmentRefundPayer&MockObject $refunds;

	/**
	 * Build the mocks.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->context = $this->createMock(AdministrationContextService::class);
		$this->request = $this->createMock(IRequest::class);
		$this->refunds = $this->createMock(AppointmentRefundPayer::class);
		$this->request->method('getParam')->willReturnCallback(
			static fn (string $name, $default = null) => ($name === 'reason') ? 'customer_request' : $default
		);
	}//end setUp()

	/**
	 * Build the controller over the given stored appointments.
	 *
	 * @param array<int, array<string, mixed>> $stored     Appointments in the register.
	 * @param array<string, mixed>             $refundSets Fields the refund payer sets on the appointment.
	 *
	 * @return AppointmentCancelController
	 */
	private function makeController(array $stored, array $refundSets = []): AppointmentCancelController {
		$this->refunds->method('pay')->willReturnCallback(
			static fn (object $objects, array $cancelled): array => array_merge($cancelled, $refundSets)
		);
		$this->objects = new class($stored) {
			/**
			 * @var array<int, array<string, mixed>>
			 */
			public array $records;

			/**
			 * @var array<int, array<string, mixed>>
			 */
			public array $saved = [];

			/**
			 * @param array<int, array<string, mixed>> $records Stored records.
			 */
			public function __construct(array $records) {
				$this->records = $records;
			}//end __construct()

			/**
			 * @param string $_r Ignored.
			 *
			 * @return self
			 */
			public function setRegister(string $_r): self {
				return $this;
			}//end setRegister()

			/**
			 * @param string $_s Ignored.
			 *
			 * @return self
			 */
			public function setSchema(string $_s): self {
				return $this;
			}//end setSchema()

			/**
			 * @param array<string, mixed> $query The query.
			 *
			 * @return array<int, array<string, mixed>>
			 */
			public function findAll(array $query): array {
				$id = $query['filters']['appointmentId'];
				return array_values(array_filter($this->records, static fn (array $r): bool => ($r['appointmentId'] ?? '') === $id));
			}//end findAll()

			/**
			 * @param array<string, mixed> $object Object to save.
			 * @param mixed $options Save options.
			 *
			 * @return array<string, mixed>
			 */
			public function saveObject(array $object, mixed $options = null): array {
				$this->saved[] = $object;
				return $object;
			}//end saveObject()
		};

		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturn($this->objects);
		$settings = $this->createMock(RegisterLocation::class);
		$settings->method('isOpenRegisterAvailable')->willReturn(true);
		$settings->method('getRegisterSlug')->willReturn('shillinq');
		$logger = $this->createMock(LoggerInterface::class);

		return new AppointmentCancelController(
			request: $this->request,
			container: $container,
			settings: $settings,
			context: $this->context,
			cancellation: new CancellationService($logger),
			refunds: $this->refunds,
			logger: $logger,
		);
	}//end makeController()

	/**
	 * A stored appointment starting far in the future, with a free-cancellation policy.
	 *
	 * @return array<string, mixed>
	 */
	private function appointment(): array {
		return [
			'appointmentId' => 'a1',
			'administrationId' => 'adm',
			'appointmentCost' => 10000,
			'startTime' => '2099-01-10T10:00:00Z',
			'appliedPolicy' => ['lateFeeBrackets' => [['daysBeforeStart' => 2, 'percentage' => 50]]],
		];
	}//end appointment()

	/**
	 * A signed-in caller cancels: refund set, status pending, caller recorded, saved once.
	 *
	 * @return void
	 */
	public function testACancellationIsSavedAndAttributedToTheCaller(): void {
		$this->context->method('currentUserId')->willReturn('alice');
		$this->context->method('canAccess')->willReturn(true);
		$controller = $this->makeController([$this->appointment()]);

		$response = $controller->cancel('a1');

		self::assertSame(Http::STATUS_OK, $response->getStatus());
		self::assertSame('alice', $response->getData()['cancelledBy']);
		self::assertSame('pending', $response->getData()['refundStatus']);
		self::assertSame(10000, $response->getData()['refundAmount']);
		self::assertCount(1, $this->objects->saved);
		self::assertSame('cancelled', $this->objects->saved[0]['status']);
		self::assertSame('alice', $this->objects->saved[0]['cancelledBy']);
	}//end testACancellationIsSavedAndAttributedToTheCaller()

	/**
	 * The refund the payer settled is what gets saved and answered.
	 *
	 * @spec openspec/specs/bookings-cancellation-rules/spec.md#scenario-refund-status-transitions
	 *
	 * @return void
	 */
	public function testThePaidRefundIsSavedAndAnswered(): void {
		$this->context->method('currentUserId')->willReturn('alice');
		$this->context->method('canAccess')->willReturn(true);
		$controller = $this->makeController([$this->appointment()], ['refundStatus' => 'processed', 'refundedAt' => '2099-01-01T10:00:00Z']);

		$response = $controller->cancel('a1');

		self::assertSame(Http::STATUS_OK, $response->getStatus());
		self::assertSame('processed', $response->getData()['refundStatus']);
		self::assertCount(1, $this->objects->saved);
		self::assertSame('processed', $this->objects->saved[0]['refundStatus']);
		self::assertSame('2099-01-01T10:00:00Z', $this->objects->saved[0]['refundedAt']);
	}//end testThePaidRefundIsSavedAndAnswered()

	/**
	 * A second request on a cancelled appointment answers 409 and saves nothing.
	 *
	 * @return void
	 */
	public function testASecondCancellationAnswers409(): void {
		$this->context->method('currentUserId')->willReturn('alice');
		$this->context->method('canAccess')->willReturn(true);
		$cancelled = $this->appointment() + ['cancelledAt' => '2099-01-01T00:00:00Z'];
		$controller = $this->makeController([$cancelled]);

		$response = $controller->cancel('a1');

		self::assertSame(Http::STATUS_CONFLICT, $response->getStatus());
		self::assertSame('already_cancelled', $response->getData()['error']);
		self::assertSame([], $this->objects->saved);
	}//end testASecondCancellationAnswers409()

	/**
	 * Anonymous callers get 401, other administrations 403, unknown ids 404.
	 *
	 * @return void
	 */
	public function testRefusals(): void {
		$this->context->method('currentUserId')->willReturnOnConsecutiveCalls(null, 'alice', 'alice');
		$this->context->method('canAccess')->willReturn(false);
		$controller = $this->makeController([$this->appointment()]);

		self::assertSame(Http::STATUS_UNAUTHORIZED, $controller->cancel('a1')->getStatus());
		self::assertSame(Http::STATUS_FORBIDDEN, $controller->cancel('a1')->getStatus());
		self::assertSame(Http::STATUS_NOT_FOUND, $controller->cancel('missing')->getStatus());
		self::assertSame([], $this->objects->saved);
	}//end testRefusals()
}//end class
