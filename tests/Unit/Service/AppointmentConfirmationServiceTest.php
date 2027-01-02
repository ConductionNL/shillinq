<?php

/**
 * Unit tests for AppointmentConfirmationService.
 *
 * These tests use an in-memory fake of OpenRegister's ObjectService (a fluent
 * setRegister/setSchema/findAll/saveObject store) so they assert the service's
 * real state transitions — token records actually persist, statuses actually
 * flip — rather than rigging mock return values.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-06-14-bookings-confirm-flow/tasks.md#task-11
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Service;

use OCA\Shillinq\Service\AppointmentConfirmationService;
use OCA\Shillinq\Service\ConfirmationMailer;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\IAppConfig;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;

/**
 * Behavioural tests for the appointment confirmation workflow.
 */
final class AppointmentConfirmationServiceTest extends TestCase {
	/**
	 * In-memory fake ObjectService shared with the service under test.
	 *
	 * @var object
	 */
	private object $store;

	/**
	 * The service under test.
	 *
	 * @var AppointmentConfirmationService
	 */
	private AppointmentConfirmationService $service;

	/**
	 * Logger mock of the service under test.
	 *
	 * @var LoggerInterface&\PHPUnit\Framework\MockObject\MockObject
	 */
	private LoggerInterface $logger;

	/**
	 * Number of ObjectService resolutions before the container starts failing (-1 = never).
	 *
	 * @var int
	 */
	private int $resolvableTimes = -1;

	/**
	 * Build a fluent in-memory ObjectService fake.
	 *
	 * @return object
	 */
	private function makeStore(): object {
		return new class {
			/**
			 * Records keyed by schema then a synthetic id.
			 *
			 * @var array<string,array<int,array<string,mixed>>>
			 */
			public array $records = ['Appointment' => [], 'ConfirmationToken' => []];

			/**
			 * Operations that throw, as '<method>:<schema>' (e.g. 'saveObject:Appointment').
			 *
			 * @var array<int,string>
			 */
			public array $failOn = [];

			/**
			 * Currently selected schema.
			 *
			 * @var string
			 */
			private string $schema = '';

			/**
			 * Registers selected, in order.
			 *
			 * @var array<int,string>
			 */
			public array $registers = [];

			/**
			 * Select the register (recorded so a test can assert which one a read used).
			 *
			 * @param string $register Register slug.
			 *
			 * @return self
			 */
			public function setRegister(string $register): self {
				$this->registers[] = $register;
				return $this;
			}

			/**
			 * Select the schema.
			 *
			 * @param string $schema Schema name.
			 *
			 * @return self
			 */
			public function setSchema(string $schema): self {
				$this->maybeFail(operation: 'setSchema', schema: $schema);
				$this->schema = $schema;
				return $this;
			}

			/**
			 * Single-object lookup by uuid.
			 *
			 * ⚠️ THROWS on a miss — it does not return null. Real
			 * ObjectService raises DoesNotExistException for any identifier it
			 * cannot resolve, so a caller wanting a fallback must wrap this in
			 * its own try/catch. The double had no find() at all, which made it
			 * blind to the lookup path the service actually takes.
			 *
			 * @param string $id Object uuid.
			 *
			 * @return array<string,mixed>
			 *
			 * @throws DoesNotExistException When no object matches.
			 */
			public function find(string $id): array {
				$this->maybeFail(operation: 'find', schema: $this->schema);
				foreach (($this->records[$this->schema] ?? []) as $row) {
					if ((string)($row['id'] ?? '') === $id) {
						return $row;
					}
				}

				throw new DoesNotExistException(
					sprintf("Object with identifier '%s' not found in any magic table", $id)
				);
			}

			/**
			 * Filter the selected schema's records.
			 *
			 * ⚠️ `filters` addresses JSON PROPERTIES only — the ObjectEntity's
			 * `id` is its own column, so real OpenRegister matches ZERO rows
			 * for `['filters' => ['id' => …]]` at every value, silently.
			 * Mirrored here so this double cannot bless a lookup the engine
			 * would answer with nothing.
			 *
			 * @param array<string,mixed> $query Query with optional filters/limit.
			 *
			 * @return array<int,array<string,mixed>>
			 */
			public function findAll(array $query = []): array {
				$this->maybeFail(operation: 'findAll', schema: $this->schema);
				$filters = ($query['filters'] ?? []);
				if (array_key_exists('id', $filters) === true) {
					return [];
				}

				$rows = array_values($this->records[$this->schema] ?? []);
				$out = array_filter(
					$rows,
					static function ($row) use ($filters) {
						foreach ($filters as $k => $v) {
							if (($row[$k] ?? null) !== $v) {
								return false;
							}
						}
						return true;
					}
				);
				$out = array_values($out);
				if (isset($query['limit']) === true) {
					$out = array_slice($out, 0, (int)$query['limit']);
				}
				return $out;
			}

			/**
			 * Upsert a record by its id (or tokenId / appointmentNumber).
			 *
			 * @param array<string,mixed> $object The object to save.
			 * @param string $register Register slug.
			 * @param string $schema Schema name.
			 *
			 * @return array<string,mixed>
			 */
			public function saveObject(array $object, ObjectSaveOptions $options = new ObjectSaveOptions(), bool $_rbac = true, bool $_multitenancy = true): array {
				$register = $options->target->register ?? '';
				$schema = $options->target->schema ?? '';
				$schema = ($schema !== '' ? $schema : $this->schema);
				$this->maybeFail(operation: 'saveObject', schema: $schema);
				$key = (string)($object['id'] ?? ($object['tokenId'] ?? ($object['appointmentNumber'] ?? uniqid())));
				if (isset($object['id']) === false) {
					$object['id'] = $key;
				}
				$this->records[$schema][$key] = $object;
				return $object;
			}

			/**
			 * Throw when the operation on the schema is configured to fail.
			 *
			 * @param string $operation The store method.
			 * @param string $schema The schema it addresses.
			 *
			 * @return void
			 *
			 * @throws \RuntimeException When configured to fail.
			 */
			private function maybeFail(string $operation, string $schema): void {
				if (in_array($operation . ':' . $schema, $this->failOn, true) === true) {
					throw new \RuntimeException($operation . ' failed on ' . $schema);
				}
			}
		};
	}//end makeStore()

