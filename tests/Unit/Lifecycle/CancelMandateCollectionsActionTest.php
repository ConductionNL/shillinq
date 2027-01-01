<?php

/**
 * Tests for CancelMandateCollectionsAction.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/bookkeeping-sepa-direct-debit/spec.md
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Lifecycle;

use DateTimeImmutable;
use OCA\OpenRegister\Lifecycle\LifecycleActionContext;
use OCA\Shillinq\Lifecycle\Action\CancelMandateCollectionsAction;
use OCA\Shillinq\Service\RegisterLocation;
use OCA\Shillinq\Tests\Unit\Service\Support\InMemoryObjectServiceStub;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * Cancelling a mandate cancels its future scheduled collections.
 */
#[CoversClass(CancelMandateCollectionsAction::class)]
#[UsesClass(\OCA\Shillinq\Util\ObjectIdentifier::class)]
final class CancelMandateCollectionsActionTest extends TestCase {

	/**
	 * A collection.
	 *
	 * @param string $id      The id.
	 * @param string $mandate The mandate id.
	 * @param string $status  The status.
	 * @param string $due     The requested collection date.
	 *
	 * @return array<string, mixed>
	 */
	private static function collection(string $id, string $mandate, string $status, string $due): array {
		return ['id' => $id, 'mandateId' => $mandate, 'status' => $status, 'requestedCollectionDate' => $due];

	}//end collection()

	/**
	 * The ids the action saved, with the status each was saved under.
	 *
	 * @param InMemoryObjectServiceStub $store The store the action wrote to.
	 *
	 * @return array<string, string>
	 */
	private static function savedStatuses(InMemoryObjectServiceStub $store): array {
		$saved = [];
		foreach ($store->saved as $write) {
			$saved[$write['object']['id']] = $write['object']['status'];
		}

		return $saved;

	}//end savedStatuses()

	/**
	 * The store holding one mandate's future, past and submitted collections and another mandate's.
	 *
	 * @return InMemoryObjectServiceStub
	 */
	private static function store(): InMemoryObjectServiceStub {
		$future = (new DateTimeImmutable('+30 days'))->format('Y-m-d');
		$past = (new DateTimeImmutable('-30 days'))->format('Y-m-d');

		return new InMemoryObjectServiceStub(
			data: [
				'DirectDebitCollection' => [
					self::collection(id: 'c-1', mandate: 'm-1', status: 'scheduled', due: $future),
					self::collection(id: 'c-2', mandate: 'm-1', status: 'scheduled', due: $past),
					self::collection(id: 'c-3', mandate: 'm-1', status: 'submitted', due: $future),
					self::collection(id: 'c-4', mandate: 'm-2', status: 'scheduled', due: $future),
				],
			]
		);

	}//end store()

	/**
	 * Every scheduled collection of the mandate is cancelled; submitted ones and other mandates' are left alone.
	 *
	 * @return void
	 */
	public function testOnlyTheScheduledCollectionsOfTheMandateAreCancelled(): void {
		$store = self::store();
		$location = $this->createConfiguredMock(type: RegisterLocation::class, configuration: ['getRegisterSlug' => 'shillinq']);
		$mandate = ['id' => 'm-1', 'status' => 'cancelled', 'cancellationReason' => 'Customer cancelled'];

		$result = (new CancelMandateCollectionsAction(objectService: $store, registerLocation: $location))->execute(
			new LifecycleActionContext(objectData: $mandate, previousData: $mandate, parameters: [], actionName: 'cancel')
		);

		$this->assertSame(expected: $mandate, actual: $result);
		$this->assertSame(expected: ['c-1' => 'cancelled', 'c-2' => 'cancelled'], actual: self::savedStatuses(store: $store));

	}//end testOnlyTheScheduledCollectionsOfTheMandateAreCancelled()
}//end class
