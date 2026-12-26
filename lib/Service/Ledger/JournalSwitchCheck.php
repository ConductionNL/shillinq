<?php

/**
 * Shillinq JournalSwitchCheck
 *
 * Reads an administration's open journal entries and lists the lines a type 7 booking would refuse (task 8.6b1).
 *
 * @category Service
 * @package  OCA\Shillinq\Service\Ledger
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/ledger-booking-types/tasks.md#task-8
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Service\Ledger;

use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\Shillinq\Service\Ledger\Booking\AccountLedgers;
use OCA\Shillinq\Service\Ledger\Booking\BookingConfiguration;
use OCA\Shillinq\Service\Ledger\Booking\UnbookableEntryLines;
use OCA\Shillinq\Service\RegisterLocation;

/**
 * The read-only check before the JournalEntry post declarations switch to the journal path.
 *
 * Draft and pending entries are the ones a switched-on `post` or `postDirect` would book. It writes nothing.
 *
 * @spec openspec/changes/ledger-booking-types/specs/bookkeeping-journal-entries/spec.md
 */
class JournalSwitchCheck {

	/**
	 * The most objects read per schema.
	 *
	 * @var integer
	 */
	private const LIMIT = 100000;

	/**
	 * Constructor.
	 *
	 * @param ObjectServiceInterface $objectService    The object service.
	 * @param RegisterLocation       $registerLocation The register.
	 */
	public function __construct(
		private readonly ObjectServiceInterface $objectService,
		private readonly RegisterLocation $registerLocation,
	) {
	}//end __construct()

	/**
	 * The lines of the administration's draft and pending entries that the journal would refuse.
	 *
	 * @param string $administrationId The administration.
	 *
	 * @return list<array{id:string,journalNumber:string,accountNumber:string,reason:string}>
	 *
	 * @spec openspec/changes/ledger-booking-types/tasks.md#task-8
	 */
	public function run(string $administrationId): array {
		$register = new BookingConfiguration(objectService: $this->objectService, register: $this->registerLocation->getRegisterSlug());
		$scope    = ['filters' => ['administrationId' => $administrationId], 'limit' => self::LIMIT];
		$open     = static fn (array $entry): bool => in_array(($entry['state'] ?? ''), ['draft', 'pending'], true);
		$entries  = array_values(array_filter($register->rows(schema: 'JournalEntry', query: $scope), $open));
		$ledgers  = new AccountLedgers(accounts: $register->rows(schema: 'Account', query: $scope));

		return (new UnbookableEntryLines(ledgers: $ledgers))->inEntries(entries: $entries);
	}//end run()
}//end class
