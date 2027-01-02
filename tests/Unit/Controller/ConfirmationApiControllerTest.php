<?php

/**
 * Unit tests for ConfirmationApiController.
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
 * @spec openspec/changes/archive/2026-06-14-bookings-confirm-flow/tasks.md#task-10
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Controller;

use OCA\Shillinq\Controller\ConfirmationApiController;
use OCA\Shillinq\Service\AdministrationContextService;
use OCA\Shillinq\Service\Booking\ConfirmationTokenService;
use OCA\Shillinq\Service\Booking\TokenConfirmationRunner;
use OCA\Shillinq\Service\Lifecycle\ObjectTransitionRunner;
use OCA\Shillinq\Service\RegisterLocation;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\BackgroundJob\IJobList;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserManager;
use OCP\Security\Bruteforce\IThrottler;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;

/**
 * Verifies HTTP status mapping, input validation and appointment masking
 * against the post-redesign 7-dep ConfirmationApiController constructor.
 */
final class ConfirmationApiControllerTest extends TestCase {
	/**
	 * Mock request.
	 *
	 * @var IRequest&MockObject
	 */
	private IRequest&MockObject $request;

	/**
	 * Mock DI container (lazy OR ObjectService).
	 *
	 * @var ContainerInterface&MockObject
	 */
	private ContainerInterface&MockObject $container;

	/**
	 * Mock settings.
	 *
	 * @var RegisterLocation&MockObject
	 */
	private RegisterLocation&MockObject $settings;

	/**
	 * Mock administration context (IDOR guard).
	 *
	 * @var AdministrationContextService&MockObject
	 */
	private AdministrationContextService&MockObject $context;

	/**
	 * Mock token service.
	 *
	 * @var ConfirmationTokenService&MockObject
	 */
	private ConfirmationTokenService&MockObject $tokens;

	/**
	 * Mock time factory.
	 *
	 * @var ITimeFactory&MockObject
	 */
	private ITimeFactory&MockObject $time;

	/**
	 * Mock logger.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface&MockObject $logger;

	/**
	 * Mock transition runner.
	 *
	 * @var ObjectTransitionRunner&MockObject
	 */
	private ObjectTransitionRunner&MockObject $transitions;

	/**
	 * Mock user manager: resolves the token's issuer.
	 *
	 * @var IUserManager&MockObject
	 */
	private IUserManager&MockObject $users;

	/**
	 * Mock job list: queues a confirmation without an issuer.
	 *
	 * @var IJobList&MockObject
	 */
	private IJobList&MockObject $jobs;

	/**
	 * The controller under test.
	 *
	 * @var ConfirmationApiController
	 */
	private ConfirmationApiController $controller;

	/**
	 * Set up fixtures.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->request = $this->createMock(IRequest::class);
		$this->container = $this->createMock(ContainerInterface::class);
		$this->settings = $this->createMock(RegisterLocation::class);
		$this->context = $this->createMock(AdministrationContextService::class);
		$this->tokens = $this->createMock(ConfirmationTokenService::class);
		$this->time = $this->createMock(ITimeFactory::class);
		$this->logger = $this->createMock(LoggerInterface::class);
		$this->transitions = $this->createMock(ObjectTransitionRunner::class);
		$this->users = $this->createMock(type: IUserManager::class);
		$this->jobs = $this->createMock(type: IJobList::class);

		// OR is always available unless a specific test overrides it.
		$this->settings->method('isOpenRegisterAvailable')->willReturn(true);
		$this->settings->method('getRegisterSlug')->willReturn('shillinq');

		// Deterministic clock for confirmedAt assertions. ITimeFactory's
		// contract returns mutable \DateTime; using \DateTimeImmutable here
		// triggers MockObject's strict return-type check.
		$this->time->method('getDateTime')->willReturn(
			new \DateTime('2026-05-22T12:30:00Z')
		);

		$this->controller = new ConfirmationApiController(
			$this->request,
			$this->container,
			$this->settings,
			$this->context,
			$this->tokens,
			$this->time,
			$this->createMock(IThrottler::class),
			new TokenConfirmationRunner(transitions: $this->transitions, users: $this->users, jobs: $this->jobs),
			$this->logger,
		);
	}//end setUp()

	/**
	 * lookupByToken without `token` query param yields a 400 without
	 * touching the token service.
	 *
	 * @return void
	 */
	public function testValidateRejectsMissingParams(): void {
		$this->request->method('getParam')->willReturn('');
		$this->tokens->expects($this->never())->method('validate');

		$response = $this->controller->lookupByToken();
		self::assertInstanceOf(JSONResponse::class, $response);
		self::assertSame(Http::STATUS_BAD_REQUEST, $response->getStatus());
	}//end testValidateRejectsMissingParams()

