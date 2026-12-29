<?php

/**
 * Unit tests for SmsReminderDispatcher.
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
 * @spec openspec/changes/archive/2026-06-14-bookings-sms-reminder-channel/tasks.md#task-31
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Service\Sms;

use OCA\Shillinq\Service\Sms\SmsOptOutPolicy;
use OCA\Shillinq\Service\Sms\SmsPhoneNumberNormalizer;
use OCA\Shillinq\Service\Sms\SmsProviderAdapterInterface;
use OCA\Shillinq\Service\Sms\SmsReminderDispatcher;
use OCA\Shillinq\Service\Sms\SmsSendResult;
use OCA\Shillinq\Service\Sms\SmsTemplateRenderer;
use PHPUnit\Framework\TestCase;

/**
 * Verifies the dispatch pipeline orders the gate, validation, rendering and
 * provider hand-off correctly and fails closed at each step.
 */
final class SmsReminderDispatcherTest extends TestCase {

	/**
	 * Subject under test.
	 *
	 * @var SmsReminderDispatcher
	 */
	private SmsReminderDispatcher $dispatcher;

	/**
	 * Recording fake adapter.
	 *
	 * @var SmsProviderAdapterInterface
	 */
	private SmsProviderAdapterInterface $adapter;

	/**
	 * Last arguments the adapter was called with.
	 *
	 * @var array<string, mixed>|null
	 */
	private ?array $lastSend = null;

	/**
	 * Wire the dispatcher with real helpers and a recording fake adapter.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$self = $this;
		$this->adapter = new class($self) implements SmsProviderAdapterInterface {

			/**
			 * @var SmsReminderDispatcherTest
			 */
			private $test;

			/**
			 * @param SmsReminderDispatcherTest $test Enclosing test for recording.
			 */
			public function __construct($test) {
				$this->test = $test;
			}

