<?php

/**
 * Unit tests for PaymentRequestActionController.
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
 * @spec openspec/specs/object-payment-requests/spec.md (REQ-SOPR-004)
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Controller;

use OCA\Shillinq\Controller\PaymentRequestActionController;
use OCA\Shillinq\Integration\PaymentRequestLeafProvider;
use OCA\Shillinq\Kernel\Contracts\PaymentSettlementServiceInterface;
use OCA\Shillinq\Service\FeeScheduleService;
use OCA\Shillinq\Service\ObjectPaymentRequestValidator;
use OCA\Shillinq\Service\PaymentActionAppGrant;
use OCA\Shillinq\Service\PaymentActionAuthorizer;
use OCA\Shillinq\Service\PaymentSettlementService;
use OCA\Shillinq\Tests\Unit\Service\Support\DuckObjectServiceAdapter;
use OCP\AppFramework\Http;
use OCP\App\IAppManager;
use OCP\IAppConfig;
use OCP\IGroupManager;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use OCP\Mail\IMailer;
use OCP\Mail\IMessage;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;

/**
 * Covers the two panel actions and, above all, who is refused (REQ-SOPR-004).
 */
final class PaymentRequestActionControllerTest extends TestCase {
	/**
	 * Requests written by the object-service double.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	private array $saved = [];

	/**
	 * Messages handed to the mailer.
	 *
	 * @var array<int, IMessage>
	 */
	private array $sent = [];

	/**
	 * Whether the mailer double refuses to send.
	 *
	 * @var bool
	 */
	private bool $mailerFails = false;

	/**
	 * The exception the object store throws on save, when set.
	 *
	 * @var \Throwable|null
	 */
	private ?\Throwable $saveFails = null;

	/**
	 * The configured register slug served by the app config double.
	 *
	 * @var string
	 */
	private string $registerSetting = 'shillinq';

	/**
	 * Register slugs the object-service double was pointed at, in order.
	 *
	 * @var array<int, string>
	 */
	private array $registersSeen = [];

	/**
	 * One stored pending request on a case.
	 *
	 * @param array<string, mixed> $overrides Fields to change.
	 *
	 * @return array<string, mixed> The row.
	 */
	private function storedRequest(array $overrides = []): array {
		return array_merge(
			[
				'id' => 'pr-1',
				'subjectKind' => 'object',
				'subject' => ['type' => 'case', 'register' => 'dossiq', 'schema' => 'Zaak', 'id' => 'zaak-7'],
				'requestType' => 'leges',
				'amount' => 45.0,
				'currency' => 'EUR',
				'state' => 'pending',
				'description' => 'Leges omgevingsvergunning',
				'paymentLink' => 'https://pay.example/pr-1',
				'debtor' => ['name' => 'J. de Vries', 'email' => 'j.devries@example.nl'],
			],
			$overrides
		);
	}//end storedRequest()