	/**
	 * A valid token returns 200 with a portal-safe appointment projection
	 * (no administrationId, no confirmationTokenId).
	 *
	 * @return void
	 */
	public function testValidateReturnsMaskedAppointment(): void {
		$this->request->method('getParam')->willReturnMap(
			[
				['token', '', 'rawtoken'],
				['appointmentId', '', 'apt-1'],
			]
		);
		$this->tokens->method('validate')->willReturn(
			['ok' => true, 'reason' => 'ok', 'token' => ['tokenId' => 'tok-1']]
		);

		$objectService = $this->makeObjectService(
			[
				[
					'appointmentId' => 'APT-1',
					'serviceName' => 'Consult',
					'startTime' => '2026-05-22T12:30:00Z',
					'administrationId' => 'adm-1',
					'confirmationTokenId' => 'tok-1',
				],
			]
		);
		$this->container->method('get')->willReturn($objectService);

		$response = $this->controller->lookupByToken();
		self::assertSame(Http::STATUS_OK, $response->getStatus());
		$data = $response->getData();
		self::assertTrue($data['ok']);
		self::assertSame('APT-1', $data['appointment']['appointmentId']);
		// Internal fields must not leak through the portal projection.
		self::assertArrayNotHasKey('administrationId', $data['appointment']);
		self::assertArrayNotHasKey('confirmationTokenId', $data['appointment']);
	}//end testValidateReturnsMaskedAppointment()

	/**
	 * An expired token surfaces in the dry-run body as `{ok:false,reason:expired}`
	 * on a HTTP 200 (so the portal can render a localised message). The
	 * status-mapping for confirm is covered separately by testConfirmRedeemedMapsTo403.
	 *
	 * @return void
	 */
	public function testValidateExpiredMapsTo403(): void {
		$this->request->method('getParam')->willReturnMap(
			[
				['token', '', 'rawtoken'],
				['appointmentId', '', 'apt-1'],
			]
		);
		$this->tokens->method('validate')->willReturn(
			['ok' => false, 'reason' => 'expired']
		);

		$response = $this->controller->lookupByToken();
		self::assertSame(Http::STATUS_OK, $response->getStatus());
		$data = $response->getData();
		self::assertFalse($data['ok']);
		self::assertSame('expired', $data['reason']);
	}//end testValidateExpiredMapsTo403()

	/**
	 * An invalid token surfaces in the dry-run body as `{ok:false,reason:invalid}`
	 * on a HTTP 200.
	 *
	 * @return void
	 */
	public function testValidateInvalidMapsTo401(): void {
		$this->request->method('getParam')->willReturnMap(
			[
				['token', '', 'rawtoken'],
				['appointmentId', '', 'apt-1'],
			]
		);
		$this->tokens->method('validate')->willReturn(
			['ok' => false, 'reason' => 'invalid']
		);

		$response = $this->controller->lookupByToken();
		self::assertSame(Http::STATUS_OK, $response->getStatus());
		$data = $response->getData();
		self::assertFalse($data['ok']);
		self::assertSame('invalid', $data['reason']);
	}//end testValidateInvalidMapsTo401()

