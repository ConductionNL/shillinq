<?php

/**
 * Lease Exemption Classification Listener
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Applies the portfolio exemption policy to a lease when it is created
 * (REQ-LE-001 to REQ-LE-003): the classification, its rationale and the
 * policy applied are written onto the new LeaseContract before it is saved.
 * An operator override with a rationale is kept as it is.
 *
 * Fail-soft: a failing policy lookup is logged and the lease is saved with
 * the classification the operator gave.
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
 * @spec openspec/specs/bookkeeping-lease-exemptions/spec.md
 */

declare(strict_types=1);

namespace OCA\Shillinq\Listener;

use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Event\ObjectCreatingEvent;
use OCA\Shillinq\Kernel\Contracts\ListenerSchemaResolverInterface;
use OCA\Shillinq\Service\LeaseExemptionClassifier;
use OCA\Shillinq\Support\RegisterSlug;
use OCA\Shillinq\Util\ObjectRows;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use OCP\IAppConfig;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Classifies a new LeaseContract from the exemption policy in effect at its commencement.
 *
 * @implements IEventListener<Event>
 *
 * @spec openspec/specs/bookkeeping-lease-exemptions/spec.md
 */
class LeaseExemptionClassificationListener implements IEventListener {

	/**
	 * The schema this listener classifies.
	 *
	 * @var string
	 */
	private const SCHEMA_SLUG = 'LeaseContract';

	/**
	 * Construct the listener with DI dependencies.
	 *
	 * @param ListenerSchemaResolverInterface $schemaResolver Matches the entity's schema.
	 * @param LeaseExemptionClassifier        $classifier     Derives the classification.
	 * @param ObjectServiceInterface          $objectService  Reads the administration's policies.
	 * @param IAppConfig                      $appConfig      Holds the register slug.
	 * @param LoggerInterface                 $logger         Logs a failing lookup.
	 */
	public function __construct(
		private readonly ListenerSchemaResolverInterface $schemaResolver,
		private readonly LeaseExemptionClassifier $classifier,
		private readonly ObjectServiceInterface $objectService,
		private readonly IAppConfig $appConfig,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Classify a LeaseContract that is being created.
	 *
	 * @param Event $event The dispatched event.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/bookkeeping-lease-exemptions/spec.md
	 */
	public function handle(Event $event): void {
		$result = $this->classification(event: $event);
		if ($result !== null && ($event instanceof ObjectCreatingEvent) === true) {
			// Merge, never replace: another listener may already have modified the data.
			$event->setModifiedData(array_merge((array) $event->getModifiedData(), $result));
		}
	}//end handle()

	/**
	 * The classification fields a creating LeaseContract gets from its administration's policies.
	 *
	 * @param Event $event The dispatched event.
	 *
	 * @return array<string,mixed>|null Null when the event is not a new lease or its policies cannot be read.
	 *
	 * @spec openspec/specs/bookkeeping-lease-exemptions/spec.md
	 */
	private function classification(Event $event): ?array {
		$lease    = $this->leaseOf(event: $event);
		$policies = null;
		if ($lease !== null) {
			$policies = $this->policies(administrationId: trim((string) ($lease['administrationId'] ?? '')));
		}

		if ($lease === null || $policies === null) {
			return null;
		}

		$result = $this->classifier->classify(lease: $lease, policies: $policies);
		unset($result['overridden']);

		return $result;
	}//end classification()

	/**
	 * The lease a creating event carries, or null when the event is not about a LeaseContract.
	 *
	 * @param Event $event The dispatched event.
	 *
	 * @return array<string,mixed>|null
	 *
	 * @spec openspec/specs/bookkeeping-lease-exemptions/spec.md
	 */
	private function leaseOf(Event $event): ?array {
		if (($event instanceof ObjectCreatingEvent) === false) {
			return null;
		}

		$entity = $event->getObject();
		if (is_object($entity) === false || $this->schemaResolver->matchesSchema(entity: $entity, expectedSlug: self::SCHEMA_SLUG) === false) {
			return null;
		}

		// The object's own data, then what an earlier listener changed.
		return array_merge((array) ($entity->getObject() ?? []), (array) $event->getModifiedData());
	}//end leaseOf()

	/**
	 * The administration's exemption policies, or null when they cannot be read.
	 *
	 * @param string $administrationId The lease's administration.
	 *
	 * @return array<int,array<string,mixed>>|null
	 *
	 * @spec openspec/specs/bookkeeping-lease-exemptions/spec.md
	 */
	private function policies(string $administrationId): ?array {
		if ($administrationId === '') {
			return null;
		}

		try {
			return array_values(array_filter($this->rows(administrationId: $administrationId), 'is_array'));
		} catch (Throwable $e) {
			$this->logger->warning(
				'Shillinq: could not read the lease exemption policies; the lease keeps its own classification',
				['administrationId' => $administrationId, 'exception' => $e->getMessage()]
			);
			return null;
		}
	}//end policies()

	/**
	 * The administration's stored exemption policies.
	 *
	 * @param string $administrationId The lease's administration.
	 *
	 * @return array<int,mixed>
	 *
	 * @spec openspec/specs/bookkeeping-lease-exemptions/spec.md
	 */
	private function rows(string $administrationId): array {
		$found = $this->objectService
			->setRegister(RegisterSlug::fromConfig(config: $this->appConfig))
			->setSchema('LeasePortfolioExemption')
			->findAll(['filters' => ['administrationId' => $administrationId]]);

		return ObjectRows::all(rows: $found);
	}//end rows()
}//end class
