<?php

/**
 * Unit tests for RenewContractAction.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Tests
 * @package  OCA\Shillinq\Tests\Unit\Lifecycle\Action
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/contract-lifecycle-management/spec.md
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Lifecycle\Action;

use ArrayObject;
use DateTime;
use DateTimeImmutable;
use OCA\OpenRegister\Contract\ObjectEntityInterface;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Lifecycle\LifecycleActionContext;
use OCA\Shillinq\Lifecycle\Action\RenewContractAction;
use OCA\Shillinq\Service\RegisterLocation;
use OCP\AppFramework\Utility\ITimeFactory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * REQ-CLM-002 scenario "Renewal creates a linked successor draft".
 */
#[CoversClass(\OCA\Shillinq\Lifecycle\Action\RenewContractAction::class)]
#[UsesClass(\OCA\Shillinq\Util\ObjectIdentifier::class)]
final class RenewContractActionTest extends TestCase {

	/**
	 * An expiring 12-month contract renews into a linked successor draft.
	 *
	 * @return void
	 */
	public function testRenewCreatesLinkedSuccessorDraft(): void {
		$saved = [];
		$action = $this->action(saved: $saved);

		$result = $action->execute(
			new LifecycleActionContext(
				objectData: [
					'id' => 'contract-1',
					'contractNumber' => 'C-2026-007',
					'title' => 'Cleaning',
					'contractType' => 'service',
					'counterpartyReference' => 'contact-9',
					'contractOwner' => 'anna',
					'startDate' => '2026-01-01',
					'endDate' => '2026-12-31',
					'renewalTerms' => ['renewalType' => 'manual', 'renewalTermMonths' => 12, 'noticePeriodDays' => 90],
					'totalContractValue' => 1200,
					'terminationReason' => null,
					'status' => 'renewed',
				],
				previousData: ['status' => 'expiring'],
				parameters: [],
				actionName: RenewContractAction::class
			)
		);

		self::assertSame('successor-1', $result['successorContract']);
		self::assertSame('renewed', $result['status']);
		self::assertCount(1, $saved);
		self::assertSame('Contract', $saved[0]['schema']);

		$successor = $saved[0]['object'];
		self::assertSame('draft', $successor['status']);
		self::assertSame('contract-1', $successor['predecessorContract']);
		self::assertSame('2027-01-01', $successor['startDate']);
		self::assertSame('2027-12-31', $successor['endDate']);
		self::assertSame('C-2026-007-R1', $successor['contractNumber']);
		self::assertSame('contact-9', $successor['counterpartyReference']);
		self::assertSame('anna', $successor['contractOwner']);
		self::assertSame(12, $successor['renewalTerms']['renewalTermMonths']);
		self::assertArrayNotHasKey('totalContractValue', $successor);
		self::assertArrayNotHasKey('terminationReason', $successor);
	}//end testRenewCreatesLinkedSuccessorDraft()

	/**
	 * A contract that already names a successor gets no second one.
	 *
	 * @return void
	 */
	public function testRenewIsIdempotent(): void {
		$saved = [];
		$contract = ['id' => 'contract-1', 'successorContract' => 'successor-0', 'status' => 'renewed'];

		$result = $this->action(saved: $saved)->execute(new LifecycleActionContext($contract, [], [], RenewContractAction::class));

		self::assertSame($contract, $result);
		self::assertSame([], $saved);
	}//end testRenewIsIdempotent()

	/**
	 * Without an end date the successor starts today; without a term it has no end.
	 *
	 * @return void
	 */
	public function testSuccessorWithoutEndDateOrTerm(): void {
		$successor = RenewContractAction::successorOf(
			contract: ['contractNumber' => 'C-1', '@self' => ['id' => 'x']],
			predecessorId: 'x',
			today: new DateTimeImmutable('2026-12-12 15:30:00')
		);

		self::assertSame('2026-12-12', $successor['startDate']);
		self::assertNull($successor['endDate']);
	}//end testSuccessorWithoutEndDateOrTerm()

	/**
	 * A malformed @self block is ignored: the successor points at the payload's uuid.
	 *
	 * @return void
	 */
	public function testMalformedSelfBlockFallsBackToUuid(): void {
		$saved = [];
		$contract = [
			'uuid' => 'contract-uuid-3',
			'@self' => new ArrayObject(['id' => 'not-the-contract']),
			'contractNumber' => 'C-3',
			'endDate' => '2026-12-31',
		];

		$this->action(saved: $saved)->execute(new LifecycleActionContext($contract, [], [], RenewContractAction::class));

		self::assertCount(1, $saved);
		self::assertSame('contract-uuid-3', $saved[0]['object']['predecessorContract']);
		self::assertSame('2027-01-01', $saved[0]['object']['startDate']);
	}//end testMalformedSelfBlockFallsBackToUuid()

	/**
	 * The renewal suffix counts up along the chain.
	 *
	 * @return void
	 */
	public function testRenewalNumber(): void {
		self::assertSame('C-7-R1', RenewContractAction::renewalNumber(number: 'C-7'));
		self::assertSame('C-7-R2', RenewContractAction::renewalNumber(number: 'C-7-R1'));
		self::assertSame('C-7-R10', RenewContractAction::renewalNumber(number: ' C-7-R9 '));
	}//end testRenewalNumber()

	/**
	 * The action over a recording object service.
	 *
	 * @param array<int, array<string, mixed>> $saved Receives every save.
	 *
	 * @return RenewContractAction
	 */
	private function action(array &$saved): RenewContractAction {
		$schema = '';
		$objects = $this->createMock(ObjectServiceInterface::class);
		$objects->method('setRegister')->willReturnSelf();
		$objects->method('setSchema')->willReturnCallback(
			function (string|int $slug) use (&$schema, $objects) {
				$schema = (string)$slug;
				return $objects;
			}
		);
		$objects->method('saveObject')->willReturnCallback(
			function (array $object) use (&$saved, &$schema): ObjectEntityInterface {
				$saved[] = ['schema' => $schema, 'object' => $object];
				$entity = $this->createMock(ObjectEntityInterface::class);
				$entity->method('jsonSerialize')->willReturn(['id' => 'successor-'.count($saved)]);
				return $entity;
			}
		);

		$location = $this->createMock(RegisterLocation::class);
		$location->method('getRegisterSlug')->willReturn('shillinq');

		$time = $this->createMock(ITimeFactory::class);
		$time->method('getDateTime')->willReturn(new DateTime('2026-12-12 10:00:00'));

		return new RenewContractAction(objectService: $objects, registerLocation: $location, time: $time);
	}//end action()
}//end class