	/**
	 * An anonymous confirm moves the appointment through the declared
	 * `confirmViaToken` transition and answers only the portal view: the
	 * customer's contact details and internal ids never reach the link holder.
	 *
	 * @return void
	 */
	public function testConfirmAnswersOnlyThePortalView(): void {
		$this->context->method('currentUserId')->willReturn(null);
		$this->request->method('getParam')->willReturn('rawtoken');
		$this->tokens->method('validate')->willReturn(
			['ok' => true, 'reason' => 'ok', 'token' => ['tokenId' => 'tok-1', 'createdBy' => 'scheduler']]
		);
		$issuer = $this->createMock(type: IUser::class);
		$this->users->method('get')->with('scheduler')->willReturn($issuer);
		$this->jobs->expects($this->never())->method('add');

		$objectService = $this->makeObjectService(
			[
				[
					'@self' => ['id' => 'uuid-apt-1'],
					'appointmentId' => 'APT-1',
					'status' => 'pending_confirmation',
				],
			]
		);
		$this->container->method('get')->willReturn($objectService);

		$this->transitions->expects($this->never())->method('runAsSystem');
		$this->transitions->expects($this->once())
			->method('runOnBehalfOf')
			->with(
				$issuer,
				'uuid-apt-1',
				'confirmViaToken',
				['confirmedAt' => '2026-05-22T12:30:00Z', 'confirmationTokenId' => 'tok-1']
			)
			->willReturn(
				[
					'@self' => ['id' => 'uuid-apt-1', 'owner' => 'admin'],
					'appointmentId' => 'APT-1',
					'serviceName' => 'Consult',
					'status' => 'confirmed',
					'customerEmail' => 'alice@example.nl',
					'customerPhone' => '+31600000000',
					'customerId' => 'cust-1',
					'customerUserId' => 'alice',
					'administrationId' => 'adm-1',
					'confirmationTokenId' => 'tok-1',
				]
			);
		$this->tokens->expects($this->once())->method('markRedeemed');

		$response = $this->controller->confirm('APT-1');
		self::assertSame(Http::STATUS_OK, $response->getStatus());
		$appointment = $response->getData()['appointment'];
		self::assertSame('confirmed', $appointment['status']);
		self::assertSame('APT-1', $appointment['appointmentId']);
		foreach (['@self', 'customerEmail', 'customerPhone', 'customerId', 'customerUserId', 'administrationId', 'confirmationTokenId'] as $leak) {
			self::assertArrayNotHasKey($leak, $appointment, $leak . ' leaked to the anonymous caller');
		}

		self::assertSame([], $objectService->saved, 'confirm wrote the appointment directly instead of through the transition');
	}//end testConfirmAnswersOnlyThePortalView()

	/**
	 * When the transition is refused (for instance the appointment is no
	 * longer pending), the token stays unredeemed and nothing leaks.
	 *
	 * @return void
	 */
	public function testConfirmRefusedTransitionKeepsTheTokenUnredeemed(): void {
		$this->request->method('getParam')->willReturn('rawtoken');
		$this->tokens->method('validate')->willReturn(
			['ok' => true, 'reason' => 'ok', 'token' => ['tokenId' => 'tok-1', 'createdBy' => 'scheduler']]
		);
		$this->users->method('get')->willReturn($this->createMock(type: IUser::class));

		$objectService = $this->makeObjectService(
			[['@self' => ['id' => 'uuid-apt-1'], 'appointmentId' => 'APT-1', 'status' => 'cancelled']]
		);
		$this->container->method('get')->willReturn($objectService);

		$this->transitions->method('runOnBehalfOf')
			->willThrowException(new \RuntimeException('Transition "confirmViaToken" is not allowed from state "cancelled".'));
		$this->tokens->expects($this->never())->method('markRedeemed');

		$response = $this->controller->confirm('APT-1');
		self::assertSame(Http::STATUS_CONFLICT, $response->getStatus());
		self::assertArrayNotHasKey('appointment', $response->getData());
	}//end testConfirmRefusedTransitionKeepsTheTokenUnredeemed()