			/**
			 * Record the call and return a sent result.
			 *
			 * @param string $connectorId Connector id.
			 * @param string $e164Recipient Recipient.
			 * @param string $body Body.
			 * @param string|null $senderId Sender.
			 *
			 * @return SmsSendResult Sent result.
			 */
			public function send(string $connectorId, string $e164Recipient, string $body, ?string $senderId = null): SmsSendResult {
				$this->test->recordSend(
					[
						'connectorId' => $connectorId,
						'recipient' => $e164Recipient,
						'body' => $body,
						'senderId' => $senderId,
					]
				);
				return new SmsSendResult(SmsSendResult::STATUS_SENT, 'ref-1', null, 1);
			}
		};

		$this->dispatcher = new SmsReminderDispatcher(
			new SmsOptOutPolicy(),
			new SmsPhoneNumberNormalizer(),
			new SmsTemplateRenderer(),
			$this->adapter
		);

	}//end setUp()

	/**
	 * Record the adapter call (used by the anonymous adapter).
	 *
	 * @param array<string, mixed> $args Call arguments.
	 *
	 * @return void
	 */
	public function recordSend(array $args): void {
		$this->lastSend = $args;

	}//end recordSend()

	/**
	 * Build a valid active channel.
	 *
	 * @return array<string, mixed>
	 */
	private function channel(): array {
		return [
			'status' => 'active',
			'respectOptOut' => true,
			'provider' => 'messagebird',
			'providerConfig' => ['connectorId' => 'openconnector-messagebird-nl'],
			'messageTemplate' => 'Hallo {{customerName}}, boeking {{bookingRef}}.',
			'senderId' => 'Bookings',
			'fallbackPhoneNumber' => '+31611112222',
			'phoneNumberFormat' => 'e164',
		];
	}//end channel()

	/**
	 * Happy path: opted-in recipient with a number gets a normalized, rendered
	 * message handed to the provider.
	 *
	 * @return void
	 */
	public function testHappyPathDispatches(): void {
		$result = $this->dispatcher->dispatch(
			$this->channel(),
			['phone' => '0612345678', 'smsOptOut' => false],
			['customerName' => 'Jan', 'bookingRef' => 'BK001']
		);

		self::assertSame(SmsSendResult::STATUS_SENT, $result->status);
		self::assertTrue($result->isDelivered());
		self::assertNotNull($this->lastSend);
		self::assertSame('+31612345678', $this->lastSend['recipient'], 'Domestic number normalized to E.164');
		self::assertSame('Hallo Jan, boeking BK001.', $this->lastSend['body']);
		self::assertSame('Bookings', $this->lastSend['senderId']);

	}//end testHappyPathDispatches()

	/**
	 * Opted-out recipient is skipped before any provider call.
	 *
	 * @return void
	 */
	public function testOptedOutRecipientIsSkipped(): void {
		$result = $this->dispatcher->dispatch(
			$this->channel(),
			['phone' => '0612345678', 'smsOptOut' => true],
			['customerName' => 'Jan']
		);

		self::assertSame(SmsSendResult::STATUS_SKIPPED, $result->status);
		self::assertNull($this->lastSend, 'Provider must not be called for opted-out recipient');

	}//end testOptedOutRecipientIsSkipped()

	/**
	 * Inactive channel is skipped.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/notification-booking-sms-reminders/spec.md#scenario-disable-sms-channel-temporarily
	 */
	public function testInactiveChannelIsSkipped(): void {
		$channel = $this->channel();
		$channel['status'] = 'inactive';
		$result = $this->dispatcher->dispatch($channel, ['phone' => '0612345678'], []);

		self::assertSame(SmsSendResult::STATUS_SKIPPED, $result->status);
		self::assertNull($this->lastSend);

	}//end testInactiveChannelIsSkipped()

	/**
	 * Falls back to the channel number when the recipient has none.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/notification-booking-sms-reminders/spec.md#scenario-use-fallback-when-booking-contact-unavailable
	 */
	public function testUsesFallbackNumber(): void {
		$result = $this->dispatcher->dispatch(
			$this->channel(),
			['smsOptOut' => false],
			['customerName' => 'Jan', 'bookingRef' => 'BK1']
		);

		self::assertTrue($result->isDelivered());
		self::assertSame('+31611112222', $this->lastSend['recipient']);

	}//end testUsesFallbackNumber()

	/**
	 * No recipient number and no fallback → skipped, not sent.
	 *
	 * @return void
	 */
	public function testNoNumberAnywhereIsSkipped(): void {
		$channel = $this->channel();
		unset($channel['fallbackPhoneNumber']);
		$result = $this->dispatcher->dispatch($channel, ['smsOptOut' => false], ['customerName' => 'Jan']);

		self::assertSame(SmsSendResult::STATUS_SKIPPED, $result->status);
		self::assertNull($this->lastSend);

	}//end testNoNumberAnywhereIsSkipped()

	/**
	 * An invalid recipient number fails (not silently sent).
	 *
	 * @return void
	 */
	public function testInvalidNumberFails(): void {
		$result = $this->dispatcher->dispatch(
			$this->channel(),
			['phone' => '12345', 'smsOptOut' => false],
			['customerName' => 'Jan']
		);

		self::assertSame(SmsSendResult::STATUS_FAILED, $result->status);
		self::assertNull($this->lastSend);

	}//end testInvalidNumberFails()

	/**
	 * A channel without a connector cannot dispatch.
	 *
	 * @return void
	 */
	public function testMissingConnectorFails(): void {
		$channel = $this->channel();
		$channel['providerConfig'] = [];
		$result = $this->dispatcher->dispatch(
			$channel,
			['phone' => '+31612345678', 'smsOptOut' => false],
			['customerName' => 'Jan']
		);

		self::assertSame(SmsSendResult::STATUS_FAILED, $result->status);
		self::assertNull($this->lastSend);

	}//end testMissingConnectorFails()

	/**
	 * Golden: the status, reference and reason of every outcome, in gate order.
	 *
	 * @return void
	 */
	public function testEveryOutcomeCarriesItsReason(): void {
		$optedIn = ['phone' => '0612345678', 'smsOptOut' => false];
		$noSender = $this->channel();
		unset($noSender['senderId']);
		$emptyTemplate = $this->channel();
		$emptyTemplate['messageTemplate'] = '';
		$noFallback = $this->channel();
		unset($noFallback['fallbackPhoneNumber']);
		$badNumber = ['phone' => 'abc', 'smsOptOut' => false];
		$noConnector = $emptyTemplate;
		$noConnector['providerConfig'] = [];

		$outcomes = [];
		foreach ([
			'opted out' => [$this->channel(), ['phone' => '0612345678', 'smsOptOut' => true]],
			'no number' => [$noFallback, ['smsOptOut' => false]],
			'bad number' => [$this->channel(), $badNumber],
			'empty body before connector' => [$noConnector, $optedIn],
			'no sender id' => [$noSender, $optedIn],
		] as $name => [$channel, $recipient]) {
			$this->lastSend = null;
			$result = $this->dispatcher->dispatch($channel, $recipient, ['customerName' => 'Jan']);
			$sent = 'not sent';
			if ($this->lastSend !== null) {
				$sent = $this->lastSend['senderId'];
			}

			$outcomes[$name] = [$result->status, $result->providerReference, $result->reason, $sent];
		}

		self::assertSame(
			[
				'opted out' => [SmsSendResult::STATUS_SKIPPED, null, (new SmsOptOutPolicy())->skipReason($this->channel(), ['phone' => '0612345678', 'smsOptOut' => true]), 'not sent'],
				'no number' => [SmsSendResult::STATUS_SKIPPED, null, 'no recipient phone number and no channel fallback', 'not sent'],
				'bad number' => [SmsSendResult::STATUS_FAILED, null, 'recipient phone number failed E.164/NL validation', 'not sent'],
				'empty body before connector' => [SmsSendResult::STATUS_FAILED, null, 'rendered message body is empty', 'not sent'],
				'no sender id' => [SmsSendResult::STATUS_SENT, 'ref-1', null, null],
			],
			$outcomes
		);

	}//end testEveryOutcomeCarriesItsReason()

	/**
	 * Scenario "Render SMS with booking variables": the spec's template and
	 * booking render to the spec's text and that text is what the provider gets.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/notification-booking-sms-reminders/spec.md#scenario-render-sms-with-booking-variables
	 */
	public function testTheSpecTemplateIsRenderedAndHandedToTheProvider(): void {
		$channel = $this->channel();
		$channel['messageTemplate'] = 'Hallo {{customerName}}, boeking {{bookingRef}} op {{bookingDate}} om {{bookingTime}}';

		$result = $this->dispatcher->dispatch(
			$channel,
			['phone' => '0612345678', 'smsOptOut' => false],
			['customerName' => 'Jan Jansen', 'bookingRef' => 'BK001', 'bookingDate' => '21 mei', 'bookingTime' => '14:30']
		);

		self::assertTrue(condition: $result->isDelivered());
		self::assertSame(expected: 'Hallo Jan Jansen, boeking BK001 op 21 mei om 14:30', actual: $this->lastSend['body']);

	}//end testTheSpecTemplateIsRenderedAndHandedToTheProvider()

	/**
	 * Scenario "Handle provider unavailability gracefully": a provider that
	 * cannot be reached comes back as a failed result carrying its reason, the
	 * dispatch does not throw, and the channel it read is left active.
	 *
	 * @return void
	 */
	public function testAnUnreachableProviderYieldsAFailedResultAndLeavesTheChannelActive(): void {
		$unreachable = new class() implements SmsProviderAdapterInterface {

			/**
			 * @param string $connectorId Connector id.
			 * @param string $e164Recipient Recipient.
			 * @param string $body Body.
			 * @param string|null $senderId Sender.
			 *
			 * @return SmsSendResult A failed result.
			 */
			public function send(string $connectorId, string $e164Recipient, string $body, ?string $senderId = null): SmsSendResult {
				return new SmsSendResult(SmsSendResult::STATUS_FAILED, null, 'provider unreachable');
			}
		};
		$dispatcher = new SmsReminderDispatcher(
			new SmsOptOutPolicy(),
			new SmsPhoneNumberNormalizer(),
			new SmsTemplateRenderer(),
			$unreachable
		);

		$channel = $this->channel();
		$result = $dispatcher->dispatch($channel, ['phone' => '+31612345678', 'smsOptOut' => false], ['customerName' => 'Jan', 'bookingRef' => 'BK001']);

		self::assertSame(SmsSendResult::STATUS_FAILED, $result->status);
		self::assertSame('provider unreachable', $result->reason);
		self::assertFalse($result->isDelivered());
		self::assertSame('active', $channel['status']);

	}//end testAnUnreachableProviderYieldsAFailedResultAndLeavesTheChannelActive()
}//end class
