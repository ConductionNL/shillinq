<?php

/**
 * Unit tests for SmsReminderRunner.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Service\Sms
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-11-24-bookings-messages-and-embedding/tasks.md#task-1.3
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Service\Sms;

use DateTimeImmutable;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\Shillinq\Service\Sms\LogSmsProviderAdapter;
use OCA\Shillinq\Service\Sms\SmsOptOutPolicy;
use OCA\Shillinq\Service\Sms\SmsPhoneNumberNormalizer;
use OCA\Shillinq\Service\Sms\SmsProviderAdapterInterface;
use OCA\Shillinq\Service\Sms\SmsReminder;
use OCA\Shillinq\Service\Sms\SmsReminderDispatcher;
use OCA\Shillinq\Service\Sms\SmsReminderRunner;
use OCA\Shillinq\Service\Sms\SmsSendResult;
use OCA\Shillinq\Service\Sms\SmsTemplateRenderer;
use OCA\Shillinq\Tests\Unit\Service\Support\ObjectEntityStub;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Due reminders reach the provider; without one the channel shows not connected.
 *
 * @spec openspec/changes/archive/2026-11-24-bookings-messages-and-embedding/tasks.md#task-1.3
 */
#[CoversClass(SmsReminderRunner::class)]
#[UsesClass(SmsReminderDispatcher::class)]
#[UsesClass(SmsOptOutPolicy::class)]
#[UsesClass(SmsPhoneNumberNormalizer::class)]
#[UsesClass(SmsTemplateRenderer::class)]
#[UsesClass(SmsReminder::class)]
#[UsesClass(SmsSendResult::class)]
#[UsesClass(LogSmsProviderAdapter::class)]
final class SmsReminderRunnerTest extends TestCase {

	/**
	 * Rows answered per schema; a Throwable is thrown instead.
	 *
	 * @var array<string, mixed>
	 */
	private array $rows = [];

	/**
	 * Every findAll: [register, schema, config].
	 *
	 * @var array<int, array<int, mixed>>
	 */
	private array $queries = [];

	/**
	 * Every saveObject: [register, schema, object, uuid, rbac].
	 *
	 * @var array<int, array<int, mixed>>
	 */
	private array $saves = [];

	/**
	 * Every provider send: [connectorId, number, body, senderId].
	 *
	 * @var array<int, array<int, mixed>>
	 */
	private array $sends = [];

	/**
	 * The runner over a recording store and the given adapter.
	 *
	 * @param SmsProviderAdapterInterface|null $adapter     The bound provider; null for a recording one.
	 * @param string                           $register    The configured register slug.
	 * @param \Throwable|null                  $saveFailure Thrown by every save when set (after recording it).
	 * @param LoggerInterface|null             $logger      The logger; a mock when null.
	 *
	 * @return SmsReminderRunner
	 */
	private function runner(
		?SmsProviderAdapterInterface $adapter = null,
		string $register = 'bookings',
		?\Throwable $saveFailure = null,
		?LoggerInterface $logger = null,
	): SmsReminderRunner {
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturn($register);

		$scope = ['register' => '', 'schema' => ''];
		$store = $this->createMock(ObjectServiceInterface::class);
		$store->method('setRegister')->willReturnCallback(
			function (string|int $register) use (&$scope, $store): ObjectServiceInterface {
				$scope['register'] = (string)$register;
				return $store;
			}
		);
		$store->method('setSchema')->willReturnCallback(
			function (string|int $schema) use (&$scope, $store): ObjectServiceInterface {
				$scope['schema'] = (string)$schema;
				return $store;
			}
		);
		$store->method('findAll')->willReturnCallback(
			function (array $config = []) use (&$scope): array {
				$this->queries[] = [$scope['register'], $scope['schema'], $config];
				$answer = ($this->rows[$scope['schema']] ?? []);
				if ($answer instanceof \Throwable) {
					throw $answer;
				}

				return $answer;
			}
		);
		$store->method('saveObject')->willReturnCallback(
			function (array $object, ObjectSaveOptions $options = new ObjectSaveOptions(), bool $_rbac = true) use ($saveFailure): ObjectEntityStub {
				$this->saves[] = [(string)$options->target->register, (string)$options->target->schema, $object, $options->uuid, $_rbac];
				if ($saveFailure !== null) {
					throw $saveFailure;
				}

				return new ObjectEntityStub(payload: $object);
			}
		);

		if ($adapter === null) {
			$adapter = new class($this) implements SmsProviderAdapterInterface {
				/**
				 * Hold the test that records sends.
				 *
				 * @param object $owner The test.
				 */
				public function __construct(private object $owner) {
				}//end __construct()

				/**
				 * Record the send and answer sent.
				 *
				 * @param string      $connectorId   The connector.
				 * @param string      $e164Recipient The number.
				 * @param string      $body          The body.
				 * @param string|null $senderId      The sender.
				 *
				 * @return SmsSendResult
				 */
				public function send(string $connectorId, string $e164Recipient, string $body, ?string $senderId = null): SmsSendResult {
					$this->owner->recordSend(send: [$connectorId, $e164Recipient, $body, $senderId]);
					return new SmsSendResult(SmsSendResult::STATUS_SENT, 'mb-1', null, 1);
				}//end send()
			};
		}

		$renderer = new SmsTemplateRenderer();
		$normalizer = new SmsPhoneNumberNormalizer();

		return new SmsReminderRunner(
			objectService: $store,
			appConfig: $appConfig,
			dispatcher: new SmsReminderDispatcher(new SmsOptOutPolicy(), $normalizer, $renderer, $adapter),
			adapter: $adapter,
			logger: ($logger ?? $this->createMock(LoggerInterface::class)),
		);
	}//end runner()

