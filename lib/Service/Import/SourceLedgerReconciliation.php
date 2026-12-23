<?php

/**
 * Shillinq SourceLedgerReconciliation
 *
 * Per ledger and per year, the balance derived from an import's posted booking entries against the source's own balance (task 7.2b). Read-only.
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

use OCA\Shillinq\Service\Ledger\Booking\LedgerYearReconciliation;
use OCA\Shillinq\Service\Ledger\Booking\PostedBookingLines;
use OCA\Shillinq\Service\Ledger\Booking\SourceBalances;

/**
 * Feeds LedgerYearReconciliation from one posted import batch.
 *
 * The derived side is the lines of the booking entries the batch posted. The
 * source side is the source's balance per year, read through integriq (GET
 * only) and keyed by ledger identity with the batch's own ledgers. A
 * difference is explained by a finding that names its ledger: the batch's
 * findings, the source's, and the balance-code findings.
 *
 * @SuppressWarnings(PHPMD.StaticAccess) PostedBookingLines and SourceBalances are pure value builders.
 *
 * @spec openspec/changes/ledger-booking-types/specs/bookkeeping-journal-entries/spec.md
 */
class SourceLedgerReconciliation {

	/**
	 * Constructor.
	 *
	 * @param ImportBatchEntries     $batches The batch and its posted entries.
	 * @param AccountingSourceReader $source  The source's balances.
	 */
	public function __construct(
		private readonly ImportBatchEntries $batches,
		private readonly AccountingSourceReader $source,
	) {
	}//end __construct()

	/**
	 * The explained table, whether it is proven, and every finding it read.
	 *
	 * @param array{batchId:string,connection:string} $request The batch and the source connection.
	 *
	 * @return array{rows:list<array<string,mixed>>,proven:bool,findings:list<array<string,mixed>>}
	 *
	 * @spec openspec/changes/ledger-booking-types/specs/bookkeeping-journal-entries/spec.md
	 */
	public function run(array $request): array {
		$batch  = $this->batches->batch(batchId: $request['batchId']);
		$lines  = PostedBookingLines::fromEntries(entries: $this->batches->bookingEntries(batch: $batch));
		$read   = ['connection' => $request['connection'], 'years' => PostedBookingLines::years(lines: $lines)];
		$source = $this->sourceRows(batch: $batch, read: $read);
		$found  = array_merge(array_values(array: (array) ($batch['findings'] ?? [])), $source['findings']);
		$ledger = new LedgerYearReconciliation();
		$rows   = $ledger->explain(rows: $ledger->table(lines: $lines, source: $source['source']), findings: $found);

		return ['rows' => $rows, 'proven' => $ledger->proven(rows: $rows), 'findings' => $found];
	}//end run()

	/**
	 * The source's balances of every year, keyed by ledger identity, with the findings of the reads.
	 *
	 * @param array<string,mixed>                          $batch The batch, whose staged ledgers carry code and sourceRef.
	 * @param array{connection:string,years:list<string>} $read  The connection and the years to read.
	 *
	 * @return array{source:list<array<string,mixed>>,findings:list<array<string,mixed>>}
	 */
	private function sourceRows(array $batch, array $read): array {
		$ledgers = array_values(array: (array) ($batch['stagingPayload']['ledgerAccounts'] ?? []));
		$result  = ['source' => [], 'findings' => []];
		foreach ($read['years'] as $year) {
			$period = ['sourceConnection' => $read['connection'], 'periodFrom' => $year.'-01-01', 'periodTo' => $year.'-12-31'];
			$answer = $this->source->readBalances(period: $period);
			$keyed  = SourceBalances::fromAnswer(ledgers: $ledgers, period: ['year' => $year, 'balances' => $answer['balances'], 'items' => $answer['items']]);
			array_push($result['source'], ...$keyed['source']);
			array_push($result['findings'], ...$answer['findings'], ...$keyed['findings']);
		}

		return $result;
	}//end sourceRows()
}//end class