	/**
	 * Build the controller under test.
	 *
	 * @param array<string, array<int, array<string, mixed>>> $stored Rows per schema slug.
	 * @param bool $mayAdminister Whether the caller carries payment.administer.
	 * @param bool $mayRequest Whether the caller carries payment.request.
	 *
	 * @return PaymentRequestActionController The controller.
	 */
	private function makeController(
		array $stored,
		bool $mayAdminister,
		bool $mayRequest = true,
		?PaymentSettlementServiceInterface $settlements = null,
	): PaymentRequestActionController {
		$saved = &$this->saved;
		$registersSeen = &$this->registersSeen;
		$saveFails = &$this->saveFails;
		$double = new class($stored, $saved, $registersSeen, $saveFails) {
			/**
			 * The schema the fluent chain last selected.
			 *
			 * @var string
			 */
			private string $schema = '';

			/**
			 * @param array<string, array<int, array<string, mixed>>> $stored Rows per schema slug.
			 * @param array<int, array<string, mixed>> $saved Sink.
			 * @param array<int, string> $registersSeen Register sink.
			 * @param \Throwable|null $saveFails The exception a save throws, when set.
			 */
			public function __construct(
				private array $stored,
				private array &$saved,
				private array &$registersSeen,
				private ?\Throwable &$saveFails,
			) {
			}

			public function setRegister(string $register): static {
				$this->registersSeen[] = $register;
				if ($register === 'no-such-register') {
					// As OpenRegister's RegisterMapper answers a register it does not have.
					throw new \OCP\AppFramework\Db\DoesNotExistException('Did expect one result but found none');
				}

				return $this;
			}

			public function setSchema(string $schema): static {
				$this->schema = $schema;
				return $this;
			}

			/**
			 * @param array<string, mixed> $params Query params.
			 *
			 * @return array<int, array<string, mixed>>
			 */
			public function findAll(array $params = []): array {
				return ($this->stored[$this->schema] ?? []);
			}

			/**
			 * The stored row of the selected schema with this id, as OpenRegister's find() reads by uuid.
			 *
			 * @param int|string $id The id.
			 *
			 * @return array<string, mixed>|null
			 */
			public function find(int|string $id): ?array {
				foreach (($this->stored[$this->schema] ?? []) as $row) {
					if (is_array($row) === true && (string)($row['id'] ?? '') === (string)$id) {
						return $row;
					}
				}

				return null;
			}

			/**
			 * @param array<string, mixed> $object Object to persist.
			 * @param string $register Register slug.
			 * @param string $schema Schema slug.
			 *
			 * @return array<string, mixed>
			 */
			public function saveObject(array $object, ObjectSaveOptions $options = new ObjectSaveOptions(), bool $_rbac = true, bool $_multitenancy = true): array {
				$register = $options->target->register ?? '';
				$schema = $options->target->schema ?? '';
				if ($this->saveFails !== null) {
					throw $this->saveFails;
				}

				$this->saved[] = $object;
				return $object;
			}
		};

		$appConfig = $this->createMock(IAppConfig::class);
		$registerSetting = $this->registerSetting;
		$appConfig->method('getValueString')->willReturnCallback(
			static function (string $app, string $key, string $default = '') use ($mayAdminister, $mayRequest, $registerSetting): string {
				if ($key === PaymentActionAuthorizer::CONFIG_ACTION_GROUPS) {
					return json_encode(
						[
							PaymentActionAuthorizer::ACTION_ADMINISTER => ($mayAdminister === true ? ['finance'] : ['treasury']),
							PaymentActionAuthorizer::ACTION_REQUEST => ($mayRequest === true ? ['finance'] : ['treasury']),
						],
						JSON_THROW_ON_ERROR
					);
				}

				return ($key === 'register' ? $registerSetting : $default);
			}
		);

		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('handler');
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);

		$groupManager = $this->createMock(IGroupManager::class);
		$groupManager->method('isAdmin')->willReturn(false);
		$groupManager->method('isInGroup')->willReturnCallback(
			static fn (string $uid, string $group): bool => ($group === 'finance')
		);

		$mailer = $this->createMock(IMailer::class);
		$mailer->method('createMessage')->willReturnCallback(fn (): IMessage => $this->createMock(IMessage::class));
		$mailer->method('send')->willReturnCallback(
			function (IMessage $message): array {
				if ($this->mailerFails === true) {
					throw new \RuntimeException('smtp refused the message');
				}

				$this->sent[] = $message;
				return [];
			}
		);

		$objectService = new DuckObjectServiceAdapter(inner: $double);
		$authorizer = new PaymentActionAuthorizer(appConfig: $appConfig, userSession: $session, groupManager: $groupManager);
		$logger = $this->createMock(LoggerInterface::class);
		$feeSchedules = new FeeScheduleService(objectService: $objectService, appConfig: $appConfig, logger: $logger);