	/**
	 * A token that names no issuer is never confirmed as the system on the
	 * request path (ADR-099 rule 9): the confirmation is queued and the
	 * caller gets 202 with the appointment as it stands; the token stays
	 * active for the job to redeem.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-06-14-bookings-confirm-flow/tasks.md#task-10
	 */
	public function testATokenWithoutIssuerIsConfirmedByAQueuedJob(): void {
		$this->request->method('getParam')->willReturn('rawtoken');
		$this->tokens->method('validate')->willReturn(
			['ok' => true, 'reason' => 'ok', 'token' => ['tokenId' => 'tok-1', 'createdBy' => 'system']]
		);
		$this->users->expects($this->never())->method('get');

		$objectService = $this->makeObjectService(
			records: [
				['@self' => ['id' => 'uuid-apt-1'], 'appointmentId' => 'APT-1', 'status' => 'pending_confirmation', 'customerEmail' => 'alice@example.nl'],
			]
		);
		$this->container->method('get')->willReturn($objectService);

		$this->transitions->expects($this->never())->method('runAsSystem');
		$this->transitions->expects($this->never())->method('runOnBehalfOf');
		$this->tokens->expects($this->never())->method('markRedeemed');
		$this->jobs->expects($this->once())->method('add')->with(
			\OCA\Shillinq\BackgroundJob\ConfirmAppointmentByTokenJob::class,
			[
				'appointmentUuid' => 'uuid-apt-1',
				'appointmentId' => 'APT-1',
				'tokenId' => 'tok-1',
				'confirmedAt' => '2026-05-22T12:30:00Z',
			]
		);

		$response = $this->controller->confirm('APT-1');
		self::assertSame(expected: Http::STATUS_ACCEPTED, actual: $response->getStatus());
		self::assertTrue(condition: $response->getData()['queued']);
		self::assertSame(expected: 'pending_confirmation', actual: $response->getData()['appointment']['status']);
		self::assertArrayNotHasKey(key: 'customerEmail', array: $response->getData()['appointment']);
	}//end testATokenWithoutIssuerIsConfirmedByAQueuedJob()

	/**
	 * An issuer that no longer exists is no one to act for: the confirmation
	 * is queued as for a token without an issuer.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-06-14-bookings-confirm-flow/tasks.md#task-10
	 */
	public function testAnIssuerThatIsGoneQueuesTheConfirmation(): void {
		$this->request->method('getParam')->willReturn('rawtoken');
		$this->tokens->method('validate')->willReturn(
			['ok' => true, 'reason' => 'ok', 'token' => ['tokenId' => 'tok-1', 'createdBy' => 'left-the-company']]
		);
		$this->users->method('get')->with('left-the-company')->willReturn(null);

		$objectService = $this->makeObjectService(
			records: [['@self' => ['id' => 'uuid-apt-1'], 'appointmentId' => 'APT-1', 'status' => 'pending_confirmation']]
		);
		$this->container->method('get')->willReturn($objectService);

		$this->transitions->expects($this->never())->method('runOnBehalfOf');
		$this->jobs->expects($this->once())->method('add');

		$response = $this->controller->confirm('APT-1');
		self::assertSame(expected: Http::STATUS_ACCEPTED, actual: $response->getStatus());
	}//end testAnIssuerThatIsGoneQueuesTheConfirmation()

	/**
	 * Confirming with an already-redeemed token maps to HTTP 403.
	 *
	 * @return void
	 */
	public function testConfirmRedeemedMapsTo403(): void {
		$this->request->method('getParam')->willReturn('rawtoken');
		$this->tokens->method('validate')->willReturn(
			['ok' => false, 'reason' => 'already_redeemed']
		);

		$response = $this->controller->confirm('apt-1');
		self::assertSame(Http::STATUS_FORBIDDEN, $response->getStatus());
	}//end testConfirmRedeemedMapsTo403()

	/**
	 * Every way a token can fail on confirm answers the status and message the
	 * spec scenarios name, and leaves the appointment alone (REQ-BCF-004, REQ-BCF-006).
	 *
	 * @param string $reason   The validation failure reason.
	 * @param int    $status   The expected HTTP status.
	 * @param string $message  The expected error message.
	 *
	 * @return void
	 */
	#[DataProvider('failedTokenProvider')]
	public function testConfirmAnswersEachFailedTokenWithItsStatusAndMessage(string $reason, int $status, string $message): void {
		$this->request->method('getParam')->willReturn('rawtoken');
		$this->tokens->method('validate')->willReturn(['ok' => false, 'reason' => $reason]);
		$this->jobs->expects($this->never())->method('add');

		$response = $this->controller->confirm('apt-1');

		self::assertSame($status, $response->getStatus());
		self::assertSame(['error' => $message], $response->getData());
	}//end testConfirmAnswersEachFailedTokenWithItsStatusAndMessage()

