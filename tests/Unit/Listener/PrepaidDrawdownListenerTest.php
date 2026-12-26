<?php

/**
 * PrepaidDrawdownListener: only humaniq time entries reach the writer.
 *
 * @category Tests
 * @package  OCA\Shillinq\Tests\Unit\Listener
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/prepaid-hour-bundles/specs/retainer-billing-management/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Listener;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Event\ObjectCreatedEvent;
use OCA\OpenRegister\Event\ObjectDeletedEvent;
use OCA\OpenRegister\Event\ObjectUpdatedEvent;
use OCA\Shillinq\Kernel\Contracts\HrmqCostRateAdapterInterface;
use OCA\Shillinq\Kernel\Contracts\ListenerSchemaResolverInterface;
use OCA\Shillinq\Listener\PrepaidDrawdownListener;
use OCA\Shillinq\Service\Retainer\EntryChange;
use OCA\Shillinq\Service\Retainer\PrepaidDrawdownRuleSource;
use OCA\Shillinq\Service\Retainer\PrepaidDrawdownWriter;
use OCP\EventDispatcher\Event;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * The listener filters on humaniq's TimeEntry and hands the entry to the writer.
 */
final class PrepaidDrawdownListenerTest extends TestCase {

	/**
	 * A time entry entity.
	 *
	 * @param array<string, mixed> $data The entry.
	 *
	 * @return ObjectEntity The entity.
	 */
	private static function entity(array $data): ObjectEntity {
		$entity = new ObjectEntity();
		$entity->setUuid('te-1');
		$entity->setObject($data);
		return $entity;
	}//end entity()

	/**
	 * The listener, with a resolver that answers $isTimeEntry.
	 *
	 * @param PrepaidDrawdownWriter $writer      The writer double.
	 * @param bool                  $isTimeEntry Whether the object is a humaniq TimeEntry.
	 * @param LoggerInterface|null  $logger      The logger double.
	 *
	 * @return PrepaidDrawdownListener The listener.
	 */
	private function listener(PrepaidDrawdownWriter $writer, bool $isTimeEntry, ?LoggerInterface $logger=null): PrepaidDrawdownListener {
		$resolver = $this->createMock(ListenerSchemaResolverInterface::class);
		$resolver->method('matchesRegisterAndSchema')->willReturnCallback(
			static fn (?object $entity, string $registerSlug, string $schemaSlug): bool => $isTimeEntry && $registerSlug === 'hrmq' && $schemaSlug === 'TimeEntry'
		);
		$humaniq = $this->createMock(HrmqCostRateAdapterInterface::class);
		$humaniq->method('registerSlug')->willReturn('hrmq');

		return new PrepaidDrawdownListener(writer: $writer, schemaResolver: $resolver, humaniq: $humaniq, logger: ($logger ?? $this->createMock(LoggerInterface::class)), rules: new PrepaidDrawdownRuleSource());
	}//end listener()

	/**
	 * Matches the change the listener hands the writer.
	 *
	 * @param string                    $entryId The expected entry id.
	 * @param array<string, mixed>|null $entry   The expected entry.
	 *
	 * @return \PHPUnit\Framework\Constraint\Callback<EntryChange> The constraint.
	 */
	private static function change(string $entryId, ?array $entry): \PHPUnit\Framework\Constraint\Callback {
		return self::callback(
			static fn (EntryChange $change): bool => $change->entryId === $entryId && $change->entry === $entry && $change->rules->app === 'humaniq'
		);
	}//end change()

	public function testAnUpdatedTimeEntryReachesTheWriter(): void {
		$entry  = ['approvalState' => 'approved', 'hours' => 1.0];
		$writer = $this->createMock(PrepaidDrawdownWriter::class);
		$writer->expects(self::once())->method('sync')->with(self::change(entryId: 'te-1', entry: $entry))->willReturn('drawn');

		$this->listener(writer: $writer, isTimeEntry: true)->handle(new ObjectUpdatedEvent(self::entity($entry), self::entity([])));
	}//end testAnUpdatedTimeEntryReachesTheWriter()

	public function testACreatedTimeEntryReachesTheWriter(): void {
		$writer = $this->createMock(PrepaidDrawdownWriter::class);
		$writer->expects(self::once())->method('sync')->with(self::change(entryId: 'te-1', entry: ['hours' => 1.0]))->willReturn('none');

		$this->listener(writer: $writer, isTimeEntry: true)->handle(new ObjectCreatedEvent(self::entity(['hours' => 1.0])));
	}//end testACreatedTimeEntryReachesTheWriter()

	public function testADeletedTimeEntryReachesTheWriterWithoutAnEntry(): void {
		$writer = $this->createMock(PrepaidDrawdownWriter::class);
		$writer->expects(self::once())->method('sync')->with(self::change(entryId: 'te-1', entry: null))->willReturn('reversed');

		$this->listener(writer: $writer, isTimeEntry: true)->handle(new ObjectDeletedEvent(self::entity(['hours' => 1.0])));
	}//end testADeletedTimeEntryReachesTheWriterWithoutAnEntry()

	public function testOtherObjectsAndEventsAreIgnored(): void {
		$writer = $this->createMock(PrepaidDrawdownWriter::class);
		$writer->expects(self::never())->method('sync');

		$this->listener(writer: $writer, isTimeEntry: false)->handle(new ObjectCreatedEvent(self::entity(['hours' => 1.0])));
		$this->listener(writer: $writer, isTimeEntry: true)->handle(new Event());
	}//end testOtherObjectsAndEventsAreIgnored()

	public function testAWriterFailureIsLoggedAndSwallowed(): void {
		$writer = $this->createMock(PrepaidDrawdownWriter::class);
		$writer->method('sync')->willThrowException(new RuntimeException('store down'));
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects(self::once())->method('warning');

		$this->listener(writer: $writer, isTimeEntry: true, logger: $logger)->handle(new ObjectCreatedEvent(self::entity(['hours' => 1.0])));
	}//end testAWriterFailureIsLoggedAndSwallowed()
}//end class
