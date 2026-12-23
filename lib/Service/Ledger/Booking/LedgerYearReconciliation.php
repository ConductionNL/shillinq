<?php

/**
 * Shillinq LedgerYearReconciliation
 *
 * Compares derived ledger balances with a source's own, per ledger and per year (REQ-LBT-006).
 *
 * @category Service
 * @package  OCA\Shillinq\Service\Ledger\Booking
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

namespace OCA\Shillinq\Service\Ledger\Booking;

/**
 * Read-only: it sums journal lines and compares, it writes nothing.
 *
 * A balance is the year's movement in cents, debit positive, keyed by ledger identity.
 * A row whose difference is not zero is proven only when a finding names its ledger.
 *
 * @spec openspec/changes/ledger-booking-types/specs/bookkeeping-journal-entries/spec.md
 */
final class LedgerYearReconciliation {

	/**
	 * The table of derived against source balances, one row per ledger and year either side has.
	 *
	 * @param array<int,array{ledgerId:string,date:string,side:string,amount:int}> $lines  Journal lines.
	 * @param array<int,array{ledgerId:string,year:int|string,balance:int}>        $source The source's balances.
	 *
	 * @return list<array{ledgerId:string,year:string,derived:int,source:int,difference:int,explainedBy:list<string>}>
	 *
	 * @spec openspec/changes/ledger-booking-types/specs/bookkeeping-journal-entries/spec.md
	 */
	public function table(array $lines, array $source): array {
		$derived = self::derived(lines: $lines);
		$given   = self::given(source: $source);
		$rows    = [];
		foreach (array_keys(array: ($derived + $given)) as $key) {
			$rows[] = self::row(key: (string) $key, pair: [($derived[$key] ?? 0), ($given[$key] ?? 0)]);
		}

		usort(
			$rows,
			static fn (array $one, array $two): int => [$one['ledgerId'], $one['year']] <=> [$two['ledgerId'], $two['year']]
		);
		return $rows;
	}//end table()

	/**
	 * The rows with the codes of the findings that name each row's ledger.
	 *
	 * @param list<array<string,mixed>>      $rows     The table.
	 * @param array<int,array<string,mixed>> $findings Findings; context.ledgerId or context.ledgers name ledgers.
	 *
	 * @return list<array<string,mixed>>
	 *
	 * @spec openspec/changes/ledger-booking-types/specs/bookkeeping-journal-entries/spec.md
	 */
	public function explain(array $rows, array $findings): array {
		$codes = self::codesByLedger(findings: $findings);

		return array_map(
			static fn (array $row): array => array_merge($row, ['explainedBy' => ($codes[$row['ledgerId']] ?? [])]),
			$rows
		);
	}//end explain()

	/**
	 * Whether every difference is zero or explained by a finding.
	 *
	 * @param list<array<string,mixed>> $rows The explained table.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/ledger-booking-types/specs/bookkeeping-journal-entries/spec.md
	 */
	public function proven(array $rows): bool {
		foreach ($rows as $row) {
			if ($row['difference'] !== 0 && $row['explainedBy'] === []) {
				return false;
			}
		}

		return true;
	}//end proven()

	/**
	 * The derived movement per ledger and year: debit adds, credit subtracts.
	 *
	 * @param array<int,array<string,mixed>> $lines Journal lines.
	 *
	 * @return array<string,int> Keyed "ledgerId|year".
	 */
	private static function derived(array $lines): array {
		$sums = [];
		foreach ($lines as $line) {
			$key        = (string) $line['ledgerId'].'|'.substr(string: (string) $line['date'], offset: 0, length: 4);
			$signed     = (int) $line['amount'];
			if ($line['side'] !== JournalBalance::DEBIT) {
				$signed = -$signed;
			}

			$sums[$key] = (($sums[$key] ?? 0) + $signed);
		}

		return $sums;
	}//end derived()

	/**
	 * The source's balances keyed like the derived ones.
	 *
	 * @param array<int,array<string,mixed>> $source The source's balances.
	 *
	 * @return array<string,int> Keyed "ledgerId|year".
	 */
	private static function given(array $source): array {
		$given = [];
		foreach ($source as $balance) {
			$key         = (string) $balance['ledgerId'].'|'.(string) $balance['year'];
			$given[$key] = (($given[$key] ?? 0) + (int) $balance['balance']);
		}

		return $given;
	}//end given()

	/**
	 * One row of the table.
	 *
	 * @param string           $key  "ledgerId|year".
	 * @param array{0:int,1:int} $pair Derived and source balance.
	 *
	 * @return array<string,mixed>
	 */
	private static function row(string $key, array $pair): array {
		[$ledgerId, $year] = explode(separator: '|', string: $key, limit: 2);

		return [
			'ledgerId'    => $ledgerId,
			'year'        => $year,
			'derived'     => $pair[0],
			'source'      => $pair[1],
			'difference'  => ($pair[0] - $pair[1]),
			'explainedBy' => [],
		];
	}//end row()

	/**
	 * The finding codes per ledger identity.
	 *
	 * @param array<int,array<string,mixed>> $findings Findings.
	 *
	 * @return array<string,list<string>>
	 */
	private static function codesByLedger(array $findings): array {
		$codes = [];
		foreach ($findings as $finding) {
			foreach (self::ledgersOf(finding: $finding) as $ledgerId) {
				$codes[$ledgerId][] = (string) $finding['code'];
			}
		}

		return array_map(
			callback: static fn (array $list): array => array_values(array: array_unique(array: $list)),
			array: $codes
		);
	}//end codesByLedger()

	/**
	 * The ledgers a finding names.
	 *
	 * @param array<string,mixed> $finding One finding.
	 *
	 * @return list<string>
	 */
	private static function ledgersOf(array $finding): array {
		$context = (array) ($finding['context'] ?? []);
		$ledgers = (array) ($context['ledgers'] ?? []);
		if (isset($context['ledgerId']) === true) {
			$ledgers[] = $context['ledgerId'];
		}

		return array_map(callback: 'strval', array: $ledgers);
	}//end ledgersOf()
}//end class
