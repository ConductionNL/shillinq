<?php

/**
 * Billed Readings test
 *
 * A meter reading is billed on one invoice only: the rule that refuses an
 * unrated or already invoiced reading, and the step that moves every usage
 * line's reading to invoiced with the invoice id.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Service\Usage
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-11-24-sales-usage-billing/specs/usage-metered-billing/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Service\Usage;

use OCA\OpenRegister\Contract\ObjectEntityInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectPatch;
use OCA\Shillinq\Service\Lifecycle\ObjectTransitionRunner;
use OCA\Shillinq\Service\RegisterLocation;
use OCA\Shillinq\Service\Usage\BilledReadings;
use OCA\Shillinq\Tests\Unit\Service\Support\InMemoryObjectServiceStub;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * The billed-once rule for meter readings.
 *
 * @spec openspec/changes/archive/2026-11-24-sales-usage-billing/specs/usage-metered-billing/spec.md
 */
#[CoversClass(BilledReadings::class)]
final class BilledReadingsTest extends TestCase {

	/**
	 * A rated reading may be billed.
	 *
	 * @return void
	 */
	public function testARatedReadingIsBillable(): void {
		$this->billed(store: new RecordingStore(entity: $this->createStub(ObjectEntityInterface::class)), runner: $this->runnerExpecting([]))
			->assertBillable(reading: ['status' => 'rated'], id: 'r-1');

		$this->addToAssertionCount(1);
	}//end testARatedReadingIsBillable()

	/**
	 * A reading that is already on an invoice is a conflict, named by its id.
	 *
	 * @return void
	 */
	public function testAnInvoicedReadingIsAConflict(): void {
		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('Conflict: meter reading r-7 is already invoiced');

		$this->billed(store: new RecordingStore(entity: $this->createStub(ObjectEntityInterface::class)), runner: $this->runnerExpecting([]))
			->assertBillable(reading: ['status' => 'invoiced'], id: 'r-7');
	}//end testAnInvoicedReadingIsAConflict()

	/**
	 * A reading that is not rated yet is refused, and is not called a conflict.
	 *
	 * @return void
	 */
	public function testAnUnratedReadingIsRefusedWithoutBeingAConflict(): void {
		$billed = $this->billed(store: new RecordingStore(entity: $this->createStub(ObjectEntityInterface::class)), runner: $this->runnerExpecting([]));

		foreach ([['status' => 'unrated'], [], ['status' => 'draft']] as $reading) {
			try {
				$billed->assertBillable(reading: $reading, id: 'r-2');
				$this->fail('An unrated reading must be refused.');
			} catch (RuntimeException $refusal) {
				$this->assertSame('Meter reading r-2 is not rated yet', $refusal->getMessage());
			}
		}
	}//end testAnUnratedReadingIsRefusedWithoutBeingAConflict()

	/**
	 * Every usage line's reading is patched with the invoice id and moved to invoiced; other lines are left alone.
	 *
	 * @return void
	 */
	public function testEveryUsageLineMovesItsReadingToInvoiced(): void {
		$store  = new RecordingStore(entity: $this->createStub(ObjectEntityInterface::class));
		$runner = $this->runnerExpecting(['r-1', 'r-3']);

		$this->billed(store: $store, runner: $runner)->markInvoiced(
			lineDrafts: [
				['sourceType' => 'usage', 'sourceId' => 'r-1'],
				['sourceType' => 'time', 'sourceId' => 't-9'],
				['sourceType' => 'usage', 'sourceId' => ''],
				['description' => 'no source'],
				['sourceType' => 'usage', 'sourceId' => 'r-3'],
			],
			invoiceId: 'inv-42'
		);

		$this->assertSame(['r-1', 'r-3'], array_column($store->patches, 'objectId'));
		foreach ($store->patches as $patch) {
			$this->assertSame(['invoiceId' => 'inv-42'], $patch['data']);
			$this->assertSame('reg-slug', $patch['register']);
			$this->assertSame('MeterReading', $patch['schema']);
		}
	}//end testEveryUsageLineMovesItsReadingToInvoiced()

	/**
	 * An invoice with no usage lines touches nothing.
	 *
	 * @return void
	 */
	public function testAnInvoiceWithoutUsageLinesTouchesNothing(): void {
		$store = new RecordingStore(entity: $this->createStub(ObjectEntityInterface::class));

		$this->billed(store: $store, runner: $this->runnerExpecting([]))
			->markInvoiced(lineDrafts: [['sourceType' => 'time', 'sourceId' => 't-1']], invoiceId: 'inv-1');

		$this->assertSame([], $store->patches);
	}//end testAnInvoiceWithoutUsageLinesTouchesNothing()

	/**
	 * Build the class under test.
	 *
	 * @param RecordingStore         $store  The object store.
	 * @param ObjectTransitionRunner $runner The transition runner.
	 *
	 * @return BilledReadings
	 */
	private function billed(RecordingStore $store, ObjectTransitionRunner $runner): BilledReadings {
		$location = $this->createStub(RegisterLocation::class);
		$location->method('getRegisterSlug')->willReturn('reg-slug');

		return new BilledReadings(objectService: $store, transitions: $runner, settings: $location);
	}//end billed()

	/**
	 * A runner that must run `invoice` on exactly these readings, in order.
	 *
	 * @param array<int,string> $readingIds The readings.
	 *
	 * @return ObjectTransitionRunner
	 */
	private function runnerExpecting(array $readingIds): ObjectTransitionRunner {
		$runner = $this->createMock(ObjectTransitionRunner::class);
		$call   = 0;
		$runner->expects($this->exactly(count($readingIds)))->method('run')->willReturnCallback(
			function (string $objectId, string $action) use (&$call, $readingIds): void {
				$this->assertSame($readingIds[$call], $objectId);
				$this->assertSame('invoice', $action);
				$call++;
			}
		);

		return $runner;
	}//end runnerExpecting()
}//end class

/**
 * An object store that records the patches it is given.
 */
final class RecordingStore extends InMemoryObjectServiceStub {

	/**
	 * The patches, with the register and schema active when each was made.
	 *
	 * @var array<int,array{objectId:string,data:array<array-key,mixed>,register:string,schema:string}>
	 */
	public array $patches = [];

	/**
	 * Hold the entity a patch answers with.
	 *
	 * @param ObjectEntityInterface $entity The answer.
	 */
	public function __construct(private readonly ObjectEntityInterface $entity) {
		parent::__construct();
	}//end __construct()

	/**
	 * Record the patch instead of storing it.
	 *
	 * @param ObjectPatch|\OCA\OpenRegister\Contract\ObjectPatch $patch        The patch.
	 * @param bool                                               $_rbac        Unused.
	 * @param bool                                               $_multitenancy Unused.
	 *
	 * @return ObjectEntityInterface
	 */
	public function patchObject(
		ObjectPatch|\OCA\OpenRegister\Contract\ObjectPatch $patch,
		bool $_rbac = true,
		bool $_multitenancy = true
	): ObjectEntityInterface {
		$this->patches[] = [
			'objectId' => $patch->objectId,
			'data'     => $patch->data,
			'register' => $patch->target->register,
			'schema'   => $patch->target->schema,
		];

		return $this->entity;
	}//end patchObject()
}//end class