	/**
	 * Record one provider send (called by the recording adapter).
	 *
	 * @param array<int, mixed> $send The send.
	 *
	 * @return void
	 */
	public function recordSend(array $send): void {
		$this->sends[] = $send;
	}//end recordSend()

	/**
	 * An active channel with a provider connector.
	 *
	 * @param array<string, mixed> $overrides Overrides.
	 *
	 * @return array<string, mixed>
	 */
	private function channel(array $overrides = []): array {
		return array_replace(
			[
				'id' => 'ch-1',
				'status' => 'active',
				'connectionState' => 'connected',
				'providerConfig' => ['connectorId' => 'conn-mb'],
				'messageTemplate' => 'Hi {{customerName}}, see you {{bookingDate}} at {{bookingTime}} ({{bookingRef}})',
				'sendMinutesBefore' => 60,
				'senderId' => 'Kapsalon',
			],
			$overrides
		);
	}//end channel()

	/**
	 * A confirmed appointment in 45 minutes.
	 *
	 * @param array<string, mixed> $overrides Overrides.
	 *
	 * @return array<string, mixed>
	 */
	private function appointment(array $overrides = []): array {
		return array_replace(
			[
				'id' => 'ap-1',
				'appointmentId' => 'A-0412',
				'status' => 'confirmed',
				'customerName' => 'Ann',
				'customerPhone' => '0612345678',
				'startTime' => '2026-12-03T09:45:00+00:00',
			],
			$overrides
		);
	}//end appointment()

	/**
	 * The saves made on one schema.
	 *
	 * @param string $schema The schema.
	 *
	 * @return array<int, array<int, mixed>>
	 */
	private function savesOn(string $schema): array {
		return array_values(array_filter($this->saves, static fn (array $save): bool => $save[1] === $schema));
	}//end savesOn()

	/**
	 * A due reminder is handed to the provider and the appointment records the send.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/notification-booking-sms-reminders/spec.md#scenario-a-reminder-sms-is-handed-to-the-provider
	 */
	public function testADueReminderIsHandedToTheProviderAndRecorded(): void {
		$runner = $this->runner();
		$this->rows['BookingSmsReminderChannel'] = [$this->channel()];
		$this->rows['Appointment'] = [$this->appointment()];

		$report = $runner->run(now: new DateTimeImmutable('2026-12-03T09:00:00+00:00'));

		self::assertSame(['channels' => 1, 'notConnected' => 0, 'sent' => 1, 'pending' => 0, 'failed' => 0, 'skipped' => 0], $report);
		self::assertSame([['conn-mb', '+31612345678', 'Hi Ann, see you 03-12-2026 at 10:45 (A-0412)', 'Kapsalon']], $this->sends);
		self::assertSame(
			[
				['bookings', 'BookingSmsReminderChannel', ['filters' => ['status' => 'active'], 'limit' => 200]],
				[
					'bookings',
					'Appointment',
					[
						'filters' => ['status' => 'confirmed', 'startTime[gt]' => '2026-12-03T09:00:00+00:00', 'startTime[lte]' => '2026-12-03T10:00:00+00:00'],
						'limit' => 200,
					],
				],
			],
			$this->queries
		);

		$saves = $this->savesOn(schema: 'Appointment');
		self::assertCount(1, $saves);
		self::assertSame('ap-1', $saves[0][3]);
		self::assertFalse($saves[0][4]);
		self::assertSame('sent', $saves[0][2]['smsReminderStatus']);
		self::assertSame('2026-12-03T09:00:00+00:00', $saves[0][2]['smsReminderAt']);
		self::assertSame('mb-1', $saves[0][2]['smsReminderReference']);
		self::assertSame([], $this->savesOn(schema: 'BookingSmsReminderChannel'), 'a channel already showing connected is not rewritten');
	}//end testADueReminderIsHandedToTheProviderAndRecorded()

