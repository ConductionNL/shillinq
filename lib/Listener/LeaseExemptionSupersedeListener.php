<?php

/**
 * Lease Exemption Supersede Listener
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * When a new lease exemption policy is saved, the policy that was in effect
 * before it gets `supersededBy` pointing at the new one (REQ-LE-005), so the
 * policy history reads as a chain. A policy that already names its
 * successor is left alone.
 *
 * Fail-soft: a failing lookup or save is logged and never undoes the new policy.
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
 * @spec openspec/specs/bookkeeping-lease-exemptions/spec.md#req-le-005-policy-changes-and-overrides-are-auditable
 */

declare(strict_types=1);

namespace OCA\Shillinq\Listener;

use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Event\ObjectCreatedEvent;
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
 * Links the earlier exemption policy to the one that supersedes it.
 *
 * @implements IEventListener<Event>
 *
 * @spec openspec/specs/bookkeeping-lease-exemptions/spec.md#req-le-005-policy-changes-and-overrides-are-auditable
 */
class LeaseExemptionSupersedeListener implements IEventListener {

	/**
	 * The schema this listener hears.
	 *
	 * @var string
	 */
	private const SCHEMA_SLUG = 'LeasePortfolioExemption';

	/**
	 * Construct the listener with DI dependencies.
	 *
	 * @param ListenerSchemaResolverInterface $schemaResolver Matches the entity's schema.
	 * @param LeaseExemptionClassifier        $classifier     Finds the superseded policy.
	 * @param ObjectServiceInterface          $objectService  Reads and saves the policies.
	 * @param IAppConfig                      $appConfig      Holds the register slug.
	 * @param LoggerInterface                 $logger         Logs a failure.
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
	 * Stamp `supersededBy` on the policy a new one supersedes.
	 *
	 * @param Event $event The dispatched event.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/bookkeeping-lease-exemptions/spec.md#req-le-005-policy-changes-and-overrides-are-auditable
	 */
	public function handle(Event $event): void {
		if (($event instanceof ObjectCreatedEvent) === false) {
			return;
		}

		$entity = $event->getObject();
		if (is_object($entity) === false || $this->schemaResolver->matchesSchema(entity: $entity, expectedSlug: self::SCHEMA_SLUG) === false) {
			return;
		}

		$policy = (array) ($entity->getObject() ?? []);
		$newId  = (string) ($entity->getUuid() ?? '');
		if ($newId === '' || trim((string) ($policy['administrationId'] ?? '')) === '') {
			return;
		}

		try {
			$this->stamp(policy: ['id' => $newId] + $policy);
		} catch (Throwable $e) {
			$this->logger->warning(
				'Shillinq: could not link the superseded lease exemption policy',
				['policy' => $newId, 'exception' => $e->getMessage()]
			);
		}
	}//end handle()

	/**
	 * Find the superseded policy and save it with `supersededBy` set, unless it already names a successor.
	 *
	 * @param array<string,mixed> $policy The new policy, with its id.
	 *
	 * @return void
	 */
	private function stamp(array $policy): void {
		$scoped   = $this->objectService
			->setRegister(RegisterSlug::fromConfig(config: $this->appConfig))
			->setSchema(self::SCHEMA_SLUG);
		$policies = array_values(
			array_filter(
				ObjectRows::all(rows: $scoped->findAll(['filters' => ['administrationId' => $policy['administrationId']]])),
				'is_array'
			)
		);

		$earlier = $this->classifier->supersededPolicy(policies: $policies, newPolicy: $policy);
		if ($earlier === null || trim((string) ($earlier['supersededBy'] ?? '')) !== '') {
			return;
		}

		$scoped->saveObject(array_merge($earlier, ['supersededBy' => $policy['id']]));
	}//end stamp()
}//end class
