<?php

/**
 * Characterisation tests for AppointmentCreatedListener.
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
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Listener;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Event\ObjectCreatedEvent;
use OCA\Shillinq\Kernel\Contracts\WidgetAuthServiceInterface;
use OCA\Shillinq\Listener\AppointmentCreatedListener;
use OCA\Shillinq\Service\Booking\ConfirmationTokenService;
use OCA\Shillinq\Service\ListenerSchemaResolver;
use OCP\EventDispatcher\Event;
use PHPUnit\Framework\TestCase;
use Psr\Log\AbstractLogger;

/**
 * Pins which created appointments get a confirmation token, with what arguments.
 *
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 * phpcs:disable Generic.Commenting.DocComment,Squiz.Commenting,PEAR.Commenting
 */
final class AppointmentCreatedListenerTest extends TestCase {

	public function testOutcomes(): void {
		$pending = [
			'appointmentId' => 'ap-1',
			'status' => 'pending_confirmation',
			'customerId' => 'c-1',
			'customerUserId' => 'u-1',
			'customerName' => 'Ada',
			'customerEmail' => 'ada@example.test',
		];

		$none = ['issued' => [], 'logs' => []];
		self::assertSame($none, $this->outcome('event', '7', 'Appointment', $pending));
		self::assertSame($none, $this->outcome('created', null, 'Appointment', $pending));
		self::assertSame($none, $this->outcome('created', '7', 'Booking', $pending));
		self::assertSame($none, $this->outcome('created', '7', 'Appointment', ['status' => 'confirmed'] + $pending));
		self::assertSame($none, $this->outcome('created', '7', 'Appointment', ['appointmentId' => ''] + $pending));
		self::assertSame(
			[
				'issued' => [[$pending, ['id' => 'c-1', 'userId' => 'u-1', 'name' => 'Ada', 'email' => 'ada@example.test']]],
				'logs' => [],
			],
			$this->outcome('created', '7', ' shillinq/Appointment ', $pending)
		);
		$bare = ['appointmentId' => 'ap-2', 'status' => 'pending_confirmation'];
		self::assertSame(
			[[$bare, ['id' => '', 'userId' => '', 'name' => '', 'email' => '']]],
			$this->outcome('created', '7', 'appointment', $bare)['issued']
		);
		// The stored id travels along, so the send is recorded on this appointment (REQ-BCF-013).
		self::assertSame(
			$bare + ['id' => 'uuid-2'],
			$this->outcome('created', '7', 'appointment', $bare, 'uuid-2')['issued'][0][0]
		);
		self::assertSame(
			['id' => 'kept'] + $bare,
			$this->outcome('created', '7', 'appointment', ['id' => 'kept'] + $bare, 'uuid-2')['issued'][0][0]
		);
		self::assertSame(
			[['error', 'AppointmentCreatedListener: token issuance failed', ['exception' => 'mail down']]],
			$this->outcome('created', '7', 'Appointment', ['customerEmail' => 'fail'] + $pending)['logs']
		);
	}

	/**
	 * The token is issued for the user the confirmation runs on behalf of:
	 * the appointment's owner; for a guest widget booking the owner of the
	 * administration's live widget key; 'system' when neither exists.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-06-14-bookings-confirm-flow/tasks.md#task-10
	 */
	public function testTheTokenIsIssuedForTheUserBehindTheBooking(): void {
		$pending = ['appointmentId' => 'ap-1', 'status' => 'pending_confirmation', 'administrationId' => 'adm-1'];
		$widget = ['source' => 'widget'] + $pending;

		$owned = $this->dispatched('created', '7', 'appointment', $widget, null, 'scheduler', 'publisher');
		self::assertSame(['scheduler'], $owned['issuers']);
		self::assertSame([], $owned['keyLookups'], 'an owned booking does not look at the widget key');

		$guest = $this->dispatched('created', '7', 'appointment', $widget, null, null, 'publisher');
		self::assertSame(['publisher'], $guest['issuers']);
		self::assertSame(['adm-1'], $guest['keyLookups']);

		self::assertSame(['system'], $this->dispatched('created', '7', 'appointment', $widget)['issuers']);

		$internal = $this->dispatched('created', '7', 'appointment', $pending, null, null, 'publisher');
		self::assertSame(['system'], $internal['issuers']);
		self::assertSame([], $internal['keyLookups'], 'only a widget booking borrows the key owner');
	}//end testTheTokenIsIssuedForTheUserBehindTheBooking()