	/**
	 * Set up the service with the fake store wired through the container.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->store = $this->makeStore();

		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			function (string $id) {
				if ($id === 'OCA\OpenRegister\Service\ObjectService' && $this->resolvableTimes !== 0) {
					$this->resolvableTimes--;
					return $this->store;
				}
				throw new \RuntimeException('not found: ' . $id);
			}
		);

		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturn('shillinq');

		// Mailer is stubbed — email delivery has its own ConfirmationMailerTest.
		$mailer = $this->createMock(ConfirmationMailer::class);
		$mailer->method('send')->willReturn(true);

		$this->logger = $this->createMock(LoggerInterface::class);
		$this->service = new AppointmentConfirmationService(
			container: $container,
			appConfig: $appConfig,
			mailer: $mailer,
			logger: $this->logger,
		);
	}//end setUp()

	/**
	 * Seed an appointment into the fake store.
	 *
	 * @param array<string,mixed> $overrides Field overrides.
	 *
	 * @return array<string,mixed> The stored appointment.
	 */
	private function seedAppointment(array $overrides = []): array {
		$appt = array_merge(
			[
				'id' => 'apt-1',
				'appointmentNumber' => 'APT-2026-0001',
				'serviceName' => 'Consult',
				'customerEmail' => 'jan@example.nl',
				'customerTimezone' => 'Europe/Amsterdam',
				'startTime' => '2026-05-22T12:30:00Z',
				'endTime' => '2026-05-22T13:00:00Z',
				'status' => AppointmentConfirmationService::STATUS_PENDING,
				'administrationId' => 'adm-1',
			],
			$overrides
		);
		$this->store->saveObject($appt, new ObjectSaveOptions(target: new ObjectFindTarget(register: 'shillinq', schema: 'Appointment')));
		return $appt;
	}//end seedAppointment()

