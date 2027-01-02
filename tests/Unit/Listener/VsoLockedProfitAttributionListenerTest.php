<?php

/**
 * Tests for VsoLockedProfitAttributionListener: a VSO-locked year refuses an amendment of its profit attribution.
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

use OCA\OpenRegister\Db\AuditTrail\ObjectAuditEvent;
use OCA\OpenRegister\Db\AuditTrailMapper;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Event\ObjectUpdatingEvent;
use OCA\Shillinq\Kernel\Contracts\InnovatieboxAuditEventLoggerInterface;
use OCA\Shillinq\Kernel\Contracts\VsoLockingValidatorInterface;
use OCA\Shillinq\Listener\ProfitAttributionChange;
use OCA\Shillinq\Listener\VsoLockedProfitAttributionListener;
use OCA\Shillinq\Service\ListenerSchemaResolver;
use OCP\IL10N;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use RuntimeException;

/**
 * A profit attribution of a VSO-locked year cannot be amended, and the attempt is audited.
 */
#[CoversClass(VsoLockedProfitAttributionListener::class)]
#[UsesClass(ProfitAttributionChange::class)]
final class VsoLockedProfitAttributionListenerTest extends TestCase {
	private const LOCKED = [
		'administrationId' => 'adm-1',
		'financialYear' => 2024,
		'vso_locked' => true,
		'kwalificerende_winst_voor_nexus' => 100000,
	];

	/**
	 * The audit trail double.
	 *
	 * @var AuditTrailMapper&MockObject
	 */
	private AuditTrailMapper $audit;

	/**
	 * Whether the year is locked by any of its rows.
	 *
	 * @var bool
	 */
	private bool $yearLockedByRows = false;

	/**
	 * Build the audit double for each test.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->audit = $this->createMock(AuditTrailMapper::class);
		$this->yearLockedByRows = false;
	}//end setUp()

	/**
	 * The listener over doubles.
	 *
	 * @param string $schema The schema the resolver reports.
	 *
	 * @return VsoLockedProfitAttributionListener
	 */
	private function listener(string $schema = 'IBProfitAttribution'): VsoLockedProfitAttributionListener {
		$resolver = $this->createMock(ListenerSchemaResolver::class);
		$resolver->method('matchesSchema')->willReturnCallback(static fn ($entity, string $slug): bool => $slug === $schema);
		$validator = $this->createMock(VsoLockingValidatorInterface::class);
		$validator->method('isYearLocked')->willReturnCallback(fn (): bool => $this->yearLockedByRows);
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(static fn (string $text, array $parameters = []): string => vsprintf($text, $parameters));

		return new VsoLockedProfitAttributionListener($resolver, $validator, $this->audit, $l10n, new NullLogger());
	}//end listener()

	/**
	 * An entity holding the data.
	 *
	 * @param array<string, mixed> $data The object data.
	 *
	 * @return ObjectEntity
	 */
	private static function entity(array $data): ObjectEntity {
		$entity = new ObjectEntity();
		$entity->setUuid('ib-1');
		$entity->setObject($data);

		return $entity;
	}//end entity()

	/**
	 * Run an update and return the event.
	 *
	 * @param array<string, mixed> $before The stored data.
	 * @param array<string, mixed> $after  The data to save.
	 * @param string               $schema The schema the resolver reports.
	 *
	 * @return ObjectUpdatingEvent
	 */
	private function update(array $before, array $after, string $schema = 'IBProfitAttribution'): ObjectUpdatingEvent {
		$event = new ObjectUpdatingEvent(self::entity($after), self::entity($before));
		$this->listener($schema)->handle($event);

		return $event;
	}//end update()

	/**
	 * Changing the qualifying profit of a locked year is refused with the message, before the save.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/bookkeeping-innovatiebox-administratie/spec.md#req-iba-008
	 */
	public function testAnAmendmentOfALockedYearIsRefusedWithTheMessage(): void {
		$event = $this->update(self::LOCKED, ['kwalificerende_winst_voor_nexus' => 90000] + self::LOCKED);

		self::assertSame(
			'Year 2024 is VSO-locked (VSO-001). Amendments require amended aangifte + Belastingdienst approval.',
			$event->getErrors()['message'] ?? null
		);
		self::assertSame('kwalificerende_winst_voor_nexus', $event->getErrors()['field'] ?? null);
		self::assertTrue($event->isPropagationStopped(), 'the save is stopped');
	}//end testAnAmendmentOfALockedYearIsRefusedWithTheMessage()

