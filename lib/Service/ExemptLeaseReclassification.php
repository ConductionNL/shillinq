<?php

/**
 * Exempt Lease Reclassification
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The pure part of reclassifying a short-term-exempt lease whose term is
 * extended past 12 months (REQ-LE-007): whether the extension ends the
 * exemption, and the journal entries that reverse the exempt expense
 * already booked. Opening the right-of-use asset and liability is left to
 * the recognition service.
 *
 * @category Service
 * @package  OCA\Shillinq\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/bookkeeping-lease-exemptions/spec.md#req-le-007-exempt-leases-do-not-have-fixed-asset-records-or-payment-schedules
 */

declare(strict_types=1);

namespace OCA\Shillinq\Service;

/**
 * Decides and reverses the exempt postings of an extended short-term lease.
 *
 * @spec openspec/specs/bookkeeping-lease-exemptions/spec.md#req-le-007-exempt-leases-do-not-have-fixed-asset-records-or-payment-schedules
 */
class ExemptLeaseReclassification {

	/**
	 * The longest term, in months, a short-term lease may have (IFRS 16.5).
	 *
	 * @var integer
	 */
	private const SHORT_TERM_MAX_MONTHS = 12;

	/**
	 * Whether extending a lease to a new total term ends its short-term exemption.
	 *
	 * @param array<string,mixed> $lease        The LeaseContract before the extension.
	 * @param int                 $newTermMonths The total term after the extension, in months.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/bookkeeping-lease-exemptions/spec.md#req-le-007-exempt-leases-do-not-have-fixed-asset-records-or-payment-schedules
	 */
	public function endsExemption(array $lease, int $newTermMonths): bool {
		return ($lease['classification'] ?? '') === LeaseExemptionClassifier::SHORT_TERM_EXEMPT
			&& $newTermMonths > self::SHORT_TERM_MAX_MONTHS;
	}//end endsExemption()

	/**
	 * The journal entries that reverse booked exempt-expense entries, dated on the reclassification date.
	 *
	 * @param list<array<string,mixed>> $journals The lease's booked exempt-expense entries.
	 * @param string                    $date     The reclassification date, as Y-m-d.
	 *
	 * @return list<array<string,mixed>>
	 *
	 * @spec openspec/specs/bookkeeping-lease-exemptions/spec.md#req-le-007-exempt-leases-do-not-have-fixed-asset-records-or-payment-schedules
	 */
	public function reversals(array $journals, string $date): array {
		return array_map(fn (array $journal): array => $this->reversal(journal: $journal, date: $date), $journals);
	}//end reversals()

	/**
	 * The reversal of one journal entry: every line on the opposite side.
	 *
	 * @param array<string,mixed> $journal The booked entry.
	 * @param string              $date    The reversal date.
	 *
	 * @return array<string,mixed>
	 *
	 * @spec openspec/specs/bookkeeping-lease-exemptions/spec.md#req-le-007-exempt-leases-do-not-have-fixed-asset-records-or-payment-schedules
	 */
	private function reversal(array $journal, string $date): array {
		$text = 'Reversal: '.(string) ($journal['description'] ?? '');

		return [
			'journalNumber' => 'REV-'.(string) ($journal['journalNumber'] ?? ''),
			'entryDate'     => $date,
			'description'   => $text,
			'lines'         => array_map(fn (mixed $line): array => $this->reversedLine(line: (array) $line, text: $text), (array) ($journal['lines'] ?? [])),
		] + $journal;
	}//end reversal()

	/**
	 * A journal line on the opposite side, with the reversal's description.
	 *
	 * @param array<string,mixed> $line The booked line.
	 * @param string              $text The reversal's description.
	 *
	 * @return array<string,mixed>
	 *
	 * @spec openspec/specs/bookkeeping-lease-exemptions/spec.md#req-le-007-exempt-leases-do-not-have-fixed-asset-records-or-payment-schedules
	 */
	private function reversedLine(array $line, string $text): array {
		$side = 'debit';
		if (($line['side'] ?? '') === 'debit') {
			$side = 'credit';
		}


		return ['side' => $side, 'description' => $text] + $line;
	}//end reversedLine()
}//end class