	/**
	 * issueConfirmation generates an active token for a pending appointment.
	 *
	 * @return void
	 */
	public function testIssueConfirmationGeneratesActiveToken(): void {
		$appt = $this->seedAppointment();
		$raw = $this->service->issueConfirmation($appt);

		self::assertIsString($raw);
		self::assertSame(32, strlen($raw));
		$tokens = $this->store->records['ConfirmationToken'];
		self::assertCount(1, $tokens);
		$token = array_values($tokens)[0];
		self::assertSame('active', $token['status']);
		self::assertSame('apt-1', $token['appointmentId']);
		// The raw token must never be persisted in clear text.
		self::assertNotSame($raw, $token['tokenString']);
	}//end testIssueConfirmationGeneratesActiveToken()

	/**
	 * A new confirmation token lasts seven days from the moment it is created.
	 *
	 * @spec openspec/specs/bookings-confirm-flow/spec.md#scenario-confirmation-token-is-created-when-appointment-is-made
	 *
	 * @return void
	 */
	public function testAConfirmationTokenExpiresSevenDaysAfterItIsCreated(): void {
		$this->service->issueConfirmation($this->seedAppointment());

		$token   = array_values($this->store->records['ConfirmationToken'])[0];
		$created = new \DateTimeImmutable($token['createdAt']);
		$expires = new \DateTimeImmutable($token['expiresAt']);

		self::assertSame('active', $token['status']);
		self::assertLessThan(5, abs(time() - $created->getTimestamp()), 'createdAt is the current time');
		self::assertSame(7 * 24 * 60 * 60, $expires->getTimestamp() - $created->getTimestamp());
	}//end testAConfirmationTokenExpiresSevenDaysAfterItIsCreated()

	/**
	 * Admin-created (confirmed) appointments skip the confirmation flow (REQ-BCF-010).
	 *
	 * @return void
	 */
	public function testConfirmedAppointmentSkipsTokenGeneration(): void {
		$appt = $this->seedAppointment(['status' => AppointmentConfirmationService::STATUS_CONFIRMED]);
		$raw = $this->service->issueConfirmation($appt);

		self::assertNull($raw);
		self::assertCount(0, $this->store->records['ConfirmationToken']);
	}//end testConfirmedAppointmentSkipsTokenGeneration()

	/**
	 * A valid token confirms the appointment and redeems the token (REQ-BCF-004).
	 *
	 * @return void
	 */
	public function testConfirmTransitionsAppointmentAndRedeemsToken(): void {
		$appt = $this->seedAppointment();
		$raw = $this->service->issueConfirmation($appt);

		$result = $this->service->confirm('apt-1', $raw);

		self::assertTrue($result['success']);
		self::assertSame(AppointmentConfirmationService::STATUS_CONFIRMED, $result['appointment']['status']);
		self::assertArrayHasKey('confirmedAt', $result['appointment']);

		$token = array_values($this->store->records['ConfirmationToken'])[0];
		self::assertSame('redeemed', $token['status']);
		self::assertArrayHasKey('redeemedAt', $token);
	}//end testConfirmTransitionsAppointmentAndRedeemsToken()

	/**
	 * A wrong token is rejected as invalid (REQ-BCF-004).
	 *
	 * @return void
	 */
	public function testConfirmRejectsWrongToken(): void {
		$this->seedAppointment();
		$this->service->issueConfirmation($this->store->records['Appointment']['apt-1']);

		$result = $this->service->confirm('apt-1', 'totally-wrong-token');

		self::assertFalse($result['success']);
		self::assertSame('invalid', $result['reason']);
		self::assertSame(
			AppointmentConfirmationService::STATUS_PENDING,
			$this->store->records['Appointment']['apt-1']['status']
		);
	}//end testConfirmRejectsWrongToken()

