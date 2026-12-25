<?php

/**
 * Approval Chain Activity Listener
 *
 * Publishes the approved and rejected rows of the decision lifecycle Activity
 * feed when OpenRegister closes one of shillinq's approval chains.
 *
 * @category Listener
 * @package  OCA\Shillinq\Listener
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/bookkeeping-rekenkamer-audit-pack/spec.md#req-rap-006-shillinq-shall-integrate-with-nextcloud-activity-app-for-decision-lifecycle-events
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Listener;

use OCA\Shillinq\Service\ApprovalActivityEmitter;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Turns a closed approval chain into an `approval_approved` or
 * `approval_rejected` Activity entry (REQ-RAP-006 rows 2 and 3).
 *
 * The approval steps of a purchase order, a supplier invoice, a commitment and
 * a BCF claim run on OpenRegister's approval chains (`x-openregister-approval-chains`):
 * OpenRegister provisions them as a task sequence and, when the sequence
 * closes, dispatches `TaskSequenceCompletedEvent` (approved, with the decider)
 * or `TaskSequenceRejectedEvent` (with the rejecting task). Both are
 * dispatched after the decision is stored, so publishing here cannot affect it.
 *
 * Other apps' chains fire the same events, so only the chain keys shillinq
 * declares are handled. The events are read by method, not by class, because
 * their classes only exist once OpenRegister does. Publishing is best-effort:
 * the emitter logs its own failures, and anything else is logged here.
 *
 * @template-implements IEventListener<Event>
 *
 * @spec openspec/specs/bookkeeping-rekenkamer-audit-pack/spec.md#req-rap-006-shillinq-shall-integrate-with-nextcloud-activity-app-for-decision-lifecycle-events
 */
class ApprovalDecisionActivityListener implements IEventListener {

	/**
	 * OpenRegister's event for an approved chain.
	 *
	 * @var string
	 */
	public const COMPLETED_EVENT = 'OCA\\OpenRegister\\Event\\TaskSequenceCompletedEvent';

	/**
	 * OpenRegister's event for a rejected chain.
	 *
	 * @var string
	 */
	public const REJECTED_EVENT = 'OCA\\OpenRegister\\Event\\TaskSequenceRejectedEvent';

	/**
	 * Shillinq's approval chain keys, each to the schema it gates.
	 *
	 * @var array<string, string>
	 */
	public const CHAINS = [
		'purchase-order-approval'   => 'PurchaseOrder',
		'supplier-invoice-approval' => 'SupplierInvoice',
		'commitment-approval'       => 'Commitment',
		'bcf-claim-submit-approval' => 'BcfClaim',
	];

	/**
	 * Constructor.
	 *
	 * @param ApprovalActivityEmitter $emitter Publishes the Activity entries.
	 * @param LoggerInterface         $logger  PSR logger.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/bookkeeping-rekenkamer-audit-pack/spec.md#req-rap-006-shillinq-shall-integrate-with-nextcloud-activity-app-for-decision-lifecycle-events
	 */
	public function __construct(
		private readonly ApprovalActivityEmitter $emitter,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Publish the decision of a closed shillinq approval chain.
	 *
	 * @param Event $event The dispatched event.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/bookkeeping-rekenkamer-audit-pack/spec.md#req-rap-006-shillinq-shall-integrate-with-nextcloud-activity-app-for-decision-lifecycle-events
	 */
	public function handle(Event $event): void {
		$approved = is_a($event, self::COMPLETED_EVENT);
		if ($approved === false && is_a($event, self::REJECTED_EVENT) === false) {
			return;
		}

		try {
			$this->publish(event: $event, approved: $approved);
		} catch (Throwable $e) {
			$this->logger->warning(
				'ApprovalDecisionActivityListener: the approval decision was not published to Activity; the decision itself stands',
				['exception' => $e->getMessage()]
			);
		}//end try
	}//end handle()

	/**
	 * Emit the Activity row of a decision on one of shillinq's chains.
	 *
	 * @param Event $event    The dispatched event.
	 * @param bool  $approved Whether the chain closed approved.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/bookkeeping-rekenkamer-audit-pack/spec.md#req-rap-006-shillinq-shall-integrate-with-nextcloud-activity-app-for-decision-lifecycle-events
	 */
	private function publish(Event $event, bool $approved): void {
		$sequence   = $event->getSequence();
		$objectType = (self::CHAINS[self::text(value: $sequence->getChainKey())] ?? '');
		$objectId   = self::text(value: $sequence->getAnchorObjectUuid());
		if ($objectType === '' || $objectId === '') {
			return;
		}

		if ($approved === true) {
			$this->publishApproved(event: $event, target: ['objectType' => $objectType, 'objectId' => $objectId]);
			return;
		}

		$this->publishRejected(event: $event, target: ['objectType' => $objectType, 'objectId' => $objectId]);
	}//end publish()

	/**
	 * Emit the Activity row of a rejected chain.
	 *
	 * @param Event                $event  The dispatched event.
	 * @param array<string, string> $target The object the chain belongs to: its `objectType` and `objectId`.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/bookkeeping-rekenkamer-audit-pack/spec.md#req-rap-006-shillinq-shall-integrate-with-nextcloud-activity-app-for-decision-lifecycle-events
	 */
	private function publishRejected(Event $event, array $target): void {
		$task = $event->getTask();
		$this->emitter->emitApprovalRejected(
			objectType: $target['objectType'],
			objectId: $target['objectId'],
			actorUid: self::text(value: $task->getCompletedBy()),
			details: ['reason' => self::text(value: $task->getComment())]
		);
	}//end publishRejected()

	/**
	 * Emit the Activity row of an approved chain.
	 *
	 * @param Event                $event  The dispatched event.
	 * @param array<string, string> $target The object the chain belongs to: its `objectType` and `objectId`.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/bookkeeping-rekenkamer-audit-pack/spec.md#req-rap-006-shillinq-shall-integrate-with-nextcloud-activity-app-for-decision-lifecycle-events
	 */
	private function publishApproved(Event $event, array $target): void {
		$this->emitter->emitApprovalApproved(
			objectType: $target['objectType'],
			objectId: $target['objectId'],
			actorUid: self::text(value: $event->getDecider())
		);
	}//end publishApproved()

	/**
	 * A trimmed string of a scalar, '' otherwise.
	 *
	 * @param mixed $value The value.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/bookkeeping-rekenkamer-audit-pack/spec.md#req-rap-006-shillinq-shall-integrate-with-nextcloud-activity-app-for-decision-lifecycle-events
	 */
	private static function text(mixed $value): string {
		if (is_scalar($value) === false) {
			return '';
		}

		return trim((string)$value);
	}//end text()
}//end class
