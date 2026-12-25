<?php

/**
 * Unit tests for ApprovalDecisionActivityListener.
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

use OCA\OpenRegister\Event\TaskSequenceCompletedEvent;
use OCA\OpenRegister\Event\TaskSequenceRejectedEvent;
use OCA\Shillinq\Listener\ApprovalDecisionActivityListener;
use OCA\Shillinq\Service\ApprovalActivityEmitter;
use OCP\EventDispatcher\Event;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * A closed shillinq approval chain lands in the Activity feed (REQ-RAP-006).
 *
 * @spec openspec/specs/bookkeeping-rekenkamer-audit-pack/spec.md#req-rap-006-shillinq-shall-integrate-with-nextcloud-activity-app-for-decision-lifecycle-events
 */
class ApprovalDecisionActivityListenerTest extends TestCase {

	/**
	 * @var ApprovalActivityEmitter&MockObject
	 */
	private ApprovalActivityEmitter $emitter;

	/**
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface $logger;

	/**
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->emitter = $this->createMock(ApprovalActivityEmitter::class);
		$this->logger  = $this->createMock(LoggerInterface::class);
	}//end setUp()

	/**
	 * The listener under test.
	 *
	 * @return ApprovalDecisionActivityListener
	 */
	private function listener(): ApprovalDecisionActivityListener {
		return new ApprovalDecisionActivityListener($this->emitter, $this->logger);
	}//end listener()

	/**
	 * A sequence of the given chain on the given object.
	 *
	 * @param string $chainKey The chain key.
	 * @param string $anchor   The anchor object uuid.
	 *
	 * @return object
	 */
	private function sequence(string $chainKey, string $anchor = 'po-1'): object {
		return new class($chainKey, $anchor) {
			public function __construct(private string $chainKey, private string $anchor) {
			}

			public function getChainKey(): string {
				return $this->chainKey;
			}

			public function getAnchorObjectUuid(): string {
				return $this->anchor;
			}
		};
	}//end sequence()

	/**
	 * A task completed by the given user with the given comment.
	 *
	 * @param string|null $completedBy The decider.
	 * @param string|null $comment     The comment.
	 *
	 * @return object
	 */
	private function task(?string $completedBy, ?string $comment): object {
		return new class($completedBy, $comment) {
			public function __construct(private ?string $completedBy, private ?string $comment) {
			}

			public function getCompletedBy(): ?string {
				return $this->completedBy;
			}

			public function getComment(): ?string {
				return $this->comment;
			}
		};
	}//end task()

	/**
	 * An approved purchase order chain publishes approval_approved by the decider.
	 *
	 * @return void
	 */
	public function testAnApprovedChainPublishesTheApproval(): void {
		$this->emitter->expects($this->once())->method('emitApprovalApproved')->with('PurchaseOrder', 'po-1', 'manager.b');
		$this->emitter->expects($this->never())->method('emitApprovalRejected');

		$this->listener()->handle(new TaskSequenceCompletedEvent($this->sequence(chainKey: 'purchase-order-approval'), $this->task(completedBy: 'manager.b', comment: null), ' manager.b '));
	}//end testAnApprovedChainPublishesTheApproval()

	/**
	 * A rejected supplier invoice chain publishes approval_rejected with the rejecter and reason.
	 *
	 * @return void
	 */
	public function testARejectedChainPublishesTheRejectionAndItsReason(): void {
		$this->emitter->expects($this->never())->method('emitApprovalApproved');
		$this->emitter->expects($this->once())->method('emitApprovalRejected')->with('SupplierInvoice', 'inv-7', 'controller.c', ['reason' => 'Bedrag klopt niet']);

		$this->listener()->handle(new TaskSequenceRejectedEvent($this->sequence(chainKey: 'supplier-invoice-approval', anchor: 'inv-7'), $this->task(completedBy: 'controller.c', comment: 'Bedrag klopt niet')));
	}//end testARejectedChainPublishesTheRejectionAndItsReason()

	/**
	 * Another app's chain, a sequence without an anchor and another event publish nothing.
	 *
	 * @return void
	 */
	public function testOtherChainsAndEventsAreLeftAlone(): void {
		$this->emitter->expects($this->never())->method('emitApprovalApproved');
		$this->emitter->expects($this->never())->method('emitApprovalRejected');

		$listener = $this->listener();
		$listener->handle(new TaskSequenceCompletedEvent($this->sequence(chainKey: 'case-decision-approval'), $this->task(completedBy: 'x', comment: null), 'x'));
		$listener->handle(new TaskSequenceRejectedEvent($this->sequence(chainKey: 'commitment-approval', anchor: ''), $this->task(completedBy: 'x', comment: null)));
		$listener->handle(new Event());
	}//end testOtherChainsAndEventsAreLeftAlone()

	/**
	 * A publish that throws is logged, never raised: the decision stands.
	 *
	 * @return void
	 */
	public function testAFailingPublishIsLoggedNotRaised(): void {
		$this->emitter->method('emitApprovalApproved')->willThrowException(new RuntimeException('activity down'));
		$this->logger->expects($this->once())->method('warning');

		$this->listener()->handle(new TaskSequenceCompletedEvent($this->sequence(chainKey: 'bcf-claim-submit-approval'), $this->task(completedBy: null, comment: null), 'admin'));
	}//end testAFailingPublishIsLoggedNotRaised()
}//end class
