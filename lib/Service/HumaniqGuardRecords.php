<?php

/**
 * Humaniq guard records
 *
 * @category Service
 * @package  OCA\Shillinq\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://shillinq.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/hours-to-humaniq/tasks.md#4-repoint-each-consumer-statutory-ones-last
 */

declare(strict_types=1);

namespace OCA\Shillinq\Service;

/**
 * Maps humaniq hour entries to the records the urencriterium guard reads.
 *
 * Shared by the cutover comparison and the record source, so the count that was
 * proven equal before the cutover is the count the guard reads after it.
 *
 * @spec openspec/changes/hours-to-humaniq/tasks.md#4-repoint-each-consumer-statutory-ones-last
 */
class HumaniqGuardRecords {

	/**
	 * The category the guard leaves out.
	 *
	 * @var string
	 */
	private const EXCLUDED = 'excluded';

	/**
	 * The humaniq approval state of an hour that does not count.
	 *
	 * @var string
	 */
	private const REJECTED = 'rejected';

	/**
	 * Humaniq entries as the records the guard reads.
	 *
	 * @param array<int|string, array<string, mixed>> $entries The humaniq entries, as HumaniqHoursReader normalises them.
	 *
	 * @return list<array{personId: string, workDate: string, hours: float, category: string}>
	 *
	 * @spec openspec/changes/hours-to-humaniq/tasks.md#4-repoint-each-consumer-statutory-ones-last
	 */
	public function fromEntries(array $entries): array {
		return array_map(fn (array $entry): array => $this->recordOf(entry: $entry), array_values($entries));
	}//end fromEntries()

	/**
	 * One humaniq entry as the record the guard reads.
	 *
	 * @param array<string, mixed> $entry The normalised humaniq entry.
	 *
	 * @return array{personId: string, workDate: string, hours: float, category: string}
	 *
	 * @spec openspec/changes/hours-to-humaniq/tasks.md#4-repoint-each-consumer-statutory-ones-last
	 */
	private function recordOf(array $entry): array {
		$hours = ($entry['hours'] ?? null);
		$counts = (is_float($hours) === true || is_int($hours) === true) && ($entry['approvalState'] ?? '') !== self::REJECTED;

		return [
			'personId' => $this->accountOf(entry: $entry),
			'workDate' => substr((string)($entry['date'] ?? ''), 0, 10),
			'hours' => (float)$hours,
			'category' => $this->categoryOf(counts: $counts),
		];
	}//end recordOf()

	/**
	 * The category of an hour: excluded when it does not count, empty otherwise.
	 *
	 * @param bool $counts Whether the hour counts.
	 *
	 * @return string
	 */
	private function categoryOf(bool $counts): string {
		if ($counts === false) {
			return self::EXCLUDED;
		}

		return '';
	}//end categoryOf()

	/**
	 * The person of a humaniq entry as UrenRegistratie names them: their Nextcloud account.
	 *
	 * An entry without an account keeps its employee uuid, so it shows up as its own person.
	 *
	 * @param array<string, mixed> $entry The normalised humaniq entry.
	 *
	 * @return string
	 *
	 * @spec openspec/changes/hours-to-humaniq/tasks.md#4-repoint-each-consumer-statutory-ones-last
	 */
	private function accountOf(array $entry): string {
		$account = trim((string)($entry['userId'] ?? ''));
		if ($account !== '') {
			return $account;
		}

		return (string)($entry['personId'] ?? '');
	}//end accountOf()
}//end class
