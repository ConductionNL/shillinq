<?php

/**
 * Submission Approval Listener
 *
 * Pre-save stamp and veto for the approval of a VatReturn or BcfClaim. When a
 * draft moves to `approved`, the server records who approved it, when, and
 * the amount approved; the submission guards compare that amount again. No
 * client write may set or change those three fields.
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

	public const MESSAGE_SERVER_ONLY = 'Who approved this, when and for which amount is recorded by the approval itself and cannot be written directly.';

	/**
	 * Construct the listener.
	 *
	 * @param ListenerSchemaResolverInterface $schemaResolver Tells which schema an object has.
	 * @param IUserSession                    $userSession    The user who approves.
	 * @param LoggerInterface                 $logger         Logs a refused write.
	 */
	public function __construct(
		private readonly ListenerSchemaResolverInterface $schemaResolver,
		private readonly IUserSession $userSession,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Handle a pre-save event.
	 *
	 * @param Event $event The event.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/submission-approval-evidence/design.md#d2-the-server-writes-the-approval-fields
	 */
	public function handle(Event $event): void {
		if ($event instanceof ObjectCreatingEvent === true) {
			$this->handleCreate(event: $event);
			return;
		}

		if ($event instanceof ObjectUpdatingEvent === true) {
			$this->handleUpdate(event: $event);
		}
	}//end handle()

	/**
	 * A new object carries no approval.
	 *
	 * @param ObjectCreatingEvent $event The event.
	 *
	 * @return void
	 */
	private function handleCreate(ObjectCreatingEvent $event): void {
		$entity = $event->getObject();
		if ($this->amountField(entity: $entity) === null) {
			return;
		}

		$changed = self::changedApproval(old: [], new: $this->data(entity: $entity));
		if ($changed !== []) {
			$this->refuse(event: $event, fields: $changed);
		}
	}//end handleCreate()

	/**
	 * Stamp the approval on draft to approved; refuse any other write to it.
	 *
	 * @param ObjectUpdatingEvent $event The event.
	 *
	 * @return void
	 */
	private function handleUpdate(ObjectUpdatingEvent $event): void {
		$entity = $event->getNewObject();
		$field  = $this->amountField(entity: $entity);
		if ($field === null) {
			return;
		}

		$new = $this->data(entity: $entity);
		$old = $this->data(entity: $event->getOldObject());
		if (($old['state'] ?? '') === 'draft' && ($new['state'] ?? '') === 'approved') {
			$event->setModifiedData(
				[
					'approvedBy'     => ($this->userSession->getUser()?->getUID() ?? ''),
					'approvedAt'     => gmdate('Y-m-d\TH:i:s\Z'),
					'approvedAmount' => (float)($new[$field] ?? 0),
				]
			);
			return;
		}

		$changed = self::changedApproval(old: $old, new: $new);
		if ($changed !== []) {
			$this->refuse(event: $event, fields: $changed);
		}
	}//end handleUpdate()

	/**
	 * The amount field of a served schema, or null for any other object.
	 *
	 * @param object|null $entity The object.
	 *
	 * @return string|null The field.
	 */
	private function amountField(?object $entity): ?string {
		if ($entity === null) {
			return null;
		}

		foreach (self::AMOUNT_FIELDS as $slug => $field) {
			if ($this->schemaResolver->matchesSchema(entity: $entity, expectedSlug: $slug) === true) {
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
		$changed = [];
		foreach (self::APPROVAL_FIELDS as $name) {
			if (self::same(left: ($new[$name] ?? null), right: ($old[$name] ?? null)) === false) {
				$changed[] = $name;
			}
		}

		return $changed;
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
	 * Refuse the write.
	 *
	 * @param ObjectCreatingEvent|ObjectUpdatingEvent $event  The event.
	 * @param list<string>                            $fields The fields written.
	 *
	 * @return void
	 */
	private function refuse(ObjectCreatingEvent|ObjectUpdatingEvent $event, array $fields): void {
		$this->logger->warning(
			'Shillinq: refused a direct write to the approval of a submission',
			['fields' => $fields]
		);

		$event->setErrors(
			[
				'message' => self::MESSAGE_SERVER_ONLY,
				'field'   => ($fields[0] ?? null),
				'fields'  => $fields,
			]
		);
		$event->stopPropagation();
	}//end refuse()

	/**
	 * The data of an object.
	 *
	 * @param object|null $entity The object.
	 *
	 * @return array<string, mixed> Its data, empty when it has none.
	 */
	private function data(?object $entity): array {
		if ($entity === null || method_exists($entity, 'getObject') === false) {
			return [];
		}

		$data = $entity->getObject();
		if (is_array($data) === false) {
			return [];
		}

		return $data;
	}//end data()
}//end class
