<?php

/**
 * Tests for SubmissionApprovalListener's detection of a direct approval write.
 *
 * @category Tests
 * @package  OCA\Shillinq\Tests\Unit\Guard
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

namespace OCA\Shillinq\Tests\Unit\Guard;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Event\ObjectUpdatingEvent;
use OCA\Shillinq\Guard\SubmissionApprovalListener;
use OCA\Shillinq\Kernel\Contracts\ListenerSchemaResolverInterface;
use OCA\Shillinq\Kernel\Contracts\VatPositionServiceInterface;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

final class SubmissionApprovalListenerTest extends TestCase {

	private function listener(?float $payable = null, bool $fromWritten = true): SubmissionApprovalListener {
		$returns = $this->createMock(VatPositionServiceInterface::class);
		$returns->method('payableOf')->willReturnCallback(
			static fn (array $return): ?float => ($fromWritten === true) ? (float)($return['amount'] ?? 0) : $payable
		);
		$schemas = $this->createMock(ListenerSchemaResolverInterface::class);
		$schemas->method('matchesSchema')->willReturnCallback(static fn (?object $entity, string $expectedSlug): bool => $expectedSlug === 'VatReturn');
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('joris');
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);
		return new SubmissionApprovalListener(schemas: $schemas, session: $session, logger: $this->createMock(LoggerInterface::class), returns: $returns);
	}//end listener()

	private function update(array $old, array $new): ObjectUpdatingEvent {
		return new ObjectUpdatingEvent(newObject: (new ObjectEntity())->setObject($new), oldObject: (new ObjectEntity())->setObject($old));
	}//end update()

	public function testApprovingADraftRecordsWhoWhenAndTheAmount(): void {
		$event = $this->update(old: ['state' => 'draft', 'amount' => 8000], new: ['state' => 'approved', 'amount' => 8000]);
		$this->listener()->handle($event);
		$stamp = $event->getModifiedData();
		self::assertSame('joris', $stamp['approvedBy']);
		self::assertSame(8000.0, $stamp['approvedAmount']);
		self::assertNotEmpty($stamp['approvedAt']);
		self::assertFalse($event->isPropagationStopped());
	}//end testApprovingADraftRecordsWhoWhenAndTheAmount()

	/**
	 * Approving a return written as 4000 whose ledger computes 8000 records 8000 as the approved amount.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/bookkeeping-vat-btw-filing/spec.md#scenario-the-computed-amount-is-what-an-approval-records
	 */
	public function testApprovingRecordsTheLedgerAmountNotTheWrittenOne(): void {
		$event = $this->update(old: ['state' => 'draft', 'amount' => 4000], new: ['state' => 'approved', 'amount' => 4000]);
		$this->listener(payable: 8000.0, fromWritten: false)->handle($event);
		self::assertSame(8000.0, $event->getModifiedData()['approvedAmount']);
		self::assertFalse($event->isPropagationStopped());
	}//end testApprovingRecordsTheLedgerAmountNotTheWrittenOne()

	public function testAnApprovalWhoseAmountCannotBeComputedIsRefused(): void {
		$event = $this->update(old: ['state' => 'draft', 'amount' => 4000], new: ['state' => 'approved', 'amount' => 4000]);
		$this->listener(payable: null, fromWritten: false)->handle($event);
		self::assertTrue($event->isPropagationStopped());
		self::assertSame(SubmissionApprovalListener::MESSAGE_NO_COMPUTED_AMOUNT, $event->getErrors()['message']);
		self::assertSame([], $event->getModifiedData());
	}//end testAnApprovalWhoseAmountCannotBeComputedIsRefused()

	public function testReopeningAnApprovedReturnClearsItsApproval(): void {
		$approved = ['state' => 'approved', 'amount' => 8500, 'approvedBy' => 'joris', 'approvedAt' => '2026-12-26T00:00:00Z', 'approvedAmount' => 8000];
		$event    = $this->update(old: $approved, new: [...$approved, 'state' => 'draft']);
		$this->listener()->handle($event);
		self::assertSame(['approvedBy' => null, 'approvedAt' => null, 'approvedAmount' => null], $event->getModifiedData());
		self::assertFalse($event->isPropagationStopped());
	}//end testReopeningAnApprovedReturnClearsItsApproval()

	public function testADirectWriteToTheApprovedAmountIsRefused(): void {
		$approved = ['state' => 'approved', 'amount' => 8500, 'approvedAmount' => 8000];
		$event    = $this->update(old: $approved, new: [...$approved, 'approvedAmount' => 8500]);
		$this->listener()->handle($event);
		self::assertTrue($event->isPropagationStopped());
		self::assertSame(SubmissionApprovalListener::MESSAGE_SERVER_ONLY, $event->getErrors()['message']);
	}//end testADirectWriteToTheApprovedAmountIsRefused()

	public function testAWriteThatLeavesTheApprovalAloneChangesNothing(): void {
		$stored = ['amount' => 8000, 'approvedBy' => 'joris', 'approvedAmount' => 8000];
		self::assertSame([], SubmissionApprovalListener::changedApproval(old: $stored, new: [...$stored, 'notes' => 'x', 'approvedAmount' => 8000.0]));
	}//end testAWriteThatLeavesTheApprovalAloneChangesNothing()

	public function testAClientThatSetsTheApprovedAmountIsNamed(): void {
		self::assertSame(['approvedAmount'], SubmissionApprovalListener::changedApproval(old: ['approvedAmount' => 8000], new: ['approvedAmount' => 9000]));
	}//end testAClientThatSetsTheApprovedAmountIsNamed()

	public function testANewObjectWithAnApprovalIsNamed(): void {
		self::assertSame(['approvedBy', 'approvedAt'], SubmissionApprovalListener::changedApproval(old: [], new: ['approvedBy' => 'me', 'approvedAt' => '2026-12-26T00:00:00Z']));
	}//end testANewObjectWithAnApprovalIsNamed()
}//end class