	/**
	 * The refused attempt is written to the audit trail of the stored attribution, with the changed fields.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/bookkeeping-innovatiebox-administratie/spec.md#req-iba-008
	 */
	public function testTheRefusedAttemptIsAudited(): void {
		$this->audit->expects(self::once())->method('recordObjectEvent')->with(
			self::callback(static function (ObjectAuditEvent $event): bool {
				$context = $event->context;

				return $event->action === InnovatieboxAuditEventLoggerInterface::EVENT_PROFIT_AMENDMENT_BLOCKED
					&& $context['reason'] === 'vso_locked'
					&& $context['financialYear'] === 2024
					&& $context['subject_id'] === 'ib-1'
					&& $context['details'] === ['changed_keys' => ['kwalificerende_winst_voor_nexus']];
			})
		);

		$this->update(self::LOCKED, ['kwalificerende_winst_voor_nexus' => 90000] + self::LOCKED);
	}//end testTheRefusedAttemptIsAudited()

	/**
	 * A failed audit write does not stop the refusal.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/bookkeeping-innovatiebox-administratie/spec.md#req-iba-008
	 */
	public function testAFailedAuditWriteStillRefuses(): void {
		$this->audit->method('recordObjectEvent')->willThrowException(new RuntimeException('audit down'));

		$event = $this->update(self::LOCKED, ['kwalificerende_winst_voor_nexus' => 1] + self::LOCKED);

		self::assertNotSame([], $event->getErrors());
	}//end testAFailedAuditWriteStillRefuses()

	/**
	 * A row that is not locked, in a year no row locks, can be amended.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/bookkeeping-innovatiebox-administratie/spec.md#req-iba-008
	 */
	public function testAnUnlockedYearCanBeAmended(): void {
		$open = ['vso_locked' => false] + self::LOCKED;
		$this->audit->expects(self::never())->method('recordObjectEvent');

		$event = $this->update($open, ['kwalificerende_winst_voor_nexus' => 90000] + $open);

		self::assertSame([], $event->getErrors());
		self::assertFalse($event->isPropagationStopped());
	}//end testAnUnlockedYearCanBeAmended()

	/**
	 * Signing the VSO, the change of vso_locked from false to true, is not an amendment.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/bookkeeping-innovatiebox-administratie/spec.md#req-iba-008
	 */
	public function testSigningTheVsoIsAllowed(): void {
		$open = ['vso_locked' => false] + self::LOCKED;
		$this->audit->expects(self::never())->method('recordObjectEvent');

		foreach ([false, true] as $yearLockedByRows) {
			$this->yearLockedByRows = $yearLockedByRows;
			$event = $this->update($open, ['vso_locked' => true] + $open);
			self::assertSame([], $event->getErrors());
			self::assertFalse($event->isPropagationStopped());
		}
	}//end testSigningTheVsoIsAllowed()

	/**
	 * A signing that also changes a value is an amendment.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/bookkeeping-innovatiebox-administratie/spec.md#req-iba-008
	 */
	public function testASigningThatAlsoChangesAValueIsRefused(): void {
		$this->yearLockedByRows = true;
		$open = ['vso_locked' => false] + self::LOCKED;

		self::assertNotSame([], $this->update($open, ['vso_locked' => true, 'kwalificerende_winst_voor_nexus' => 5] + $open)->getErrors());
	}//end testASigningThatAlsoChangesAValueIsRefused()

	/**
	 * A year locked by another row of the same year refuses an amendment of a row that is not locked itself.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/bookkeeping-innovatiebox-administratie/spec.md#req-iba-008
	 */
	public function testAYearLockedByAnotherRowRefusesAnAmendment(): void {
		$this->yearLockedByRows = true;
		$open = ['vso_locked' => false] + self::LOCKED;

		self::assertNotSame([], $this->update($open, ['kwalificerende_winst_voor_nexus' => 5] + $open)->getErrors());
	}//end testAYearLockedByAnotherRowRefusesAnAmendment()

	/**
	 * A save that changes nothing is let through, and so is another schema.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/bookkeeping-innovatiebox-administratie/spec.md#req-iba-008
	 */
	public function testAnUnchangedSaveAndAnotherSchemaAreLetThrough(): void {
		$this->audit->expects(self::never())->method('recordObjectEvent');

		self::assertSame([], $this->update(self::LOCKED, self::LOCKED)->getErrors());
		self::assertSame([], $this->update(self::LOCKED, ['kwalificerende_winst_voor_nexus' => 1] + self::LOCKED, 'NexusCalculation')->getErrors());
	}//end testAnUnchangedSaveAndAnotherSchemaAreLetThrough()
}//end class
