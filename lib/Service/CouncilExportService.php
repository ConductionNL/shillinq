<?php

/**
 * Shillinq Council Export Service
 *
 * The ledenraadpleging export of the rekenkamer audit pack: the posted GL
 * transactions of one period for council members (raadsleden), with what may
 * name a person taken out. Free-text descriptions become a stable SHA-256 hash
 * (the same text always gives the same hash, so repeated postings stay
 * recognisable) and sub-ledger references become [REDACTED]; numbers,
 * account codes, dates and the totals per account stay as they are.
 *
 * @category Service
 * @package  OCA\Shillinq\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/bookkeeping-rekenkamer-audit-pack/spec.md#requirement-council-members-get-the-posted-transactions-of-a-period-without-personal-details-req-rek-003
 */

declare(strict_types=1);

namespace OCA\Shillinq\Service;

use OCA\Shillinq\Kernel\Contracts\CouncilExportServiceInterface;
use OCA\Shillinq\Service\Relation\RelationRecords;

/**
 * Builds the redacted period export for council members.
 *
 * @category Service
 * @package  OCA\Shillinq\Service
 * @author   Conduction b.v. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://github.com/ConductionNL/shillinq
 *
 * @spec openspec/specs/bookkeeping-rekenkamer-audit-pack/spec.md#requirement-council-members-get-the-posted-transactions-of-a-period-without-personal-details-req-rek-003
 */
class CouncilExportService implements CouncilExportServiceInterface {

	/**
	 * What a redacted reference reads.
	 */
	public const PLACEHOLDER = '[REDACTED]';

	/**
	 * The line fields council members see as they are.
	 */
	private const LINE_FIELDS = [
		'lineNumber',
		'accountNumber',
		'side',
		'amount',
		'currency',
		'subLedgerType',
		'costCenterCode',
		'costCarrierCode',
		'projectCode',
	];

	/**
	 * Constructor.
	 *
	 * @param RelationRecords $records Administration-scoped reads of the transactions and lines.
	 *
	 * @spec openspec/specs/bookkeeping-rekenkamer-audit-pack/spec.md#requirement-council-members-get-the-posted-transactions-of-a-period-without-personal-details-req-rek-003
	 */
	public function __construct(
		private readonly RelationRecords $records,
	) {
	}//end __construct()

	/**
	 * The posted GL transactions of one period with their personal details redacted.
	 *
	 * @param string $administrationId The administration.
	 * @param string $periodId         The fiscal period.
	 *
	 * @return array<string, mixed> administrationId, periodId, transactions, accountTotals.
	 *
	 * @spec openspec/specs/bookkeeping-rekenkamer-audit-pack/spec.md#requirement-council-members-get-the-posted-transactions-of-a-period-without-personal-details-req-rek-003
	 */
	public function export(string $administrationId, string $periodId): array {
		$transactions = $this->records->rows(
			schema: 'GLTransaction',
			administrationId: $administrationId,
			filters: ['periodId' => $periodId, 'state' => 'posted']
		);
		$lines        = $this->records->rows(
			schema: 'GLLine',
			administrationId: $administrationId,
			filters: ['periodId' => $periodId]
		);

		return ['administrationId' => $administrationId, 'periodId' => $periodId] + self::redact(transactions: $transactions, lines: $lines);
	}//end export()

