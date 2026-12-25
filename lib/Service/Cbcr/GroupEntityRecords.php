<?php

/**
 * Shillinq group entity records
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Reads the records the CbC and minimum tax actions act on (group entities,
 * CbC reports, GloBE information returns, jurisdiction computations) from
 * the configured register, and answers whether the caller may use an
 * entity's books (ADR-005, REQ-MA-001).
 *
 * @category Service
 * @package  OCA\Shillinq\Service\Cbcr
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/tax-cbcr-and-pillar2-returns/tasks.md#task-6.1
 */

declare(strict_types=1);

namespace OCA\Shillinq\Service\Cbcr;

use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\Shillinq\Kernel\AppIdentity;
use OCA\Shillinq\Kernel\Contracts\AdministrationContextServiceInterface;
use OCA\Shillinq\Util\ObjectIdentifier;
use OCP\IAppConfig;
use Throwable;

/**
 * Group entity and return lookups for the CbC and minimum tax actions.
 *
 * @spec openspec/changes/tax-cbcr-and-pillar2-returns/tasks.md#task-6.1
 */
class GroupEntityRecords {
	/**
	 * Constructor.
	 *
	 * @param ObjectServiceInterface                $objects   OpenRegister's object service.
	 * @param AdministrationContextServiceInterface $context   Which administrations the caller may use.
	 * @param IAppConfig                            $appConfig Names the register.
	 */
	public function __construct(
		private readonly ObjectServiceInterface $objects,
		private readonly AdministrationContextServiceInterface $context,
		private readonly IAppConfig $appConfig,
	) {
	}//end __construct()

	/**
	 * Whether the caller is a member of the entity's administration.
	 *
	 * @param array<string,mixed> $entity The entity.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/tax-cbcr-and-pillar2-returns/tasks.md#task-6.1
	 */
	public function canAccessBooks(array $entity): bool {
		$administrationId = trim((string)($entity['administrationId'] ?? ''));

		return $administrationId !== '' && $this->context->canAccess(administrationId: $administrationId) === true;
	}//end canAccessBooks()

	/**
	 * The ultimate parent of an entity, the entity itself when it names none.
	 *
	 * @param array<string,mixed> $entity The entity.
	 *
	 * @return array<string,mixed>
	 *
	 * @spec openspec/changes/tax-cbcr-and-pillar2-returns/tasks.md#task-6.1
	 */
	public function upeOf(array $entity): array {
		$upeId = trim((string)($entity['ultimateParentEntity'] ?? ''));
		if ($upeId === '' || $upeId === (string)($entity['id'] ?? '')) {
			return $entity;
		}

		return ($this->entityFor(id: $upeId) ?? []);
	}//end upeOf()

	/**
	 * The entities of a group.
	 *
	 * @param string $upeId The ultimate parent.
	 *
	 * @return array<int,array<string,mixed>>
	 *
	 * @spec openspec/changes/tax-cbcr-and-pillar2-returns/tasks.md#task-6.1
	 */
	public function groupEntities(string $upeId): array {
		$members = [];
		foreach ($this->objects->setRegister($this->register())->setSchema('GroupEntityRegistry')->findAll(['limit' => 10000]) as $row) {
			$entity = ObjectIdentifier::recordWithId(candidate: $row);
			if ($entity !== null && ((string)($entity['id'] ?? '') === $upeId || (string)($entity['ultimateParentEntity'] ?? '') === $upeId)) {
				$members[] = $entity;
			}
		}

		return $members;
	}//end groupEntities()

	/**
	 * A group entity by id, null when absent.
	 *
	 * @param string $id The id.
	 *
	 * @return array<string,mixed>|null
	 *
	 * @spec openspec/changes/tax-cbcr-and-pillar2-returns/tasks.md#task-6.1
	 */
	public function entityFor(string $id): ?array {
		return $this->record(schema: 'GroupEntityRegistry', id: $id);
	}//end entityFor()

	/**
	 * A record by id, null when absent or unreadable.
	 *
	 * @param string $schema The schema.
	 * @param string $id     The id.
	 *
	 * @return array<string,mixed>|null
	 *
	 * @spec openspec/changes/tax-cbcr-and-pillar2-returns/tasks.md#task-6.1
	 */
	public function record(string $schema, string $id): ?array {
		if (preg_match('/^[A-Za-z0-9_.\-]{1,64}$/', $id) !== 1) {
			return null;
		}

		try {
			return ObjectIdentifier::findOne(scoped: $this->objects->setRegister($this->register())->setSchema($schema), id: $id);
		} catch (Throwable) {
			return null;
		}
	}//end record()

	/**
	 * The register slug.
	 *
	 * @return string
	 */
	private function register(): string {
		$register = $this->appConfig->getValueString(AppIdentity::APP_ID, 'register', 'shillinq');
		if ($register === '') {
			return 'shillinq';
		}

		return $register;
	}//end register()
}//end class