	/**
	 * Dispatch one event and capture the token calls and log records.
	 *
	 * @param string $kind 'created' or 'event'.
	 * @param string|null $schemaId The entity's schema id.
	 * @param string $slug The resolved schema slug.
	 * @param array<string,mixed> $appointment The appointment payload.
	 *
	 * @return array<string,mixed>
	 */
	private function outcome(string $kind, string|null $schemaId, string $slug, array $appointment, ?string $uuid=null): array {
		$dispatched = $this->dispatched($kind, $schemaId, $slug, $appointment, $uuid);
		return ['issued' => $dispatched['issued'], 'logs' => $dispatched['logs']];
	}

	/**
	 * Dispatch one event and capture the token calls, the issuers, the
	 * widget key lookups and the log records.
	 *
	 * @param string $kind 'created' or 'event'.
	 * @param string|null $schemaId The entity's schema id.
	 * @param string $slug The resolved schema slug.
	 * @param array<string,mixed> $appointment The appointment payload.
	 * @param string|null $uuid The stored uuid.
	 * @param string|null $owner The stored object's owner.
	 * @param string|null $keyOwner The owner of the administration's live widget key.
	 *
	 * @return array<string,mixed>
	 */
	private function dispatched(
		string $kind,
		string|null $schemaId,
		string $slug,
		array $appointment,
		?string $uuid=null,
		?string $owner=null,
		?string $keyOwner=null
	): array {
		$issued = [];
		$issuers = [];
		$keyLookups = [];
		$tokens = $this->createMock(ConfirmationTokenService::class);
		$tokens->method('issueAndSend')->willReturnCallback(
			function (array $appointment, array $customer, string $issuedBy='system') use (&$issued, &$issuers): array {
				$issued[] = [$appointment, $customer];
				$issuers[] = $issuedBy;
				if ($customer['email'] === 'fail') {
					throw new \RuntimeException('mail down');
				}

				return [];
			}
		);
		$resolver = $this->createMock(ListenerSchemaResolver::class);
		$resolver->method('schemaSlug')->willReturn($slug);
		$logger = new class extends AbstractLogger {

			public array $records = [];

			public function log($level, \Stringable|string $message, array $context = []): void {
				$this->records[] = [(string) $level, (string) $message, $context];
			}
		};
		$widgetKeys = $this->createMock(WidgetAuthServiceInterface::class);
		$widgetKeys->method('activeKeyOwner')->willReturnCallback(
			function (string $administrationId) use (&$keyLookups, $keyOwner): ?string {
				$keyLookups[] = $administrationId;
				return $keyOwner;
			}
		);
		$entity = new ObjectEntity();
		if ($owner !== null) {
			$entity->setOwner($owner);
		}
		$entity->setSchema($schemaId);
		$entity->setObject($appointment);
		if ($uuid !== null) {
			$entity->setUuid($uuid);
		}

		$event = new Event();
		if ($kind === 'created') {
			$event = new ObjectCreatedEvent($entity);
		}

		(new AppointmentCreatedListener($tokens, $resolver, $logger, $widgetKeys))->handle($event);

		if ($issued !== [] && $issued[0][1]['email'] === 'fail') {
			$issued = [];
		}

		return ['issued' => $issued, 'logs' => $logger->records, 'issuers' => $issuers, 'keyLookups' => $keyLookups];
	}
}
