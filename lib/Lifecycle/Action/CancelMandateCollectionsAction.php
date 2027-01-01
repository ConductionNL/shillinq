<?php

/**
 * Cancel Mandate Collections Action
 *
 * Cancelling a mandate cancels its future scheduled collections (REQ-SDD-008).
 *
 * @category Lifecycle
 * @package  OCA\Shillinq\Lifecycle\Action
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/bookkeeping-sepa-direct-debit/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Lifecycle\Action;

use DateTimeImmutable;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Lifecycle\LifecycleActionContext;
use OCA\OpenRegister\Lifecycle\LifecycleActionInterface;
use OCA\Shillinq\Service\RegisterLocation;
use OCA\Shillinq\Util\ObjectIdentifier;

/**
 * Cancels the scheduled collections of a mandate that are still to be collected.
 *
 * @spec openspec/specs/bookkeeping-sepa-direct-debit/spec.md
 */
class CancelMandateCollectionsAction implements LifecycleActionInterface {

	/**
	 * The most collections read for one mandate.
	 *
	 * @var int
	 */
	private const READ_LIMIT = 5000;

	/**
	 * Constructor.
	 *
	 * @param ObjectServiceInterface $objectService    OpenRegister's object service.
	 * @param RegisterLocation       $registerLocation Where the register lives.
	 */
	public function __construct(
		private readonly ObjectServiceInterface $objectService,
		private readonly RegisterLocation $registerLocation,
	) {
	}//end __construct()

	/**
	 * Cancel the mandate's future scheduled collections and return the mandate unchanged.
	 *
	 * @param LifecycleActionContext $context The transition; its objectData is the mandate after the transition.
	 *
	 * @return array<string,mixed> The mandate, unchanged.
	 *
	 * @spec openspec/specs/bookkeeping-sepa-direct-debit/spec.md
	 */
	public function execute(LifecycleActionContext $context): array {
		$mandate = $context->objectData;
		$mandateId = (string)($mandate['id'] ?? '');
		if ($mandateId === '') {
			return $mandate;
		}

		$scoped = $this->scoped();
		foreach ($this->futureScheduled(scoped: $scoped, mandateId: $mandateId) as $collection) {
			$collection['status'] = 'cancelled';
			$scoped->saveObject(object: $collection);
		}

		return $mandate;

	}//end execute()

	/**
	 * The object service scoped to the collections.
	 *
	 * @return ObjectServiceInterface
	 */
	private function scoped(): ObjectServiceInterface {
		return $this->objectService->setRegister($this->registerLocation->getRegisterSlug())->setSchema('DirectDebitCollection');

	}//end scoped()

	/**
	 * The mandate's scheduled collections dated today or later.
	 *
	 * @param ObjectServiceInterface $scoped    The object service scoped to the collections.
	 * @param string                 $mandateId The mandate id.
	 *
	 * @return list<array<string, mixed>>
	 */
	private function futureScheduled(ObjectServiceInterface $scoped, string $mandateId): array {
		$today = (new DateTimeImmutable())->format('Y-m-d');
		$rows = $scoped->findAll(['filters' => ['mandateId' => $mandateId, 'status' => 'scheduled'], 'limit' => self::READ_LIMIT]);
		$future = [];
		foreach ($rows as $row) {
			$collection = ObjectIdentifier::recordWithId(candidate: $row);
			if ($collection !== null && self::isFuture(collection: $collection, today: $today) === true) {
				$future[] = $collection;
			}
		}

		return $future;

	}//end futureScheduled()

	/**
	 * Whether the collection is scheduled and dated today or later.
	 *
	 * @param array<string, mixed> $collection The collection.
	 * @param string               $today      Today as Y-m-d.
	 *
	 * @return bool
	 */
	private static function isFuture(array $collection, string $today): bool {
		$due = substr((string)($collection['requestedCollectionDate'] ?? ''), 0, 10);

		return (string)($collection['status'] ?? '') === 'scheduled' && $due >= $today;

	}//end isFuture()
}//end class