	/**
	 * A channel that sends 24 hours ahead reminds a booking at 14:30 when the
	 * run lands on 14:30 the day before: the run looks exactly 1440 minutes
	 * ahead, so the booking falls in its window and is sent once.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/notification-booking-sms-reminders/spec.md#scenario-configure-reminder-send-time
	 */
	public function testADayAheadChannelRemindsTheBookingTheDayBefore(): void {
		$runner = $this->runner();
		$this->rows['BookingSmsReminderChannel'] = [$this->channel(overrides: ['sendMinutesBefore' => 1440])];
		$this->rows['Appointment'] = [$this->appointment(overrides: ['startTime' => '2026-05-22T14:30:00+00:00'])];

		$report = $runner->run(now: new DateTimeImmutable('2026-05-21T14:30:00+00:00'));

		self::assertSame(expected: 1, actual: $report['sent']);
		self::assertCount(expectedCount: 1, haystack: $this->sends);
		$appointmentQuery = array_values(array_filter(array: $this->queries, callback: static fn (array $q): bool => $q[1] === 'Appointment'))[0][2];
		self::assertSame(expected: '2026-05-21T14:30:00+00:00', actual: $appointmentQuery['filters']['startTime[gt]']);
		self::assertSame(expected: '2026-05-22T14:30:00+00:00', actual: $appointmentQuery['filters']['startTime[lte]']);
		self::assertSame(expected: 'sent', actual: $this->savesOn(schema: 'Appointment')[0][2]['smsReminderStatus']);
	}//end testADayAheadChannelRemindsTheBookingTheDayBefore()

	/**
	 * A provider whose send throws on its first calls and then answers sent.
	 *
	 * @param int $failures How many sends throw before one succeeds.
	 *
	 * @return SmsProviderAdapterInterface
	 */
	private function flakyProvider(int $failures): SmsProviderAdapterInterface {
		return new class($failures) implements SmsProviderAdapterInterface {
			/**
			 * Hold how many sends still throw.
			 *
			 * @param int $failures Sends left that throw.
			 */
			public function __construct(private int $failures) {
			}//end __construct()

			/**
			 * Throw while failures are left, then answer sent.
			 *
			 * @param string      $connectorId   The connector.
			 * @param string      $e164Recipient The number.
			 * @param string      $body          The body.
			 * @param string|null $senderId      The sender.
			 *
			 * @return SmsSendResult
			 */
			public function send(string $connectorId, string $e164Recipient, string $body, ?string $senderId = null): SmsSendResult {
				if ($this->failures > 0) {
					$this->failures--;
					throw new RuntimeException('provider down');
				}

				return new SmsSendResult(SmsSendResult::STATUS_SENT, 'mb-2', null, 1);
			}//end send()
		};
	}//end flakyProvider()

	/**
	 * A provider that throws marks both due appointments failed with the reason, and the channel stays active.
	 *
	 * @return void
	 */
	public function testAProviderThatThrowsFailsEachReminderAndTheRunGoesOn(): void {
		$runner = $this->runner(adapter: $this->flakyProvider(failures: 2));
		$this->rows['BookingSmsReminderChannel'] = [$this->channel()];
		$this->rows['Appointment'] = [$this->appointment(), $this->appointment(['id' => 'ap-2', 'appointmentId' => 'A-0413'])];

		$report = $runner->run(now: new DateTimeImmutable('2026-12-03T09:00:00+00:00'));

		self::assertSame(2, $report['failed']);
		$saves = $this->savesOn(schema: 'Appointment');
		self::assertCount(2, $saves);
		foreach ($saves as $save) {
			self::assertSame('failed', $save[2]['smsReminderStatus']);
			self::assertSame('the SMS provider could not take the reminder', $save[2]['smsReminderReason']);
			self::assertSame(1, $save[2]['smsReminderAttempts']);
		}

		self::assertSame([], $this->savesOn(schema: 'BookingSmsReminderChannel'), 'the channel is left active and unchanged');
	}//end testAProviderThatThrowsFailsEachReminderAndTheRunGoesOn()

