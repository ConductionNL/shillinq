<?php

/**
 * BBV Allocation Validation Listener
 *
 * Enforces on the save path the three BBV rules the waterschappen variant
 * declared under `x-openregister-validation`, a key OpenRegister never reads:
 * a BBV programme code is unique per administration and fiscal year, a budget
 * mapping points at an account of its administration, and the allocations of
 * one account in one fiscal year add up to at most 100% (with 0.1% rounding
 * room). These rules compare a record with its siblings, which OpenRegister's
 * per-document `x-openregister-validations` conditions cannot express, so they
 * run here, whatever client writes the record.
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
 * @spec openspec/changes/archive/2026-11-17-enforced-schema-authorization/tasks.md#task-2.7
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Listener;

use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Event\ObjectCreatingEvent;
use OCA\OpenRegister\Event\ObjectUpdatingEvent;
use OCA\Shillinq\Kernel\Contracts\ListenerSchemaResolverInterface;
use OCA\Shillinq\Kernel\Contracts\RegisterLocationInterface;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Refuses duplicate programme codes, unknown accounts and over-allocation.
 *
 * @template-implements IEventListener<Event>
 *
 * @spec openspec/changes/archive/2026-11-17-enforced-schema-authorization/tasks.md#task-2.7
 */
class BbvAllocationValidationListener implements IEventListener {

	/**
	 * Most an account may be allocated in one year, in percent, with rounding room.
	 *
	 * @var float
	 */
	public const MAX_ALLOCATION = 100.1;

	/**
	 * Refusal for a duplicate programme code.
	 *
	 * @var string
	 */
	public const MESSAGE_DUPLICATE_CODE = 'A BBV programme with this code already exists for the selected fiscal year. '
		. 'Programme codes are unique per administration and fiscal year.';

	/**
	 * Refusal for an unknown ledger account.
	 *
	 * @var string
	 */
	public const MESSAGE_UNKNOWN_ACCOUNT = 'The ledger account does not exist in the chart of accounts of this administration.';

	/**
	 * Refusal for an over-allocated account.
	 *
	 * @var string
	 */
	public const MESSAGE_OVER_ALLOCATED = 'The allocations of this ledger account in this fiscal year would add up to more than 100%. '
		. 'Lower one of them first.';

	/**
	 * Refusal when the siblings could not be read.
	 *
	 * @var string
	 */
	public const MESSAGE_UNCHECKED = 'The BBV rules could not be checked, so the save is refused. Try again.';

