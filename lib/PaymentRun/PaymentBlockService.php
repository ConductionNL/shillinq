<?php

/**
 * Payment Block Service
 *
 * Sets and releases the payment block of a supplier invoice (APTransaction)
 * or a supplier (Payee). Who may do it is who may write the record under
 * OpenRegister's own access rules (a bookkeeper, REQ-BPR-003/004), within the
 * record's administration, always with a reason. The actor and time of both
 * are stored on the record.
 * PaymentBlockLockListener refuses any other write of these fields.
 *
 * @category PaymentRun
 * @package  OCA\Shillinq\PaymentRun
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/payment-control-guards/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\PaymentRun;

use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\Shillinq\Service\AdministrationContextService;
use OCA\Shillinq\Service\PaymentActionAuthorizer;
use OCA\Shillinq\Util\ObjectIdentifier;
use OCP\AppFramework\Db\DoesNotExistException;

/**
 * Blocks and releases payment of one invoice or supplier.
 *
 * @spec openspec/specs/payment-control-guards/spec.md
 */
class PaymentBlockService {

	private const REGISTER = 'shillinq';

	/**
	 * The schemas a payment block can be set on.
	 */
	public const SCHEMAS = ['APTransaction', 'Payee'];

	/**
	 * The fields only this service writes.
	 */
	public const FIELDS = [
		'paymentBlocked',
		'paymentBlockReason',
		'paymentBlockedBy',
		'paymentBlockedAt',
		'paymentBlockReleaseReason',
		'paymentReleasedBy',
		'paymentReleasedAt',
	];

	/**
	 * Construct the service.
	 *
	 * @param ObjectServiceInterface       $objectService  OpenRegister objects.
	 * @param AdministrationContextService $administrations The caller's administrations.
	 * @param PaymentActionAuthorizer      $authorizer     Names the calling user.
	 * @param PaymentBlockWriteScope       $scope          Opens the block fields to this service's write.
	 */
	public function __construct(
		private readonly ObjectServiceInterface $objectService,
		private readonly AdministrationContextService $administrations,
		private readonly PaymentActionAuthorizer $authorizer,
		private readonly PaymentBlockWriteScope $scope,
	) {
	}//end __construct()

	/**
	 * Block or release payment of one record.
	 *
	 * @param string $schema  APTransaction or Payee.
	 * @param string $id      The record's id.
	 * @param bool   $blocked True to block, false to release.
	 * @param string $reason  Why; required both ways.
	 *
	 * @return array{status: int, object?: array<string,mixed>, error?: string}
	 *
	 * @spec openspec/specs/payment-control-guards/spec.md
	 */
	public function setBlock(string $schema, string $id, bool $blocked, string $reason): array {
		$refusal = $this->requestRefusal(request: ['schema' => $schema, 'id' => $id, 'reason' => $reason]);
		if ($refusal !== null) {
			return $refusal;
		}

		$entity = $this->accessibleEntity(schema: $schema, id: $id);
		if ($entity === null) {
			return ['status' => 404, 'error' => 'not-found'];
		}

		$record = $entity->getObject();
		if (($record['paymentBlocked'] ?? false) === $blocked) {
			return $this->conflict(blocked: $blocked);
		}

		$stamp = $this->stamp(blocked: $blocked, who: ['actor' => $this->authorizer->callerId(), 'reason' => trim($reason)]);
		$saved = $this->save(entity: $entity, change: ['schema' => $schema, 'id' => $id, 'record' => array_merge($record, $stamp)]);

		return ['status' => 200, 'object' => $saved->getObject()];
	}//end setBlock()

	/**
	 * Why a request cannot be served before the record is read: an unknown target, no caller, or no reason.
	 *
	 * @param array<string,string> $request The `schema`, the record `id` and the `reason`.
	 *
	 * @return array{status: int, error: string}|null
	 */
	private function requestRefusal(array $request): ?array {
		return ($this->targetRefusal(request: $request) ?? $this->callerRefusal() ?? $this->reasonRefusal(reason: $request['reason']));
	}//end requestRefusal()

	/**
	 * The refusal for an unknown schema or a missing record id.
	 *
	 * @param array<string,string> $request The `schema` and the record `id`.
	 *
	 * @return array{status: int, error: string}|null
	 */
	private function targetRefusal(array $request): ?array {
		if (in_array($request['schema'], self::SCHEMAS, true) === false || trim($request['id']) === '') {
			return ['status' => 404, 'error' => 'not-found'];
		}

		return null;
	}//end targetRefusal()