	/**
	 * A failed reminder inside its window is tried again and recorded sent when the provider answers.
	 *
	 * @return void
	 */
	public function testAFailedReminderIsTriedAgainAndRecordedSent(): void {
		$runner = $this->runner(adapter: $this->flakyProvider(failures: 0));
		$this->rows['BookingSmsReminderChannel'] = [$this->channel(['retryCount' => 3])];
		$this->rows['Appointment'] = [
			$this->appointment(['smsReminderStatus' => 'failed', 'smsReminderAttempts' => 1, 'smsReminderReason' => 'the SMS provider could not take the reminder']),
		];

		$report = $runner->run(now: new DateTimeImmutable('2026-12-03T09:00:00+00:00'));

		self::assertSame(1, $report['sent']);
		$saves = $this->savesOn(schema: 'Appointment');
		self::assertSame('sent', $saves[0][2]['smsReminderStatus']);
		self::assertSame(2, $saves[0][2]['smsReminderAttempts']);
		self::assertNull($saves[0][2]['smsReminderReason']);
	}//end testAFailedReminderIsTriedAgainAndRecordedSent()

	/**
	 * A failed reminder whose retries are used up is left alone.
	 *
	 * @return void
	 */
	public function testAFailedReminderWithNoRetriesLeftIsNotTriedAgain(): void {
		$runner = $this->runner(adapter: $this->flakyProvider(failures: 0));
		$this->rows['BookingSmsReminderChannel'] = [$this->channel(['retryCount' => 2])];
		$this->rows['Appointment'] = [$this->appointment(['smsReminderStatus' => 'failed', 'smsReminderAttempts' => 3])];

		$report = $runner->run(now: new DateTimeImmutable('2026-12-03T09:00:00+00:00'));

		self::assertSame(0, $report['sent'] + $report['failed']);
		self::assertSame([], $this->savesOn(schema: 'Appointment'));
	}//end testAFailedReminderWithNoRetriesLeftIsNotTriedAgain()

	/**
	 * With the log adapter bound nothing is sent and every active channel shows not connected.
	 *
	 * @return void
	 */
	public function testTheLogAdapterMarksTheChannelNotConnectedAndSendsNothing(): void {
		$renderer = new SmsTemplateRenderer();
		$log = new LogSmsProviderAdapter($this->createMock(LoggerInterface::class), new SmsPhoneNumberNormalizer(), $renderer);
		$runner = $this->runner(adapter: $log);
		$this->rows['BookingSmsReminderChannel'] = [$this->channel(), $this->channel(overrides: ['id' => 'ch-2', 'connectionState' => 'not-connected'])];
		$this->rows['Appointment'] = [$this->appointment()];

		self::assertFalse($runner->isConnected());
		$report = $runner->run(now: new DateTimeImmutable('2026-12-03T09:00:00+00:00'));

		self::assertSame(['channels' => 2, 'notConnected' => 2, 'sent' => 0, 'pending' => 0, 'failed' => 0, 'skipped' => 0], $report);
		self::assertSame([], $this->savesOn(schema: 'Appointment'));
		self::assertCount(0, array_filter($this->queries, static fn (array $q): bool => $q[1] === 'Appointment'), 'no appointment is read');
		$channelSaves = $this->savesOn(schema: 'BookingSmsReminderChannel');
		self::assertCount(1, $channelSaves, 'only the channel that still showed connected is rewritten');
		self::assertSame('ch-1', $channelSaves[0][3]);
		self::assertSame('not-connected', $channelSaves[0][2]['connectionState']);
	}//end testTheLogAdapterMarksTheChannelNotConnectedAndSendsNothing()

	/**
	 * A real provider marks a channel connected again.
	 *
	 * @return void
	 */
	public function testARealProviderMarksTheChannelConnected(): void {
		$runner = $this->runner();
		$this->rows['BookingSmsReminderChannel'] = [$this->channel(overrides: ['connectionState' => 'not-connected'])];

		self::assertTrue($runner->isConnected());
		$runner->run(now: new DateTimeImmutable('2026-12-03T09:00:00+00:00'));

		$channelSaves = $this->savesOn(schema: 'BookingSmsReminderChannel');
		self::assertCount(1, $channelSaves);
		self::assertSame('connected', $channelSaves[0][2]['connectionState']);
	}//end testARealProviderMarksTheChannelConnected()

