<?php

/**
 * Shillinq ImportBatchEntries
 *
 * Reads an import batch and the booking entries its post wrote, for the reconciliation (task 7.2b). Read-only.
 *
 * @category Service
 * @package  OCA\Shillinq\Service\Import
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/ledger-booking-types/tasks.md#task-7
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Service\Import;

use DomainException;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\Shillinq\Service\RegisterLocation;
use OCA\Shillinq\Util\ObjectIdentifier;

/**
 * An import batch by id, and the journal entries listed in its `postingRefs.bookingJournalIds`.
 *
 * It only reads: nothing is saved, posted or removed.
 *
 * @spec openspec/changes/ledger-booking-types/specs/bookkeeping-journal-entries/spec.md
 */
class ImportBatchEntries {

	/**
	 * Constructor.
	 *
	 * @param ObjectServiceInterface $objectService    Reads the register.
	 * @param RegisterLocation       $registerLocation The register's slug.
	 */
	public function __construct(
		private readonly ObjectServiceInterface $objectService,
		private readonly RegisterLocation $registerLocation,
	) {
	}//end __construct()

	/**
	 * The batch with this id.
	 *
	 * @param string $batchId The batch id.
	 *
	 * @return array<string,mixed>
	 *
	 * @throws DomainException When no batch has that id.
	 *
	 * @spec openspec/changes/ledger-booking-types/tasks.md#task-7
	 */
	public function batch(string $batchId): array {
		$batch = ObjectIdentifier::findOneStrict(scoped: $this->scoped(schema: 'ImportBatch'), id: $batchId);
		if ($batch === null) {
			throw new DomainException(message: sprintf('No import batch has the id %s.', $batchId));
		}

		return $batch;
	}//end batch()

	/**
	 * The booking entries the batch's post wrote that still exist, in posting order.
	 *
	 * @param array<string,mixed> $batch The batch.
	 *
	 * @return list<array<string,mixed>>
	 *
	 * @spec openspec/changes/ledger-booking-types/tasks.md#task-7
	 */
	public function bookingEntries(array $batch): array {
		$scoped  = $this->scoped(schema: 'JournalEntry');
		$entries = [];
		foreach ((array) ($batch['postingRefs']['bookingJournalIds'] ?? []) as $id) {
			$entries[] = ObjectIdentifier::findOneStrict(scoped: $scoped, id: (string) $id);
		}

		return array_values(array: array_filter(array: $entries));
	}//end bookingEntries()

	/**
	 * The object service scoped to one schema of the register.
	 *
	 * @param string $schema The schema.
	 *
	 * @return ObjectServiceInterface
	 */
	private function scoped(string $schema): ObjectServiceInterface {
		return $this->objectService->setRegister($this->registerLocation->getRegisterSlug())->setSchema($schema);
	}//end scoped()
}//end class