	/**
	 * An expired token is rejected and the appointment stays pending (REQ-BCF-004).
	 *
	 * @return void
	 */
	public function testConfirmRejectsExpiredToken(): void {
		$appt = $this->seedAppointment();
		$raw = $this->service->issueConfirmation($appt);

		// Force the token to be expired.
		foreach ($this->store->records['ConfirmationToken'] as $k => $tok) {
			$tok['expiresAt'] = '2000-01-01T00:00:00Z';
			$this->store->records['ConfirmationToken'][$k] = $tok;
		}

		$result = $this->service->confirm('apt-1', $raw);

		self::assertFalse($result['success']);
		self::assertSame('expired', $result['reason']);
	}//end testConfirmRejectsExpiredToken()

	/**
	 * A rejected confirmation attempt is logged as confirmation_failed with the reason and appointment.
	 *
	 * @spec openspec/specs/bookings-confirm-flow/spec.md
	 *
	 * @return void
	 */
	public function testAnExpiredTokenAttemptIsLoggedAsAFailedConfirmation(): void {
		$appt = $this->seedAppointment();
		$raw = $this->service->issueConfirmation($appt);

		foreach ($this->store->records['ConfirmationToken'] as $k => $tok) {
			$tok['expiresAt'] = '2000-01-01T00:00:00Z';
			$this->store->records['ConfirmationToken'][$k] = $tok;
		}

		$failures = [];
		$this->logger->method('info')->willReturnCallback(
			static function (string $message, array $context = []) use (&$failures): void {
				if (($context['action'] ?? '') === 'confirmation_failed') {
					$failures[] = $context;
				}
			}
		);

		$this->service->confirm('apt-1', $raw);

		self::assertCount(1, $failures);
		self::assertSame('expired', $failures[0]['reason']);
		self::assertSame('apt-1', $failures[0]['appointmentId']);
	}//end testAnExpiredTokenAttemptIsLoggedAsAFailedConfirmation()

	/**
	 * A redeemed token cannot be reused (REQ-BCF-004).
	 *
	 * @return void
	 */
	public function testConfirmRejectsAlreadyRedeemedToken(): void {
		$appt = $this->seedAppointment();
		$raw = $this->service->issueConfirmation($appt);
		$this->service->confirm('apt-1', $raw);

		// Second attempt with the same token.
		$result = $this->service->confirm('apt-1', $raw);

		self::assertFalse($result['success']);
		self::assertSame('redeemed', $result['reason']);
	}//end testConfirmRejectsAlreadyRedeemedToken()

	/**
	 * Resend revokes the old token and issues a fresh active one (REQ-BCF-006).
	 *
	 * @return void
	 */
	public function testResendRevokesOldTokenAndIssuesNew(): void {
		$appt = $this->seedAppointment();
		$this->service->issueConfirmation($appt);

		$result = $this->service->resend('apt-1');

		self::assertTrue($result['success']);
		$statuses = array_column(array_values($this->store->records['ConfirmationToken']), 'status');
		sort($statuses);
		self::assertSame(['active', 'revoked'], $statuses);
	}//end testResendRevokesOldTokenAndIssuesNew()

	/**
	 * The token a resend issues is a fresh one: new id, new hash, seven days from now.
	 *
	 * @spec openspec/specs/bookings-confirm-flow/spec.md#scenario-customer-requests-confirmation-email-resend
	 *
	 * @return void
	 */
	public function testResendIssuesATokenWithAFreshSevenDayExpiry(): void {
		$appt = $this->seedAppointment();
		$this->service->issueConfirmation($appt);
		$before = array_values($this->store->records['ConfirmationToken'])[0];

		$this->service->resend('apt-1');

		$tokens = array_values($this->store->records['ConfirmationToken']);
		$fresh  = array_values(array_filter($tokens, static fn (array $t): bool => $t['status'] === 'active'));
		self::assertCount(1, $fresh);
		self::assertNotSame($before['tokenString'], $fresh[0]['tokenString']);
		$span = (new \DateTimeImmutable($fresh[0]['expiresAt']))->getTimestamp() - time();
		self::assertEqualsWithDelta(7 * 24 * 60 * 60, $span, 5);
	}//end testResendIssuesATokenWithAFreshSevenDayExpiry()