	/**
	 * An appointment already reminded is not sent again; an opted-out one is recorded as skipped.
	 *
	 * @return void
	 */
	public function testRemindedAppointmentsAreLeftAndOptOutsAreSkipped(): void {
		$runner = $this->runner();
		$this->rows['BookingSmsReminderChannel'] = [$this->channel()];
		$this->rows['Appointment'] = [
			$this->appointment(overrides: ['id' => 'ap-done', 'smsReminderStatus' => 'sent']),
			$this->appointment(overrides: ['id' => 'ap-out', 'smsOptOut' => true]),
			$this->appointment(overrides: ['id' => 'ap-bad', 'customerPhone' => '12']),
		];

		$report = $runner->run(now: new DateTimeImmutable('2026-12-03T09:00:00+00:00'));

		self::assertSame(['channels' => 1, 'notConnected' => 0, 'sent' => 0, 'pending' => 0, 'failed' => 1, 'skipped' => 1], $report);
		self::assertSame([], $this->sends);
		$saves = $this->savesOn(schema: 'Appointment');
		self::assertSame(['ap-out', 'ap-bad'], array_map(static fn (array $save): string => $save[3], $saves));
		self::assertSame(['skipped', 'failed'], array_map(static fn (array $save): string => $save[2]['smsReminderStatus'], $saves));
		self::assertNull($saves[0][2]['smsReminderReference']);
	}//end testRemindedAppointmentsAreLeftAndOptOutsAreSkipped()

	/**
	 * A channel without a lead time uses a day; a store that refuses reads answers an empty run.
	 *
	 * @return void
	 */
	public function testTheDefaultLeadTimeAndAnUnavailableStore(): void {
		$runner = $this->runner();
		$this->rows['BookingSmsReminderChannel'] = [$this->channel(overrides: ['sendMinutesBefore' => 0])];
		$this->rows['Appointment'] = new RuntimeException('down');

		$report = $runner->run(now: new DateTimeImmutable('2026-12-03T09:00:00+01:00'));

		self::assertSame(1, $report['channels']);
		self::assertSame(0, $report['sent']);
		$appointmentQuery = array_values(array_filter($this->queries, static fn (array $q): bool => $q[1] === 'Appointment'))[0][2];
		self::assertSame('2026-12-03T08:00:00+00:00', $appointmentQuery['filters']['startTime[gt]']);
		self::assertSame('2026-12-04T08:00:00+00:00', $appointmentQuery['filters']['startTime[lte]']);

		$this->rows['BookingSmsReminderChannel'] = new RuntimeException('down');
		self::assertSame(0, $runner->run(now: new DateTimeImmutable('2026-12-03T09:00:00+00:00'))['channels']);
	}//end testTheDefaultLeadTimeAndAnUnavailableStore()
	/**
	 * Entity rows are read as their JSON form; a start time that is missing
	 * or does not parse leaves the date and time out of the message; a save
	 * that fails is logged and the run goes on; an empty register setting
	 * falls back to shillinq's register.
	 *
	 * @return void
	 */
	public function testEntitiesUnreadableTimesAndFailedSaves(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects(self::exactly(2))->method('error')->with(
			'Shillinq: an SMS reminder outcome could not be saved on Appointment',
			['exception' => 'write refused']
		);
		$runner = $this->runner(register: '', saveFailure: new RuntimeException('write refused'), logger: $logger);
		$this->rows['BookingSmsReminderChannel'] = [new ObjectEntityStub(payload: $this->channel())];
		$no = $this->appointment(overrides: ['id' => 'ap-2', 'appointmentId' => 'A-0413']);
		unset($no['startTime']);
		$this->rows['Appointment'] = [
			new ObjectEntityStub(payload: $no),
			$this->appointment(overrides: ['id' => 'ap-3', 'appointmentId' => 'A-0414', 'startTime' => 'half past never']),
		];

		$report = $runner->run(now: new DateTimeImmutable('2026-12-03T09:00:00+00:00'));

		self::assertSame(['channels' => 1, 'notConnected' => 0, 'sent' => 2, 'pending' => 0, 'failed' => 0, 'skipped' => 0], $report);
		self::assertSame(
			[
				['conn-mb', '+31612345678', 'Hi Ann, see you  at  (A-0413)', 'Kapsalon'],
				['conn-mb', '+31612345678', 'Hi Ann, see you  at  (A-0414)', 'Kapsalon'],
			],
			$this->sends
		);
		self::assertSame(['shillinq', 'shillinq'], array_column($this->queries, 0));
		self::assertSame(['ap-2', 'ap-3'], array_column($this->savesOn(schema: 'Appointment'), 3));
	}//end testEntitiesUnreadableTimesAndFailedSaves()
}//end class
