<?php

/**
 * Submission Approval Listener
 *
 * Pre-save stamp and veto for the approval of a VatReturn or BcfClaim. When a
 * draft moves to `approved`, the server records who approved it, when, and
 * the amount approved; the submission guards compare that amount again. When
 * an approved one is reopened to `draft`, the server clears them. No client
 * write may set or change those three fields.
 *
 * @category Guard
 * @package  OCA\Shillinq\Guard
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/submission-approval-evidence/design.md#d2-the-server-writes-the-approval-fields
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Guard;

use OCA\OpenRegister\Event\ObjectCreatingEvent;
use OCA\OpenRegister\Event\ObjectUpdatingEvent;
use OCA\Shillinq\Kernel\Contracts\ListenerSchemaResolverInterface;
use OCA\Shillinq\Kernel\Contracts\VatPositionServiceInterface;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use OCP\IUserSession;
use Psr\Log\LoggerInterface;

/**
 * Stamps and protects the approval of a VatReturn or BcfClaim.
 *
 * @implements IEventListener<Event>
 *
 * @spec openspec/changes/submission-approval-evidence/design.md#d2-the-server-writes-the-approval-fields
 */
class SubmissionApprovalListener implements IEventListener {

	/**
	 * The schemas this listener serves, with the field that holds their amount.
	 */
	public const AMOUNT_FIELDS = [
		'VatReturn' => 'amount',
		'BcfClaim'  => 'totalClaimAmount',
	];

	/**
	 * The fields only the server writes.
	 */
	public const APPROVAL_FIELDS = ['approvedBy', 'approvedAt', 'approvedAmount'];

	public const MESSAGE_NO_COMPUTED_AMOUNT = 'This cannot be approved: the amount of the return could not be computed from the ledger.';

	public const MESSAGE_SERVER_ONLY = 'Who approved this, when and for which amount is recorded by the approval itself and cannot be written directly.';

	/**
	 * Construct the listener.
	 *
	 * @param ListenerSchemaResolverInterface $schemas The schema of an object.
	 * @param IUserSession                    $session The user who approves.
	 * @param LoggerInterface                 $logger  Logs a refused write.
	 * @param VatPositionServiceInterface       $returns Recomputes a VatReturn's amount from the ledger.
	 */
	public function __construct(
		private readonly ListenerSchemaResolverInterface $schemas,
		private readonly IUserSession $session,
		private readonly LoggerInterface $logger,
		private readonly VatPositionServiceInterface $returns,
	) {
	}//end __construct()

	/**
	 * Stamp the approval on draft to approved; refuse any other write to it.
	 *
	 * @param Event $event The pre-save event.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/submission-approval-evidence/design.md#d2-the-server-writes-the-approval-fields
	 */
	public function handle(Event $event): void {
		$isUpdate = ($event instanceof ObjectUpdatingEvent);
		if ($isUpdate === false && ($event instanceof ObjectCreatingEvent) === false) {
			return;
		}

		$written = $this->objectOf(event: $event, isUpdate: $isUpdate);
		$field   = $this->amountField(entity: $written);
		if ($field === null) {
			return;
		}

		$stored = $this->storedOf(event: $event, isUpdate: $isUpdate);
		$this->decide(event: $event, change: ['old' => $stored, 'new' => self::dataOf(entity: $written), 'field' => $field]);
	}//end handle()

	/**
	 * Stamp an approval, or refuse a direct write to the approval fields.
	 *
	 * @param ObjectCreatingEvent|ObjectUpdatingEvent                            $event  The event.
	 * @param array{old: array<string, mixed>, new: array<string, mixed>, field: string} $change The stored and written object, and the amount field.
	 *
	 * @return void
	 */
	private function decide(ObjectCreatingEvent|ObjectUpdatingEvent $event, array $change): void {
		$judged = $this->withLedgerAmount(change: $change);
		if ($judged === null) {
			$this->logger->warning('Shillinq: refused to approve a return whose amount cannot be computed');
			$this->refuse(event: $event, errors: ['message' => self::MESSAGE_NO_COMPUTED_AMOUNT]);
			return;
		}

		$change['new'] = $judged;
		$write = $this->serverWrite(change: $change);
		if ($write !== null && $event instanceof ObjectUpdatingEvent) {
			$event->setModifiedData(array_merge($event->getModifiedData(), $write));
			return;
		}

		$this->refuseDirectWrite(event: $event, change: $change);
	}//end decide()