	/**
	 * cancelExpired cancels pending appointments past their deadline (REQ-BCF-005).
	 *
	 * @return void
	 */
	public function testCancelExpiredCancelsPastDeadlinePending(): void {
		$this->seedAppointment(['id' => 'apt-1', 'confirmationDeadline' => '2000-01-01T00:00:00Z']);

		$count = $this->service->cancelExpired();

		self::assertSame(1, $count);
		self::assertSame(
			AppointmentConfirmationService::STATUS_CANCELLED,
			$this->store->records['Appointment']['apt-1']['status']
		);
		self::assertSame(
			'Confirmation deadline passed',
			$this->store->records['Appointment']['apt-1']['cancelledReason']
		);
	}//end testCancelExpiredCancelsPastDeadlinePending()

	/**
	 * cancelExpired leaves confirmed appointments untouched even past deadline (REQ-BCF-005).
	 *
	 * @return void
	 */
	public function testCancelExpiredLeavesConfirmedAppointments(): void {
		$this->seedAppointment(
			[
				'id' => 'apt-1',
				'status' => AppointmentConfirmationService::STATUS_CONFIRMED,
				'confirmationDeadline' => '2000-01-01T00:00:00Z',
			]
		);

		$count = $this->service->cancelExpired();

		self::assertSame(0, $count);
		self::assertSame(
			AppointmentConfirmationService::STATUS_CONFIRMED,
			$this->store->records['Appointment']['apt-1']['status']
		);
	}//end testCancelExpiredLeavesConfirmedAppointments()

	/**
	 * cancelExpired does not cancel pending appointments before their deadline.
	 *
	 * @return void
	 */
	public function testCancelExpiredKeepsFutureDeadlinePending(): void {
		$this->seedAppointment(['id' => 'apt-1', 'confirmationDeadline' => '2999-01-01T00:00:00Z']);

		$count = $this->service->cancelExpired();

		self::assertSame(0, $count);
		self::assertSame(
			AppointmentConfirmationService::STATUS_PENDING,
			$this->store->records['Appointment']['apt-1']['status']
		);
	}//end testCancelExpiredKeepsFutureDeadlinePending()

	/**
	 * validateToken is a dry-run: a valid token does not change any state.
	 *
	 * @return void
	 */
	public function testValidateTokenHasNoSideEffects(): void {
		$appt = $this->seedAppointment();
		$raw = $this->service->issueConfirmation($appt);

		$result = $this->service->validateToken('apt-1', $raw);

		self::assertTrue($result['valid']);
		self::assertSame(
			AppointmentConfirmationService::STATUS_PENDING,
			$this->store->records['Appointment']['apt-1']['status']
		);
		$token = array_values($this->store->records['ConfirmationToken'])[0];
		self::assertSame('active', $token['status']);
	}//end testValidateTokenHasNoSideEffects()

	/**
	 * validateToken reads the appointment and its tokens from the configured register.
	 *
	 * @return void
	 */
	public function testValidateTokenReadsFromTheConfiguredRegister(): void {
		$appt = $this->seedAppointment();
		$raw = $this->service->issueConfirmation($appt);
		$this->store->registers = [];

		self::assertTrue($this->service->validateToken('apt-1', $raw)['valid']);
		self::assertNotEmpty($this->store->registers);
		self::assertSame(['shillinq'], array_values(array_unique($this->store->registers)));
	}//end testValidateTokenReadsFromTheConfiguredRegister()