	/**
	 * Construct the listener.
	 *
	 * @param ListenerSchemaResolverInterface $schemaResolver  Matches the BBV schemas in shillinq's register.
	 * @param ObjectServiceInterface $objectService   Reads the sibling records.
	 * @param RegisterLocationInterface        $registerLocation Where the register lives (slug + OpenRegister availability).
	 * @param LoggerInterface        $logger          Logger.
	 */
	public function __construct(
		private readonly ListenerSchemaResolverInterface $schemaResolver,
		private readonly ObjectServiceInterface $objectService,
		private readonly RegisterLocationInterface $registerLocation,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Check a BBV programme or budget mapping before it is saved.
	 *
	 * @param Event $event The pre-save event.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-17-enforced-schema-authorization/tasks.md#task-2.7
	 */
	public function handle(Event $event): void {
		$entity = $this->writtenEntity(event: $event);

		if ($entity === null) {
			return;
		}

		$error = $this->refusalFor(entity: $entity);

		if ($error !== null) {
			$event->setErrors(['message' => $error]);
			$event->stopPropagation();
		}
	}//end handle()

	/**
	 * The object being created or updated, or null for another event.
	 *
	 * @param Event $event The event.
	 *
	 * @return mixed
	 *
	 * @spec openspec/changes/archive/2026-11-17-enforced-schema-authorization/tasks.md#task-2.7
	 */
	private function writtenEntity(Event $event): mixed {
		$entity = null;
		if ($event instanceof ObjectCreatingEvent === true) {
			$entity = $event->getObject();
		}

		if ($event instanceof ObjectUpdatingEvent === true) {
			$entity = $event->getNewObject();
		}

		return $entity;
	}//end writtenEntity()

	/**
	 * Why a programme or mapping write is refused, or null; a failed sibling lookup refuses.
	 *
	 * @param mixed $entity The object being written.
	 *
	 * @return string|null
	 *
	 * @spec openspec/changes/archive/2026-11-17-enforced-schema-authorization/tasks.md#task-2.7
	 */
	private function refusalFor(mixed $entity): string|null {
		$data = $entity->getObject();
		$self = (string)($entity->getUuid() ?? ($data['id'] ?? ''));
		try {
			$error = null;
			if ($this->schemaResolver->matchesSchema(entity: $entity, expectedSlug: 'BBVProgramme') === true) {
				$error = $this->programmeRefusal(data: $data, self: $self);
			} elseif ($this->schemaResolver->matchesSchema(entity: $entity, expectedSlug: 'BudgetBBVMapping') === true) {
				$error = $this->mappingRefusal(data: $data, self: $self);
			}
		} catch (Throwable $e) {
			$this->logger->error('BbvAllocationValidationListener: sibling lookup failed; refusing', ['exception' => $e->getMessage()]);
			$error = self::MESSAGE_UNCHECKED;
		}

		return $error;
	}//end refusalFor()

	/**
	 * Why a programme may not be saved, or null.
	 *
	 * @param array<string, mixed> $data The programme as it would be saved.
	 * @param string               $self Its id, empty on create.
	 *
	 * @return string|null
	 */
	private function programmeRefusal(array $data, string $self): ?string {
		$code = trim((string)($data['programmeCode'] ?? ''));
		if ($code === '') {
			return null;
		}

		$siblings = $this->others(
			schema: 'BBVProgramme',
			filters: [
				'administrationId' => (string)($data['administrationId'] ?? ''),
				'fiscalYear' => ($data['fiscalYear'] ?? null),
				'programmeCode' => $code,
			],
			self: $self
		);
		if ($siblings !== []) {
			return self::MESSAGE_DUPLICATE_CODE;
		}

		return null;
	}//end programmeRefusal()

	/**
	 * Why a budget mapping may not be saved, or null.
	 *
	 * @param array<string, mixed> $data The mapping as it would be saved.
	 * @param string               $self Its id, empty on create.
	 *
	 * @return string|null
	 */
	private function mappingRefusal(array $data, string $self): ?string {
		if (trim((string)($data['glAccountNumber'] ?? '')) === '') {
			return null;
		}

		if ($this->mappedAccountExists(data: $data) === false) {
			return self::MESSAGE_UNKNOWN_ACCOUNT;
		}

		if ($this->allocatedTotal(data: $data, self: $self) > self::MAX_ALLOCATION) {
			return self::MESSAGE_OVER_ALLOCATED;
		}

		return null;
	}//end mappingRefusal()

	/**
	 * Whether the mapping's GL account exists in its administration.
	 *
	 * @param array<string, mixed> $data The mapping as it would be saved.
	 *
	 * @return bool
	 */
	private function mappedAccountExists(array $data): bool {
		$accounts = $this->others(
			schema: 'Account',
			filters: [
				'administrationId' => (string)($data['administrationId'] ?? ''),
				'accountNumber' => trim((string)($data['glAccountNumber'] ?? '')),
			],
			self: ''
		);
		return $accounts !== [];
	}//end mappedAccountExists()

	/**
	 * The mapping's allocation plus that of every other mapping of the same
	 * account and fiscal year in its administration.
	 *
	 * @param array<string, mixed> $data The mapping as it would be saved.
	 * @param string               $self Its id, empty on create.
	 *
	 * @return float
	 */
	private function allocatedTotal(array $data, string $self): float {
		$total = (float)($data['allocationPercentage'] ?? 0);
		$siblings = $this->others(
			schema: 'BudgetBBVMapping',
			filters: [
				'administrationId' => (string)($data['administrationId'] ?? ''),
				'glAccountNumber' => trim((string)($data['glAccountNumber'] ?? '')),
				'fiscalYear' => ($data['fiscalYear'] ?? null),
			],
			self: $self
		);
		foreach ($siblings as $sibling) {
			$total += (float)($sibling['allocationPercentage'] ?? 0);
		}

		return $total;
	}//end allocatedTotal()

	/**
	 * The rows matching the filters, except the record itself.
	 *
	 * Read with RBAC and multitenancy off: the rule is about every sibling, not
	 * only those the caller may read.
	 *
	 * @param string               $schema  Schema slug.
	 * @param array<string, mixed> $filters Equality filters.
	 * @param string               $self    Id to leave out.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function others(string $schema, array $filters, string $self): array {
		$rows = $this->objectService
			->setRegister($this->registerLocation->getRegisterSlug())
			->setSchema($schema)
			->findAll(
				['filters' => array_filter($filters, static fn ($v): bool => $v !== null && $v !== ''), 'limit' => 1000],
				false,
				false
			);

		$result = [];
		foreach ((array)$rows as $row) {
			if (is_object($row) === true && method_exists($row, 'jsonSerialize') === true) {
				$row = $row->jsonSerialize();
			}

			if (is_array($row) === false) {
				continue;
			}

			$id = (string)($row['id'] ?? ($row['@self']['id'] ?? ''));
			if ($self !== '' && $id === $self) {
				continue;
			}

			$result[] = $row;
		}

		return $result;
	}//end others()
}//end class