	/**
	 * Refuse a write that changes the approval fields directly.
	 *
	 * @param ObjectCreatingEvent|ObjectUpdatingEvent                            $event  The event.
	 * @param array{old: array<string, mixed>, new: array<string, mixed>, field: string} $change The stored and written object, and the amount field.
	 *
	 * @return void
	 */
	private function refuseDirectWrite(ObjectCreatingEvent|ObjectUpdatingEvent $event, array $change): void {
		$changed = self::changedApproval(old: $change['old'], new: $change['new']);
		if ($changed === []) {
			return;
		}

		$this->logger->warning('Shillinq: refused a direct write to the approval of a submission', ['fields' => $changed]);
		$this->refuse(event: $event, errors: ['message' => self::MESSAGE_SERVER_ONLY, 'field' => $changed[0], 'fields' => $changed]);
	}//end refuseDirectWrite()

	/**
	 * Refuse the write: set the errors and stop the event.
	 *
	 * @param ObjectCreatingEvent|ObjectUpdatingEvent $event  The event.
	 * @param array<string, mixed>                    $errors What the caller is told.
	 *
	 * @return void
	 */
	private function refuse(ObjectCreatingEvent|ObjectUpdatingEvent $event, array $errors): void {
		$event->setErrors($errors);
		$event->stopPropagation();
	}//end refuse()

	/**
	 * The written object with a VatReturn's amount replaced by the one the ledger gives.
	 *
	 * Only an approval (draft to approved) of a VatReturn needs it, so the
	 * approval records what the books say, not what the client wrote (REQ-VBTW-006).
	 * Any other write passes unchanged.
	 *
	 * @param array{old: array<string, mixed>, new: array<string, mixed>, field: string} $change The stored and written object, and the amount field.
	 *
	 * @return array<string, mixed>|null The object to judge, or null when an approval's amount cannot be computed.
	 *
	 * @spec openspec/changes/vat-threshold-on-computed-amount/specs/bookkeeping-vat-btw-filing/spec.md
	 */
	private function withLedgerAmount(array $change): ?array {
		$written = $change['new'];
		$move    = ($change['old']['state'] ?? '').'>'.($written['state'] ?? '');
		if ($move !== 'draft>approved' || $change['field'] !== 'amount') {
			return $written;
		}

		$computed = $this->ledgerAmount(return: $written);

		if ($computed === null) {
			return null;
		}

		return array_merge($written, ['amount' => $computed]);
	}//end withLedgerAmount()

	/**
	 * The amount the ledger gives for a return, or null when it cannot be computed.
	 *
	 * @param array<string, mixed> $return The VatReturn as written.
	 *
	 * @return float|null The amount.
	 */
	private function ledgerAmount(array $return): ?float {
		try {
			return $this->returns->payableOf(return: $return);
		} catch (\Throwable $e) {
			$this->logger->error('Shillinq: the amount of a return could not be computed', ['exception' => $e->getMessage()]);
			return null;
		}
	}//end ledgerAmount()