	/**
	 * The failed-token reasons with the answer each one maps to.
	 *
	 * @return array<string, array{0: string, 1: int, 2: string}>
	 */
	public static function failedTokenProvider(): array {
		return [
			'expired' => ['expired', Http::STATUS_FORBIDDEN, 'Token has expired'],
			'wrong token string' => ['invalid', Http::STATUS_UNAUTHORIZED, 'Invalid token'],
			'already redeemed' => ['already_redeemed', Http::STATUS_FORBIDDEN, 'Token has already been used'],
			'revoked' => ['revoked', Http::STATUS_FORBIDDEN, 'Token is no longer valid; request a new confirmation email'],
		];
	}//end failedTokenProvider()

	/**
	 * Resend success returns a 200 with `{ok:true,tokenId,sent}`. Authenticated
	 * customer of the appointment is the canonical happy path.
	 *
	 * @return void
	 */
	public function testResendSuccess(): void {
		$this->context->method('currentUserId')->willReturn('alice');

		$objectService = $this->makeObjectService(
			[
				[
					'appointmentId' => 'APT-1',
					'customerUserId' => 'alice',
					'customerEmail' => 'alice@example.nl',
				],
			]
		);
		$this->container->method('get')->willReturn($objectService);

		$this->tokens->method('resend')->willReturn(
			['tokenId' => 'tok-2', 'sent' => true]
		);

		$response = $this->controller->resend('apt-1');
		self::assertSame(Http::STATUS_OK, $response->getStatus());
		$data = $response->getData();
		self::assertTrue($data['ok']);
		self::assertSame('tok-2', $data['tokenId']);
		self::assertTrue($data['sent']);
		self::assertSame('Confirmation email resent', $data['message']);
	}//end testResendSuccess()

	/**
	 * Resend for a missing appointment maps to HTTP 404.
	 *
	 * @return void
	 */
	public function testResendNotFoundMapsTo404(): void {
		$this->context->method('currentUserId')->willReturn('alice');

		// findAll returns no records → controller surfaces 404.
		$objectService = $this->makeObjectService([]);
		$this->container->method('get')->willReturn($objectService);

		$response = $this->controller->resend('apt-x');
		self::assertSame(Http::STATUS_NOT_FOUND, $response->getStatus());
	}//end testResendNotFoundMapsTo404()

	/**
	 * Build a stub of OCA\OpenRegister\Service\ObjectService that returns a
	 * canned list from setRegister/setSchema/findAll, and is happy with
	 * saveObject() calls (returning whatever it was passed).
	 *
	 * @param array<int,array<string,mixed>> $records Records to return.
	 *
	 * @return object
	 */
	private function makeObjectService(array $records): object {
		return new class($records) {
			/**
			 * Canned records.
			 *
			 * @var array<int,array<string,mixed>>
			 */
			public array $records;

			/**
			 * Objects passed to saveObject().
			 *
			 * @var array<int,array<string,mixed>>
			 */
			public array $saved = [];

			/**
			 * @param array<int,array<string,mixed>> $records Canned records.
			 */
			public function __construct(array $records) {
				$this->records = $records;
			}

			/**
			 * @param string $_register Ignored.
			 *
			 * @return self
			 */
			public function setRegister(string $_register): self {
				return $this;
			}

			/**
			 * @param string $_schema Ignored.
			 *
			 * @return self
			 */
			public function setSchema(string $_schema): self {
				return $this;
			}

			/**
			 * @param array<string,mixed> $config Ignored.
			 * @param bool                $_rbac  Ignored.
			 *
			 * @return array<int,array<string,mixed>>
			 */
			public function findAll(array $config = [], bool $_rbac = true): array {
				return $this->records;
			}

			/**
			 * Echo back the object as the controller expects a savable result.
			 *
			 * @param array<string,mixed> $object Object payload.
			 * @param string $register Register slug.
			 * @param string $schema Schema slug.
			 * @param bool   $_rbac  Ignored.
			 *
			 * @return array<string,mixed>
			 */
			public function saveObject(array $object, ObjectSaveOptions $options = new ObjectSaveOptions(), bool $_rbac = true, bool $_multitenancy = true): array {
				$register = $options->target->register;
				$schema = $options->target->schema;
				$this->saved[] = $object;
				return $object;
			}
		};
	}//end makeObjectService()
}//end class
