<?php

/**
 * Unit tests for ExceptionAlertNotifier.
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
 * @spec openspec/specs/bookkeeping-purchase-order-3way/spec.md#req-po3w-005
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Service;

use OCA\Shillinq\Kernel\AppIdentity;
use OCA\Shillinq\Service\ExceptionAlert;
use OCA\Shillinq\Service\ExceptionAlertNotifier;
use OCA\Shillinq\Service\ExceptionResolutionService;
use OCP\Notification\IManager as INotificationManager;
use OCP\Notification\INotification;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Delivering a ThreeWayMatch alert: one notification per recipient, the
 * parameter bag, a log line when nobody is addressed, and a failure that is
 * logged and never thrown.
 *
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 */
#[CoversClass(ExceptionAlertNotifier::class)]
#[UsesClass(ExceptionAlert::class)]
#[UsesClass(ExceptionResolutionService::class)]
final class ExceptionAlertNotifierTest extends TestCase {

	/**
	 * An alert for a match with an invoice header.
	 *
	 * @param array<string, mixed>|null $invoice The invoice header.
	 *
	 * @return ExceptionAlert
	 */
	private function alert(?array $invoice): ExceptionAlert {
		$alert                   = new ExceptionAlert();
		$alert->administrationId = 'adm-1';
		$alert->role             = 'purchasing-manager';
		$alert->subject          = 'three_way_match_exception';
		$alert->matchId          = 'match-9';
		$alert->invoice          = $invoice;

		return $alert;
	}//end alert()

	/**
	 * A notification that records what it was given and answers fluently.
	 *
	 * @param array<string, mixed> $seen Receives the values set on it.
	 *
	 * @return INotification
	 */
	private function recordingNotification(array &$seen): INotification {
		$notification = $this->createStub(type: INotification::class);
		$notification->method('setApp')->willReturnCallback(
			function (string $app) use (&$seen, $notification) {
				$seen['app'] = $app;
				return $notification;
			}
		);
		$notification->method('setUser')->willReturnCallback(
			function (string $user) use (&$seen, $notification) {
				$seen['user'] = $user;
				return $notification;
			}
		);
		$notification->method('setDateTime')->willReturnSelf();
		$notification->method('setObject')->willReturnCallback(
			function (string $type, string $id) use (&$seen, $notification) {
				$seen['object'] = [$type, $id];
				return $notification;
			}
		);
		$notification->method('setSubject')->willReturnCallback(
			function (string $subject, array $parameters = []) use (&$seen, $notification) {
				$seen['subject'] = [$subject, $parameters];
				return $notification;
			}
		);

		return $notification;
	}//end recordingNotification()

	/**
	 * Each recipient gets a notification addressed to them with the alert's parameters.
	 *
	 * @return void
	 */
	public function testEveryRecipientGetsAnAddressedNotificationWithTheAlertParameters(): void {
		$sent    = [];
		$manager = $this->createStub(type: INotificationManager::class);
		$manager->method('createNotification')->willReturnCallback(
			function () use (&$sent) {
				$seen   = [];
				$sent[] = &$seen;
				unset($seen);
				return $this->recordingNotification($sent[array_key_last($sent)]);
			}
		);
		$manager->method('notify')->willReturnCallback(static fn (): null => null);

		$notifier = new ExceptionAlertNotifier(notificationManager: $manager, logger: $this->createStub(type: LoggerInterface::class));
		$invoice  = ['id' => 'inv-1', 'invoiceNumber' => 'INV-77', 'supplierId' => 'sup-3', 'totalInclVat' => '12100', 'currency' => 'USD'];
		$notifier->deliver($this->alert($invoice), ['ann', 'bob']);

		self::assertSame(['ann', 'bob'], array_column($sent, 'user'));
		self::assertSame(AppIdentity::APP_ID, $sent[0]['app']);
		self::assertSame([ExceptionResolutionService::NOTIFICATION_OBJECT_TYPE, 'match-9'], $sent[0]['object']);
		self::assertSame(
			[
				'three_way_match_exception',
				[
					'matchId' => 'match-9',
					'invoiceId' => 'inv-1',
					'invoiceNumber' => 'INV-77',
					'supplierId' => 'sup-3',
					'totalInclVat' => 12100,
					'currency' => 'USD',
				],
			],
			$sent[1]['subject']
		);
	}//end testEveryRecipientGetsAnAddressedNotificationWithTheAlertParameters()

	/**
	 * Without an invoice the parameters fall back to empty values and euros.
	 *
	 * @return void
	 */
	public function testAnAlertWithoutAnInvoiceCarriesEmptyInvoiceParameters(): void {
		$seen    = [];
		$manager = $this->createStub(type: INotificationManager::class);
		$manager->method('createNotification')->willReturn($this->recordingNotification($seen));

		$notifier = new ExceptionAlertNotifier(notificationManager: $manager, logger: $this->createStub(type: LoggerInterface::class));
		$notifier->deliver($this->alert(null), ['ann']);

		self::assertSame(
			['matchId' => 'match-9', 'invoiceId' => '', 'invoiceNumber' => '', 'supplierId' => '', 'totalInclVat' => 0, 'currency' => 'EUR'],
			$seen['subject'][1]
		);
	}//end testAnAlertWithoutAnInvoiceCarriesEmptyInvoiceParameters()

	/**
	 * A role with no members sends nothing and says so in the log.
	 *
	 * @return void
	 */
	public function testARoleWithoutMembersSendsNothingAndLogsIt(): void {
		$manager = $this->createMock(type: INotificationManager::class);
		$manager->expects(self::never())->method('notify');
		$logger = $this->createMock(type: LoggerInterface::class);
		$logger->expects(self::once())->method('info')->with(
			self::stringContains('no recipients'),
			['administrationId' => 'adm-1', 'role' => 'purchasing-manager', 'matchId' => 'match-9']
		);

		(new ExceptionAlertNotifier(notificationManager: $manager, logger: $logger))->deliver($this->alert(null), []);
	}//end testARoleWithoutMembersSendsNothingAndLogsIt()

	/**
	 * A failing dispatch is logged for that recipient and the next one still gets theirs.
	 *
	 * @return void
	 */
	public function testAFailedDispatchIsLoggedAndTheNextRecipientIsStillNotified(): void {
		$seen    = [];
		$manager = $this->createMock(type: INotificationManager::class);
		$manager->method('createNotification')->willReturn($this->recordingNotification($seen));
		$manager->expects(self::exactly(2))->method('notify')->willReturnCallback(
			static function () use (&$seen): void {
				if ($seen['user'] === 'ann') {
					throw new \RuntimeException('push service down');
				}
			}
		);
		$logger = $this->createMock(type: LoggerInterface::class);
		$logger->expects(self::once())->method('warning')->with(
			self::stringContains('failed to dispatch'),
			self::callback(
				static fn (array $context): bool => ($context['userId'] === 'ann'
					&& $context['exception'] === 'push service down'
					&& $context['matchId'] === 'match-9')
			)
		);

		(new ExceptionAlertNotifier(notificationManager: $manager, logger: $logger))->deliver($this->alert(null), ['ann', 'bob']);
	}//end testAFailedDispatchIsLoggedAndTheNextRecipientIsStillNotified()
}//end class