	/**
	 * The refusal for a request without a signed-in caller.
	 *
	 * @return array{status: int, error: string}|null
	 */
	private function callerRefusal(): ?array {
		if ($this->authorizer->callerId() === '') {
			return ['status' => 401, 'error' => 'not-logged-in'];
		}

		return null;
	}//end callerRefusal()

	/**
	 * The refusal for a request without a reason.
	 *
	 * @param string $reason The reason given.
	 *
	 * @return array{status: int, error: string}|null
	 */
	private function reasonRefusal(string $reason): ?array {
		if (trim($reason) === '') {
			return ['status' => 400, 'error' => 'reason-required'];
		}

		return null;
	}//end reasonRefusal()

	/**
	 * The record's entity when it exists and the caller can access its administration.
	 *
	 * @param string $schema APTransaction or Payee.
	 * @param string $id     The record's id.
	 *
	 * @return object|null
	 */
	private function accessibleEntity(string $schema, string $id): ?object {
		$entity = $this->findEntity(schema: $schema, id: $id);
		if (is_object($entity) === false) {
			return null;
		}

		if ($this->administrations->canAccess(administrationId: (string)($entity->getObject()['administrationId'] ?? '')) === false) {
			return null;
		}

		return $entity;
	}//end accessibleEntity()

	/**
	 * The record's entity, or null when it does not exist.
	 *
	 * @param string $schema APTransaction or Payee.
	 * @param string $id     The record's id.
	 *
	 * @return object|null
	 */
	private function findEntity(string $schema, string $id): ?object {
		try {
			return ObjectIdentifier::findScoped(
				scoped: $this->objectService->setRegister(self::REGISTER)->setSchema($schema),
				id: $id
			);
		} catch (DoesNotExistException $miss) {
			return null;
		}
	}//end findEntity()

	/**
	 * The refusal for a record that is already in the requested state.
	 *
	 * @param bool $blocked True when a block was asked for.
	 *
	 * @return array{status: int, error: string}
	 */
	private function conflict(bool $blocked): array {
		if ($blocked === true) {
			return ['status' => 409, 'error' => 'already-blocked'];
		}

		return ['status' => 409, 'error' => 'not-blocked'];
	}//end conflict()

	/**
	 * The fields a block or a release writes.
	 *
	 * @param bool                 $blocked True to block, false to release.
	 * @param array<string,string> $who     The `actor` and the `reason`.
	 *
	 * @return array<string,mixed>
	 */
	private function stamp(bool $blocked, array $who): array {
		if ($blocked === true) {
			return $this->blockFields(actor: $who['actor'], reason: $who['reason']);
		}

		return $this->releaseFields(actor: $who['actor'], reason: $who['reason']);
	}//end stamp()

	/**
	 * Save the changed record inside the block write scope.
	 *
	 * @param object               $entity The record's entity.
	 * @param array<string,mixed>  $change The `schema`, the `id` and the new `record`.
	 *
	 * @return object The saved entity.
	 */
	private function save(object $entity, array $change): object {
		return $this->scope->run(
			fn () => $this->objectService->saveObject(
				object: $change['record'],
				options: new ObjectSaveOptions(
					target: new ObjectFindTarget(register: self::REGISTER, schema: $change['schema']),
					uuid: ($entity->getUuid() ?? $change['id'])
				),
				_rbac: true,
				_multitenancy: true
			)
		);
	}//end save()

	/**
	 * The fields a block writes; it clears the last release.
	 *
	 * @param string $actor  Who blocks.
	 * @param string $reason Why.
	 *
	 * @return array<string,mixed>
	 */
	private function blockFields(string $actor, string $reason): array {
		return [
			'paymentBlocked' => true,
			'paymentBlockReason' => $reason,
			'paymentBlockedBy' => $actor,
			'paymentBlockedAt' => gmdate('Y-m-d\TH:i:s\Z'),
			'paymentBlockReleaseReason' => null,
			'paymentReleasedBy' => null,
			'paymentReleasedAt' => null,
		];

	}//end blockFields()

	/**
	 * The fields a release writes; the block reason stays on the record.
	 *
	 * @param string $actor  Who releases.
	 * @param string $reason Why.
	 *
	 * @return array<string,mixed>
	 */
	private function releaseFields(string $actor, string $reason): array {
		return [
			'paymentBlocked' => false,
			'paymentBlockReleaseReason' => $reason,
			'paymentReleasedBy' => $actor,
			'paymentReleasedAt' => gmdate('Y-m-d\TH:i:s\Z'),
		];

	}//end releaseFields()
}//end class