	/**
	 * The redacted transactions, each with its lines, and the totals per account.
	 *
	 * A line counts only when its transaction is one of the posted ones given.
	 *
	 * @param array<int, array<string, mixed>> $transactions The posted transactions.
	 * @param array<int, array<string, mixed>> $lines        The lines of the period.
	 *
	 * @return array{transactions: array<int, array<string, mixed>>, accountTotals: array<int, array<string, mixed>>}
	 *
	 * @spec openspec/specs/bookkeeping-rekenkamer-audit-pack/spec.md#requirement-council-members-get-the-posted-transactions-of-a-period-without-personal-details-req-rek-003
	 */
	public static function redact(array $transactions, array $lines): array {
		$linesByTransaction = [];
		foreach ($lines as $line) {
			$linesByTransaction[(string) ($line['transactionId'] ?? '')][] = $line;
		}

		$out    = [];
		$totals = [];
		foreach ($transactions as $transaction) {
			$id       = (string) ($transaction['id'] ?? '');
			$ownLines = $linesByTransaction[$id] ?? [];
			usort($ownLines, static fn (array $a, array $b): int => ((int) ($a['lineNumber'] ?? 0)) <=> ((int) ($b['lineNumber'] ?? 0)));

			$redactedLines = [];
			foreach ($ownLines as $line) {
				$redactedLines[] = self::redactLine(line: $line);
				$totals          = self::addToTotals(totals: $totals, line: $line);
			}

			$out[] = [
				'id'                => $id,
				'transactionNumber' => $transaction['transactionNumber'] ?? null,
				'postingDate'       => $transaction['postingDate'] ?? null,
				'currency'          => $transaction['currency'] ?? null,
				'description'       => self::hashText(text: $transaction['description'] ?? null),
				'sourceReference'   => self::placeholder(value: $transaction['sourceReference'] ?? null),
				'lines'             => $redactedLines,
			];
		}

		ksort($totals, SORT_STRING);

		return ['transactions' => $out, 'accountTotals' => array_values($totals)];
	}//end redact()

	/**
	 * One line with its description hashed and its sub-ledger reference replaced.
	 *
	 * @param array<string, mixed> $line The line.
	 *
	 * @return array<string, mixed> The redacted line.
	 *
	 * @spec openspec/specs/bookkeeping-rekenkamer-audit-pack/spec.md#requirement-council-members-get-the-posted-transactions-of-a-period-without-personal-details-req-rek-003
	 */
	private static function redactLine(array $line): array {
		$kept = [];
		foreach (self::LINE_FIELDS as $field) {
			$kept[$field] = $line[$field] ?? null;
		}

		$kept['description']  = self::hashText(text: $line['description'] ?? null);
		$kept['subLedgerRef'] = self::placeholder(value: $line['subLedgerRef'] ?? null);

		return $kept;
	}//end redactLine()

	/**
	 * The totals with one line added to its account's debit or credit.
	 *
	 * @param array<string, array<string, mixed>> $totals The totals so far, keyed by account number.
	 * @param array<string, mixed>                $line   The line.
	 *
	 * @return array<string, array<string, mixed>> The totals.
	 *
	 * @spec openspec/specs/bookkeeping-rekenkamer-audit-pack/spec.md#requirement-council-members-get-the-posted-transactions-of-a-period-without-personal-details-req-rek-003
	 */
	private static function addToTotals(array $totals, array $line): array {
		$account = (string) ($line['accountNumber'] ?? '');
		$side    = 'debit';
		if (($line['side'] ?? '') === 'credit') {
			$side = 'credit';
		}

		$totals[$account] ??= ['accountNumber' => $account, 'debit' => 0.0, 'credit' => 0.0];
		$totals[$account][$side] = round($totals[$account][$side] + (float) ($line['amount'] ?? 0), 2);

		return $totals;
	}//end addToTotals()

	/**
	 * A stable hash of a free text, null for an empty one.
	 *
	 * @param mixed $text The text.
	 *
	 * @return string|null `sha256:<hex>`, or null.
	 *
	 * @spec openspec/specs/bookkeeping-rekenkamer-audit-pack/spec.md#requirement-council-members-get-the-posted-transactions-of-a-period-without-personal-details-req-rek-003
	 */
	private static function hashText(mixed $text): ?string {
		if (is_string($text) === false || trim($text) === '') {
			return null;
		}

		return 'sha256:' . hash('sha256', $text);
	}//end hashText()

	/**
	 * The placeholder for a reference that is set, null for an empty one.
	 *
	 * @param mixed $value The reference.
	 *
	 * @return string|null The placeholder, or null.
	 *
	 * @spec openspec/specs/bookkeeping-rekenkamer-audit-pack/spec.md#requirement-council-members-get-the-posted-transactions-of-a-period-without-personal-details-req-rek-003
	 */
	private static function placeholder(mixed $value): ?string {
		if ($value === null || $value === '') {
			return null;
		}

		return self::PLACEHOLDER;
	}//end placeholder()
}//end class