	/**
	 * What the server writes for a state move: the stamp on draft to approved,
	 * cleared fields on approved to draft (reopening, so the next approval is
	 * recorded afresh), else nothing.
	 *
	 * @param array{old: array<string, mixed>, new: array<string, mixed>, field: string} $change The stored and written object, and the amount field.
	 *
	 * @return array<string, mixed>|null The fields to write, or null.
	 */
	private function serverWrite(array $change): ?array {
		$move = ($change['old']['state'] ?? '').'>'.($change['new']['state'] ?? '');
		if ($move === 'draft>approved') {
			return $this->stamp(amount: (float)($change['new'][$change['field']] ?? 0));
		}

		if ($move === 'approved>draft') {
			return array_fill_keys(self::APPROVAL_FIELDS, null);
		}

		return null;
	}//end serverWrite()

	/**
	 * The approval fields the server writes on approval.
	 *
	 * @param float $amount The amount approved.
	 *
	 * @return array{approvedBy: string, approvedAt: string, approvedAmount: float}
	 */
	private function stamp(float $amount): array {
		return [
			'approvedBy'     => ($this->session->getUser()?->getUID() ?? ''),
			'approvedAt'     => gmdate('Y-m-d\TH:i:s\Z'),
			'approvedAmount' => $amount,
		];
	}//end stamp()

	/**
	 * The object a pre-save event writes.
	 *
	 * @param ObjectCreatingEvent|ObjectUpdatingEvent $event    The event.
	 * @param bool                                    $isUpdate Whether it is an update.
	 *
	 * @return object|null The object.
	 */
	private function objectOf(ObjectCreatingEvent|ObjectUpdatingEvent $event, bool $isUpdate): ?object {
		if ($isUpdate === true) {
			return $event->getNewObject();
		}

		return $event->getObject();
	}//end objectOf()

	/**
	 * The object as stored before the write: empty for a new object.
	 *
	 * @param ObjectCreatingEvent|ObjectUpdatingEvent $event    The event.
	 * @param bool                                    $isUpdate Whether it is an update.
	 *
	 * @return array<string, mixed> Its data.
	 */
	private function storedOf(ObjectCreatingEvent|ObjectUpdatingEvent $event, bool $isUpdate): array {
		if ($isUpdate === false) {
			return [];
		}

		return self::dataOf(entity: $event->getOldObject());
	}//end storedOf()

	/**
	 * The amount field of a served schema, or null for any other object.
	 *
	 * @param object|null $entity The object.
	 *
	 * @return string|null The field.
	 */
	private function amountField(?object $entity): ?string {
		foreach (self::AMOUNT_FIELDS as $slug => $field) {
			if ($entity !== null && $this->schemas->matchesSchema(entity: $entity, expectedSlug: $slug) === true) {
				return $field;
			}
		}

		return null;
	}//end amountField()

	/**
	 * The approval fields whose value the write changes.
	 *
	 * @param array<string, mixed> $old The stored object.
	 * @param array<string, mixed> $new The object as written.
	 *
	 * @return list<string> The changed fields.
	 *
	 * @spec openspec/changes/submission-approval-evidence/design.md#d2-the-server-writes-the-approval-fields
	 */
	public static function changedApproval(array $old, array $new): array {
		return array_values(
			array_filter(
				self::APPROVAL_FIELDS,
				static fn (string $name): bool => self::same(left: ($new[$name] ?? null), right: ($old[$name] ?? null)) === false
			)
		);
	}//end changedApproval()

	/**
	 * Whether two stored values are the same, a number read back as an integer included.
	 *
	 * @param mixed $left  One value.
	 * @param mixed $right The other.
	 *
	 * @return bool True when they are the same.
	 */
	private static function same(mixed $left, mixed $right): bool {
		if (is_numeric($left) === true && is_numeric($right) === true) {
			return (float)$left === (float)$right;
		}

		return $left === $right;
	}//end same()

	/**
	 * The data an object carries, empty for anything without it.
	 *
	 * @param object|null $entity The object.
	 *
	 * @return array<string, mixed> Its data.
	 */
	private static function dataOf(?object $entity): array {
		$data = null;
		if ($entity !== null && method_exists($entity, 'getObject') === true) {
			$data = $entity->getObject();
		}

		return (array)($data ?? []);
	}//end dataOf()
}//end class