	/**
	 * Without an ObjectService every entry point degrades to its
	 * "unavailable" answer and logs the T1 state.
	 *
	 * @return void
	 */
	public function testNoObjectServiceDegradesEveryEntryPoint(): void {
		$this->resolvableTimes = 0;
		$this->logger->expects(self::exactly(4))->method('debug')->with('AppointmentConfirmationService: ObjectService unavailable (T1 state)');

		self::assertNull($this->service->issueConfirmation(['status' => AppointmentConfirmationService::STATUS_PENDING]));
		self::assertSame(
			['valid' => false, 'reason' => 'unavailable', 'appointment' => null, 'token' => null],
			$this->service->validateToken('apt-1', 'raw')
		);
		self::assertSame(['success' => false, 'reason' => 'unavailable'], $this->service->resend('apt-1'));
		self::assertSame(0, $this->service->cancelExpired());
	}//end testNoObjectServiceDegradesEveryEntryPoint()

	/**
	 * An ObjectService lost between validation and confirmation answers
	 * "unavailable" without touching the token.
	 *
	 * @return void
	 */
	public function testConfirmReportsObjectServiceLostAfterValidation(): void {
		$raw = $this->service->issueConfirmation($this->seedAppointment());
		$this->resolvableTimes = 1;

		self::assertSame(
			['success' => false, 'reason' => 'unavailable', 'appointment' => null],
			$this->service->confirm('apt-1', $raw)
		);
		self::assertSame('active', array_values($this->store->records['ConfirmationToken'])[0]['status']);
	}//end testConfirmReportsObjectServiceLostAfterValidation()

	/**
	 * A token that cannot be persisted aborts issuance: no raw token, no mail.
	 *
	 * @return void
	 */
	public function testIssueConfirmationFailsWhenTokenCannotBePersisted(): void {
		$this->store->failOn = ['saveObject:ConfirmationToken'];
		$this->logger->expects(self::once())->method('error')
			->with('Shillinq: failed to persist confirmation token: saveObject failed on ConfirmationToken');

		self::assertNull($this->service->issueConfirmation($this->seedAppointment()));
		self::assertSame([], $this->store->records['ConfirmationToken']);
	}//end testIssueConfirmationFailsWhenTokenCannotBePersisted()

	/**
	 * Validation of an unknown appointment answers not_found, and a failing
	 * lookup is logged and treated the same.
	 *
	 * @return void
	 */
	public function testValidateTokenReportsMissingAppointment(): void {
		self::assertSame(
			['valid' => false, 'reason' => 'not_found', 'appointment' => null, 'token' => null],
			$this->service->validateToken('apt-404', 'raw')
		);

		$this->seedAppointment();
		$this->store->failOn = ['setSchema:Appointment'];
		$this->logger->expects(self::once())->method('error')
			->with('Shillinq: failed to load appointment: setSchema failed on Appointment');

		self::assertSame('not_found', $this->service->validateToken('apt-1', 'raw')['reason']);
	}//end testValidateTokenReportsMissingAppointment()

	/**
	 * A failing token lookup is logged and the token reported invalid.
	 *
	 * @return void
	 */
	public function testValidateTokenReportsTokenLookupFailureAsInvalid(): void {
		$appt = $this->seedAppointment();
		$this->store->failOn = ['findAll:ConfirmationToken'];
		$this->logger->expects(self::once())->method('error')
			->with('Shillinq: failed to load tokens: findAll failed on ConfirmationToken');

		$result = $this->service->validateToken('apt-1', 'raw');

		self::assertFalse($result['valid']);
		self::assertSame('invalid', $result['reason']);
		self::assertSame($appt['id'], $result['appointment']['id']);
	}//end testValidateTokenReportsTokenLookupFailureAsInvalid()