		return new PaymentRequestActionController(
			'shillinq',
			$this->createMock(IRequest::class),
			$objectService,
			$authorizer,
			$mailer,
			$appConfig,
			$logger,
			$feeSchedules,
			new PaymentRequestLeafProvider(
				objectService: $objectService,
				validator: new ObjectPaymentRequestValidator(),
				appConfig: $appConfig,
				authorizer: $authorizer,
				feeSchedules: $feeSchedules,
				settlements: new PaymentSettlementService(),
				appGrant: new PaymentActionAppGrant(appConfig: $appConfig, appManager: $this->createMock(IAppManager::class)),
			),
			($settlements ?? new PaymentSettlementService()),
		);
	}//end makeController()

	/**
	 * A signed-in handler who does NOT carry payment.administer is refused, and
	 * nothing is mailed or written. This is the least privileged principal that
	 * should be refused: a real user with a real session, not an anonymous one
	 * (REQ-SOPR-004).
	 *
	 * @return void
	 */
	public function testHandlerWithoutTheActionCannotSendTheLink(): void {
		$controller = $this->makeController(['PaymentRequest' => [$this->storedRequest()]], mayAdminister: false);

		$response = $controller->send('pr-1');

		self::assertSame(Http::STATUS_FORBIDDEN, $response->getStatus());
		self::assertSame([], $this->sent);
		self::assertSame([], $this->saved);
	}//end testHandlerWithoutTheActionCannotSendTheLink()

	/**
	 * The same refusal on the settlement, which is the one that moves money.
	 *
	 * @return void
	 */
	public function testHandlerWithoutTheActionCannotSettle(): void {
		$controller = $this->makeController(['PaymentRequest' => [$this->storedRequest()]], mayAdminister: false);

		$response = $controller->settle('pr-1', 'PIN-2026-0001', 'pin');

		self::assertSame(Http::STATUS_FORBIDDEN, $response->getStatus());
		self::assertSame([], $this->saved);
	}//end testHandlerWithoutTheActionCannotSettle()

	/**
	 * A permitted handler mails the link and the request records when it went
	 * out, so a second click is a deliberate resend and not a guess.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/object-payment-requests/spec.md#scenario-a-handler-sends-the-link-from-the-case
	 */
	public function testPermittedHandlerSendsTheLinkAndRecordsIt(): void {
		$controller = $this->makeController(['PaymentRequest' => [$this->storedRequest()]], mayAdminister: true);

		$response = $controller->send('pr-1');

		self::assertSame(Http::STATUS_OK, $response->getStatus());
		self::assertCount(1, $this->sent);
		self::assertCount(1, $this->saved);
		self::assertArrayHasKey('linkSentAt', $this->saved[0]);
	}//end testPermittedHandlerSendsTheLinkAndRecordsIt()

	/**
	 * A request with no debtor email is refused rather than mailed nowhere.
	 *
	 * @return void
	 */
	public function testARequestWithoutADebtorEmailIsNotSent(): void {
		$controller = $this->makeController(['PaymentRequest' => [$this->storedRequest(['debtor' => ['name' => 'J. de Vries']])]], mayAdminister: true);

		$response = $controller->send('pr-1');

		self::assertSame(Http::STATUS_BAD_REQUEST, $response->getStatus());
		self::assertSame([], $this->sent);
	}//end testARequestWithoutADebtorEmailIsNotSent()

	/**
	 * A settlement by other means needs the reference a later bank match will
	 * look for; without one, nothing is written.
	 *
	 * @return void
	 */
	public function testSettlementNeedsAReference(): void {
		$controller = $this->makeController(['PaymentRequest' => [$this->storedRequest()]], mayAdminister: true);

		$response = $controller->settle('pr-1', '   ', 'pin');

		self::assertSame(Http::STATUS_BAD_REQUEST, $response->getStatus());
		self::assertSame(
			['message' => 'A settlement needs the reference a later bank reconciliation will match on.', 'error' => 'settlement-reference-missing'],
			$response->getData()
		);
		self::assertSame([], $this->saved);
	}//end testSettlementNeedsAReference()

	/**
	 * An InvalidArgumentException that is not a settlement refusal is a logged
	 * 500 without its text, and nothing is written.
	 *
	 * @return void
	 */
	public function testAForeignSettlementFailureIsAServerError(): void {
		$real        = new PaymentSettlementService();
		$settlements = $this->createMock(PaymentSettlementServiceInterface::class);
		$settlements->method('amountOf')->willReturnCallback(static fn (array $request): ?float => $real->amountOf(request: $request));
		$settlements->method('build')->willThrowException(new \InvalidArgumentException('cents overflow in /var/www/lib'));
		$controller = $this->makeController(['PaymentRequest' => [$this->storedRequest()]], mayAdminister: true, settlements: $settlements);

		$response = $controller->settle('pr-1', 'PIN-2026-0001', 'pin');

		self::assertSame(Http::STATUS_INTERNAL_SERVER_ERROR, $response->getStatus());
		self::assertSame(['error' => 'The settlement could not be recorded.'], $response->getData());
		self::assertSame([], $this->saved);
	}//end testAForeignSettlementFailureIsAServerError()

	/**
	 * A permitted handler settles a pending request, and the record says who did
	 * it and on what evidence.
	 *
	 * @return void
	 */
	public function testPermittedHandlerSettlesByOtherMeans(): void {
		$controller = $this->makeController(['PaymentRequest' => [$this->storedRequest()]], mayAdminister: true);

		$response = $controller->settle('pr-1', 'PIN-2026-0001', 'pin');

		self::assertSame(Http::STATUS_OK, $response->getStatus());
		self::assertCount(1, $this->saved);

		// The provider's own state is UNTOUCHED. Overwriting it is how a later
		// capture becomes invisible and the refund never happens (REQ-FPCR-003).
		self::assertSame('pending', $this->saved[0]['state']);

		$settlement = $this->saved[0]['settlements'][0];
		self::assertSame('PIN-2026-0001', $settlement['reference']);
		self::assertSame('pin', $settlement['method']);
		self::assertSame('handler', $settlement['actor']);
		self::assertSame(45.0, $settlement['amount']);
		self::assertSame('paid', $response->getData()['report']['state']);
	}//end testPermittedHandlerSettlesByOtherMeans()

	/**
	 * Cash at the desk that covers the request writes the settled edge in the
	 * same save, with the method as the route (REQ-SCON-009).
	 *
	 * @return void
	 *
	 * @spec openspec/specs/school-contributions/spec.md (REQ-SCON-009)
	 * @spec openspec/specs/school-contributions/spec.md#scenario-cash-at-the-school-desk-settles-it-too
	 */
	public function testSettleStampsTheSettledEdge(): void {
		$controller = $this->makeController(['PaymentRequest' => [$this->storedRequest()]], mayAdminister: true);

		$controller->settle('pr-1', 'KAS-2026-0001', 'cash');

		self::assertCount(1, $this->saved);
		self::assertSame('cash', $this->saved[0]['settledVia']);
		self::assertSame($this->saved[0]['settlements'][0]['settledAt'], $this->saved[0]['settledAt']);
	}//end testSettleStampsTheSettledEdge()

	/**
	 * A provider capture landing AFTER a counter payment is not lost: both are
	 * readable and the request reports the overpayment (REQ-FPCR-003).
	 *
	 * @return void
	 */
	public function testACaptureAfterAManualSettlementReportsAnOverpayment(): void {
		$alreadySettled = $this->storedRequest(
			[
				'state' => 'captured',
				'settlements' => [
					[
						'method' => 'pin',
						'amount' => 45.0,
						'reference' => 'PIN-2026-0001',
						'actor' => 'handler',
						'settledAt' => '2026-09-18T10:00:00Z',
						'reason' => '',
					],
				],
			]
		);
		$controller = $this->makeController(['PaymentRequest' => [$alreadySettled]], mayAdminister: true);

		$response = $controller->settle('pr-1', 'PIN-2026-0002', 'pin', 0.0, '');

		$report = $response->getData()['report'];
		self::assertSame('overpaid', $report['state']);
		self::assertSame(45.0 + 45.0 + 45.0 - 45.0, $report['over']);
		self::assertCount(2, $this->saved[0]['settlements']);
	}//end testACaptureAfterAManualSettlementReportsAnOverpayment()

	/**
	 * A waiver carries no bank evidence, so it needs the reason it was granted
	 * instead of a reference.
	 *
	 * @return void
	 */
	public function testAWaivedFeeNeedsItsReason(): void {
		$controller = $this->makeController(['PaymentRequest' => [$this->storedRequest()]], mayAdminister: true);

		$response = $controller->settle('pr-1', '', 'waived', 0.0, '');

		self::assertSame(Http::STATUS_BAD_REQUEST, $response->getStatus());
		self::assertSame([], $this->saved);
	}//end testAWaivedFeeNeedsItsReason()

	/**
	 * A request that is already captured cannot be settled a second time: that
	 * is how the same money gets booked twice.
	 *
	 * @return void
	 */
	public function testACapturedRequestSettledAgainReportsTheOverpayment(): void {
		$controller = $this->makeController(['PaymentRequest' => [$this->storedRequest(['state' => 'captured'])]], mayAdminister: true);

		$response = $controller->settle('pr-1', 'PIN-2026-0002', 'pin');

		// Not a conflict. Refusing here would leave a counter payment nobody
		// recorded; recording it is what makes the refund findable.
		self::assertSame(Http::STATUS_OK, $response->getStatus());
		self::assertSame('overpaid', $response->getData()['report']['state']);
	}//end testACapturedRequestSettledAgainReportsTheOverpayment()

	/**
	 * An unknown id is a 404, not a silent success.
	 *
	 * @return void
	 */
	public function testAnUnknownRequestIsNotFound(): void {
		$controller = $this->makeController([], mayAdminister: true);

		$response = $controller->settle('pr-nope', 'PIN-2026-0003', 'pin');

		self::assertSame(Http::STATUS_NOT_FOUND, $response->getStatus());
	}//end testAnUnknownRequestIsNotFound()

	/**
	 * Another stored request is never taken for the one asked for. The lookup
	 * reads by uuid; a findAll() filter on `id`, which OpenRegister matches no
	 * row for, made every live send and settle answer 404 (REQ-SOPR-004).
	 *
	 * @return void
	 */
	public function testOnlyTheRequestWithThatIdIsSettled(): void {
		$controller = $this->makeController(stored: ['PaymentRequest' => [$this->storedRequest()]], mayAdminister: true);

		$missing = $controller->settle(id: 'pr-other', settlementReference: 'PIN-2026-0004', method: 'pin');
		self::assertSame(expected: Http::STATUS_NOT_FOUND, actual: $missing->getStatus());
		self::assertSame(expected: [], actual: $this->saved);

		$found = $controller->settle(id: 'pr-1', settlementReference: 'PIN-2026-0004', method: 'pin');
		self::assertSame(expected: Http::STATUS_OK, actual: $found->getStatus());
	}//end testOnlyTheRequestWithThatIdIsSettled()
	/**
	 * A published fee for the case's type.
	 *
	 * @param array<string, mixed> $overrides Fields to change.
	 *
	 * @return array<string, mixed> The schedule row.
	 */
	private function feeSchedule(array $overrides = []): array {
		return array_merge(
			[
				'id' => 'fs-1',
				'targetApp' => 'dossiq',
				'register' => 'dossiq',
				'schema' => 'Zaak',
				'typeProperty' => 'caseType',
				'typeValue' => 'bouwvergunning',
				'amounts' => [['intakeChannel' => '', 'amount' => 245.0, 'currency' => 'EUR']],
				'currency' => 'EUR',
				'payAtIntake' => 'required',
				'legalBasis' => [
					'regulation' => 'Legesverordening 2026',
					'article' => '2.3.1',
					'effectiveDate' => '2026-01-01',
				],
				'validFrom' => '2020-01-01',
				'validTo' => '',
				'intakeChannel' => '',
			],
			$overrides
		);
	}//end feeSchedule()

	/**
	 * A clerk raises the published leges in one action, and the amount comes from
	 * the schedule rather than from the request body (REQ-SOPR-008).
	 *
	 * @return void
	 */
	public function testAClerkRaisesThePublishedLeges(): void {
		$controller = $this->makeController(
			[
				'Zaak' => [['id' => 'zaak-7', 'caseType' => 'bouwvergunning']],
				'FeeSchedule' => [$this->feeSchedule()],
			],
			mayAdminister: true,
		);

		$response = $controller->raiseLeges('dossiq', 'Zaak', 'zaak-7');

		self::assertSame(Http::STATUS_OK, $response->getStatus());

		$data = $response->getData();
		self::assertSame(245.0, $data['request']['amount']);
		self::assertSame('leges', $data['request']['requestType']);
		self::assertStringContainsString('Legesverordening 2026', (string)$data['request']['description']);
	}//end testAClerkRaisesThePublishedLeges()

	/**
	 * A leges request the store fails to save answers with a fixed slug and
	 * none of the exception's text; a refusal naming 403 still answers 403.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/security-endpoint-guards/spec.md#requirement-req-003-exception-responses-shall-not-leak-raw-exception-text
	 */
	public function testAFailedLegesCreateLeaksNoExceptionText(): void {
		// phpcs:disable CustomSniffs.Functions.NamedParameters
		$stored = [
			'Zaak' => [['id' => 'zaak-7', 'caseType' => 'bouwvergunning']],
			'FeeSchedule' => [$this->feeSchedule()],
		];

		$this->saveFails = new \RuntimeException('SQLSTATE[HY000] /var/www/data/oc_openregister_objects');
		$response = $this->makeController($stored, mayAdminister: true)->raiseLeges('dossiq', 'Zaak', 'zaak-7');

		self::assertSame(Http::STATUS_CONFLICT, $response->getStatus());
		self::assertSame('leges-create-failed', $response->getData()['error']);
		self::assertStringNotContainsString('SQLSTATE', (string)json_encode($response->getData()));

		$this->saveFails = new \RuntimeException('leaf answered 403 for zaak-7 owned by user bob');
		$response = $this->makeController($stored, mayAdminister: true)->raiseLeges('dossiq', 'Zaak', 'zaak-7');

		self::assertSame(Http::STATUS_FORBIDDEN, $response->getStatus());
		self::assertStringNotContainsString('bob', (string)json_encode($response->getData()));
		// phpcs:enable CustomSniffs.Functions.NamedParameters
	}//end testAFailedLegesCreateLeaksNoExceptionText()

	/**
	 * A type with no published fee answers 404 and raises nothing, rather than
	 * inventing a zero-amount request the citizen can never pay.
	 *
	 * @return void
	 */
	public function testATypeWithoutAPublishedFeeRaisesNothing(): void {
		$controller = $this->makeController(
			[
				'Zaak' => [['id' => 'zaak-8', 'caseType' => 'melding']],
				'FeeSchedule' => [$this->feeSchedule()],
			],
			mayAdminister: true,
		);

		$response = $controller->raiseLeges('dossiq', 'Zaak', 'zaak-8');

		self::assertSame(Http::STATUS_NOT_FOUND, $response->getStatus());
		self::assertSame([], $this->saved);
	}//end testATypeWithoutAPublishedFeeRaisesNothing()

	/**
	 * A clerk without the `payment.request` action is refused. This is the least
	 * privileged principal that should be refused here: someone who may see the
	 * case and may administer payments generally, but was not granted the right
	 * to raise a demand for money.
	 *
	 * @return void
	 */
	public function testAClerkWithoutTheRequestActionIsRefused(): void {
		$controller = $this->makeController(
			[
				'Zaak' => [['id' => 'zaak-7', 'caseType' => 'bouwvergunning']],
				'FeeSchedule' => [$this->feeSchedule()],
			],
			mayAdminister: true,
			mayRequest: false,
		);

		$response = $controller->raiseLeges('dossiq', 'Zaak', 'zaak-7');

		self::assertSame(Http::STATUS_FORBIDDEN, $response->getStatus());
		self::assertSame([], $this->saved);
	}//end testAClerkWithoutTheRequestActionIsRefused()

	/**
	 * A call that does not name its object is refused before anything is read.
	 *
	 * @return void
	 */
	public function testRaisingLegesNeedsAnObject(): void {
		$controller = $this->makeController([], mayAdminister: true);

		$response = $controller->raiseLeges('dossiq', 'Zaak', '');

		self::assertSame(Http::STATUS_BAD_REQUEST, $response->getStatus());
	}//end testRaisingLegesNeedsAnObject()

	/**
	 * A register this instance does not have is "No such object" (404), not the
	 * 500 OpenRegister's DoesNotExistException made of it (leges-at-intake 4.2,
	 * found live on an instance without dossiq).
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-07-leges-at-intake/tasks.md#task-4.2
	 */
	public function testRaisingLegesOnAnAbsentRegisterIsNoSuchObject(): void {
		$controller = $this->makeController(stored: ['FeeSchedule' => [$this->feeSchedule()]], mayAdminister: true);

		$response = $controller->raiseLeges(register: 'no-such-register', schema: 'Zaak', objectId: 'zaak-7');

		self::assertSame(expected: Http::STATUS_NOT_FOUND, actual: $response->getStatus());
		self::assertSame(expected: ['error' => 'No such object.'], actual: $response->getData());
		self::assertSame(expected: [], actual: $this->saved);
	}//end testRaisingLegesOnAnAbsentRegisterIsNoSuchObject()

	/**
	 * Settling without naming an amount means "the whole of what this request
	 * asks for". When the request's own amount cannot be read there is no whole
	 * to settle, so the call is refused and says why. The old cast made it a
	 * counter payment of 0.00 with a named clerk on it, which is a record of
	 * money arriving for nothing (REQ-FPCR-003).
	 *
	 * @return void
	 */
	public function testSettlingAnUnreadableAmountIsRefusedRatherThanRecordedAsZero(): void {
		$unreadable = $this->storedRequest(['amount' => null]);
		$controller = $this->makeController(['PaymentRequest' => [$unreadable]], mayAdminister: true);

		$response = $controller->settle('pr-1', 'PIN-2026-0009', 'pin', 0.0, '');

		self::assertSame(Http::STATUS_BAD_REQUEST, $response->getStatus());
		self::assertCount(0, $this->saved);

		// The sentence has to name the fallback, because that is what the clerk
		// has to do differently. "A settlement needs the amount that arrived",
		// which is what the builder says about the clerk's OWN input, sends
		// them looking at a field they left empty on purpose.
		self::assertStringContainsString('fall back', $response->getData()['error']);
	}//end testSettlingAnUnreadableAmountIsRefusedRatherThanRecordedAsZero()

	/**
	 * The refusal above is about the FALLBACK, not about settling at all. A
	 * clerk who names the amount that actually arrived may still record it
	 * against a request whose own amount is unreadable, and what the request
	 * then reports is that the sum cannot be done, never that it is settled.
	 *
	 * @return void
	 */
	public function testANamedAmountStillSettlesAgainstAnUnreadableRequest(): void {
		$unreadable = $this->storedRequest(['amount' => null]);
		$controller = $this->makeController(['PaymentRequest' => [$unreadable]], mayAdminister: true);

		$response = $controller->settle('pr-1', 'PIN-2026-0010', 'pin', 45.0, '');

		self::assertSame(Http::STATUS_OK, $response->getStatus());
		self::assertSame(45.0, $this->saved[0]['settlements'][0]['amount']);

		$report = $response->getData()['report'];
		self::assertSame('indeterminate', $report['state']);
		self::assertNull($report['due']);
	}//end testANamedAmountStillSettlesAgainstAnUnreadableRequest()

	/**
	 * Sending the link for an unknown request is a 404 and mails nothing.
	 *
	 * @return void
	 */
	public function testSendingAnUnknownRequestIsNotFound(): void {
		$controller = $this->makeController(['PaymentRequest' => []], mayAdminister: true);

		$response = $controller->send('pr-nope');

		self::assertSame(Http::STATUS_NOT_FOUND, $response->getStatus());
		self::assertSame(['error' => 'No payment request with that id.'], $response->getData());
		self::assertSame([], $this->sent);
	}//end testSendingAnUnknownRequestIsNotFound()

	/**
	 * A stored row that is not an array reads as no request.
	 *
	 * @return void
	 */
	public function testAnUnreadableStoredRowIsNotFound(): void {
		$controller = $this->makeController(['PaymentRequest' => ['not-a-row']], mayAdminister: true);

		$response = $controller->send('pr-1');

		self::assertSame(Http::STATUS_NOT_FOUND, $response->getStatus());
		self::assertSame([], $this->sent);
	}//end testAnUnreadableStoredRowIsNotFound()

	/**
	 * A request without a payment link (anything but pending) is refused with
	 * 400 rather than mailing a link-less message.
	 *
	 * @return void
	 */
	public function testARequestWithoutAPaymentLinkIsNotSent(): void {
		$controller = $this->makeController(
			['PaymentRequest' => [$this->storedRequest(['paymentLink' => ''])]],
			mayAdminister: true
		);

		$response = $controller->send('pr-1');

		self::assertSame(Http::STATUS_BAD_REQUEST, $response->getStatus());
		self::assertSame(
			['error' => 'This request has no payment link; only a pending request carries one.'],
			$response->getData()
		);
		self::assertSame([], $this->sent);
		self::assertSame([], $this->saved);
	}//end testARequestWithoutAPaymentLinkIsNotSent()

	/**
	 * A mailer failure answers 500 with a generic message and records no
	 * sent-at stamp.
	 *
	 * @return void
	 */
	public function testAMailerFailureRecordsNothing(): void {
		$this->mailerFails = true;
		$controller = $this->makeController(['PaymentRequest' => [$this->storedRequest()]], mayAdminister: true);

		$response = $controller->send('pr-1');

		self::assertSame(Http::STATUS_INTERNAL_SERVER_ERROR, $response->getStatus());
		self::assertSame(['error' => 'The payment link could not be sent.'], $response->getData());
		self::assertSame([], $this->saved);
	}//end testAMailerFailureRecordsNothing()

	/**
	 * A blanked register setting falls back to the default register rather
	 * than reading from the empty one.
	 *
	 * @return void
	 */
	public function testABlankRegisterSettingFallsBackToTheDefault(): void {
		$this->registerSetting = '';
		$controller = $this->makeController(['PaymentRequest' => [$this->storedRequest()]], mayAdminister: true);

		$response = $controller->send('pr-1');

		self::assertSame(Http::STATUS_OK, $response->getStatus());
		self::assertSame('shillinq', $this->registersSeen[0]);
		self::assertNotContains('', $this->registersSeen);
	}//end testABlankRegisterSettingFallsBackToTheDefault()

	/**
	 * Raising leges on an object that does not exist, or whose stored row is
	 * unreadable, is a 404 and writes nothing.
	 *
	 * @return void
	 */
	public function testRaisingLegesOnAMissingObjectIsNotFound(): void {
		foreach ([[], ['not-a-row']] as $rows) {
			$controller = $this->makeController(
				['Zaak' => $rows, 'FeeSchedule' => [$this->feeSchedule()]],
				mayAdminister: true,
			);

			$response = $controller->raiseLeges('dossiq', 'Zaak', 'zaak-7');

			self::assertSame(Http::STATUS_NOT_FOUND, $response->getStatus());
			self::assertSame(['error' => 'No such object.'], $response->getData());
		}

		self::assertSame([], $this->saved);
	}//end testRaisingLegesOnAMissingObjectIsNotFound()

	/**
	 * A published fee whose amount is zero is a 409, never a zero-amount
	 * request.
	 *
	 * @return void
	 */
	public function testAFeeWithoutAReadableAmountIsAConflict(): void {
		$controller = $this->makeController(
			[
				'Zaak' => [['id' => 'zaak-7', 'caseType' => 'bouwvergunning']],
				'FeeSchedule' => [
					$this->feeSchedule(['amounts' => [['intakeChannel' => '', 'amount' => 0, 'currency' => 'EUR']]]),
				],
			],
			mayAdminister: true,
		);

		$response = $controller->raiseLeges('dossiq', 'Zaak', 'zaak-7');

		self::assertSame(Http::STATUS_CONFLICT, $response->getStatus());
		self::assertSame(
			['error' => 'A fee is published for this type but no amount can be read for it.'],
			$response->getData()
		);
		self::assertSame([], $this->saved);
	}//end testAFeeWithoutAReadableAmountIsAConflict()

	/**
	 * A fee published without a legal basis is described by its type alone.
	 *
	 * @return void
	 */
	public function testAFeeWithoutALegalBasisIsDescribedByItsType(): void {
		$controller = $this->makeController(
			[
				'Zaak' => [['id' => 'zaak-7', 'caseType' => 'bouwvergunning']],
				'FeeSchedule' => [$this->feeSchedule(['legalBasis' => null])],
			],
			mayAdminister: true,
		);

		$response = $controller->raiseLeges('dossiq', 'Zaak', 'zaak-7');

		self::assertSame(Http::STATUS_OK, $response->getStatus());
		self::assertSame('Leges bouwvergunning', $response->getData()['request']['description']);
	}//end testAFeeWithoutALegalBasisIsDescribedByItsType()

	/**
	 * A case type keyed by its uuid is named on the checkout by the schedule's
	 * name, never by the uuid (dossiq keys case types by uuid).
	 *
	 * @return void
	 *
	 * @spec openspec/specs/object-payment-requests/spec.md (REQ-SOPR-008)
	 */
	public function testAUuidKeyedTypeIsDescribedByTheScheduleName(): void {
		$uuid       = '0c1fd066-de25-40af-ab8f-f375d76300ad';
		$controller = $this->makeController(
			stored: [
				'Zaak' => [['id' => 'zaak-7', 'caseType' => $uuid]],
				'FeeSchedule' => [$this->feeSchedule(overrides: ['typeValue' => $uuid, 'name' => 'Omgevingsvergunning', 'legalBasis' => null])],
			],
			mayAdminister: true,
		);

		$response = $controller->raiseLeges(register: 'dossiq', schema: 'Zaak', objectId: 'zaak-7');

		self::assertSame(expected: Http::STATUS_OK, actual: $response->getStatus());
		self::assertSame(expected: 'Leges Omgevingsvergunning', actual: $response->getData()['request']['description']);
	}//end testAUuidKeyedTypeIsDescribedByTheScheduleName()
}//end class