	/**
	 * A valid token for an appointment that is no longer pending is
	 * reported as redeemed and changes nothing.
	 *
	 * @return void
	 */
	public function testConfirmRefusesAppointmentNoLongerPending(): void {
		$raw = $this->service->issueConfirmation($this->seedAppointment());
		$this->seedAppointment(['status' => AppointmentConfirmationService::STATUS_CANCELLED]);

		$result = $this->service->confirm('apt-1', $raw);

		self::assertFalse($result['success']);
		self::assertSame('redeemed', $result['reason']);
		self::assertSame(AppointmentConfirmationService::STATUS_CANCELLED, $result['appointment']['status']);
		self::assertSame('active', array_values($this->store->records['ConfirmationToken'])[0]['status']);
	}//end testConfirmRefusesAppointmentNoLongerPending()

	/**
	 * A failing write during confirmation answers persist_error.
	 *
	 * @return void
	 */
	public function testConfirmReportsPersistError(): void {
		$raw = $this->service->issueConfirmation($this->seedAppointment());
		$this->store->failOn = ['saveObject:Appointment'];
		$this->logger->expects(self::once())->method('error')
			->with('Shillinq: failed to confirm appointment: saveObject failed on Appointment');

		$result = $this->service->confirm('apt-1', $raw);

		self::assertFalse($result['success']);
		self::assertSame('persist_error', $result['reason']);
		self::assertSame(AppointmentConfirmationService::STATUS_PENDING, $this->store->records['Appointment']['apt-1']['status']);
	}//end testConfirmReportsPersistError()

	/**
	 * Resend refuses unknown and non-pending appointments, and stops when the
	 * prior tokens cannot be revoked.
	 *
	 * @return void
	 */
	public function testResendRefusals(): void {
		self::assertSame(['success' => false, 'reason' => 'not_found'], $this->service->resend('apt-404'));

		$this->seedAppointment(['status' => AppointmentConfirmationService::STATUS_CONFIRMED]);
		self::assertSame(['success' => false, 'reason' => 'not_pending'], $this->service->resend('apt-1'));

		$this->seedAppointment();
		$this->store->failOn = ['findAll:ConfirmationToken'];
		$this->logger->expects(self::once())->method('error')
			->with('Shillinq: failed to revoke prior tokens: findAll failed on ConfirmationToken');
		self::assertSame(['success' => false, 'reason' => 'persist_error'], $this->service->resend('apt-1'));
	}//end testResendRefusals()

	/**
	 * Resend reports issue_failed when the new token cannot be persisted.
	 *
	 * @return void
	 */
	public function testResendReportsIssueFailure(): void {
		$this->seedAppointment();
		$this->store->failOn = ['saveObject:ConfirmationToken'];

		self::assertSame(['success' => false, 'reason' => 'issue_failed'], $this->service->resend('apt-1'));
	}//end testResendReportsIssueFailure()

	/**
	 * cancelExpired() skips appointments without a deadline, logs and counts
	 * nothing for a failing write, and returns 0 when the query fails.
	 *
	 * @return void
	 */
	public function testCancelExpiredFailureBranches(): void {
		$this->seedAppointment(['id' => 'apt-no-deadline']);
		$this->seedAppointment(['id' => 'apt-past', 'appointmentNumber' => 'APT-2', 'confirmationDeadline' => '2000-01-01T00:00:00Z']);
		$errors = [];
		$this->logger->method('error')->willReturnCallback(
			static function (string $message) use (&$errors): void {
				$errors[] = $message;
			}
		);

		$this->store->failOn = ['saveObject:Appointment'];
		self::assertSame(0, $this->service->cancelExpired());
		self::assertSame(AppointmentConfirmationService::STATUS_PENDING, $this->store->records['Appointment']['apt-past']['status']);

		$this->store->failOn = ['findAll:Appointment'];
		self::assertSame(0, $this->service->cancelExpired());

		self::assertSame(
			[
				'Shillinq: failed to auto-cancel appointment: saveObject failed on Appointment',
				'Shillinq: failed to query pending appointments: findAll failed on Appointment',
			],
			$errors
		);
	}//end testCancelExpiredFailureBranches()
}//end class
