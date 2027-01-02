<?php

/**
 * The posted ledger lines behind one cash flow figure.
 *
 * @category Reporting
 * @package  OCA\Shillinq\Reporting
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/cash-flow-statement-template/specs/bookkeeping-financial-statements/spec.md#requirement-the-cash-flow-statement-is-a-report-template-on-the-engine-req-rcf-005
 *
 * SPDX-FileCopyrightText: 2027 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Reporting;

use JsonSerializable;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\Shillinq\Kernel\Exception\StatementRefusedException;
use OCA\Shillinq\Service\RegisterLocation;
use Throwable;

/**
 * Lists the ledger lines a cash flow row adds up from: the drill-down of the statement
 * the report engine renders. A row's `linesKey` (scope, first and last day) names the
 * lines; the lines add up to the row's figure.
 *
 * @spec openspec/changes/cash-flow-statement-template/specs/bookkeeping-financial-statements/spec.md#requirement-the-cash-flow-statement-is-a-report-template-on-the-engine-req-rcf-005
 */
class CashFlowLines {

	/**
	 * Rows read per page.
	 */
	private const PAGE_SIZE = 500;

	/**
	 * The lines key scope of the result row: every profit and loss line.
	 *
	 * @var string
	 */
	public const SCOPE_RESULT = 'result';

	/**
	 * The lines key scope of the depreciation row: the credits on accumulated depreciation accounts.
	 *
	 * @var string
	 */
	public const SCOPE_DEPRECIATION = 'depreciation';

	/**
	 * A lines key: scope, first and last date, joined by a tilde.
	 *
	 * @var string
	 */
	private const LINES_KEY = '/^([A-Za-z0-9._-]{1,64})~(\d{4}-\d{2}-\d{2})~(\d{4}-\d{2}-\d{2})$/';

	/**
	 * Constructor.
	 *
	 * @param StatementCalculator    $statements       The posted-line figures.
	 * @param ObjectServiceInterface $objectService    OpenRegister object service, for the fixed assets.
	 * @param RegisterLocation       $registerLocation Where the register lives.
	 */
	public function __construct(
		private readonly StatementCalculator $statements,
		private readonly ObjectServiceInterface $objectService,
		private readonly RegisterLocation $registerLocation,
	) {
	}//end __construct()

	/**
	 * The posted ledger lines behind one cash flow figure, from its lines key.
	 *
	 * The lines add up to the figure: an account row lists that account's
	 * lines (without the depreciation credits on an accumulated depreciation
	 * account, which the depreciation row carries), the result row every
	 * profit and loss line, the depreciation row those credits.
	 *
	 * @param string $administrationId The administration, already checked for access.
	 * @param string $key              A row's `linesKey`: scope~from~to.
	 *
	 * @return array<string, mixed> scope, from, to, lines and total.
	 *
	 * @throws StatementRefusedException When the key is malformed or its range is.
	 *
	 * @spec openspec/changes/archive/2026-11-24-reporting-cash-flow-statement/tasks.md#task-3.1
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) StatementPeriods is pure period arithmetic; it holds no state.
	 */
	public function lines(string $administrationId, string $key): array {
		if (preg_match(self::LINES_KEY, $key, $match) !== 1) {
			throw new StatementRefusedException(slug: 'statement-key-malformed', message: 'key must be scope~from~to.');
		}

		[, $scope, $from, $to] = $match;
		StatementPeriods::assertRange(from: $from, to: $to);

		$lines = $this->linesOfScope(administrationId: $administrationId, scope: $scope, period: ['from' => $from, 'to' => $to]);

		return [
			'administrationId' => $administrationId,
			'scope' => $scope,
			'from' => $from,
			'to' => $to,
			'lines' => $lines,
			'total' => self::round(value: array_sum(array_column($lines, 'amount'))),
		];
	}//end lines()
	/**
	 * The posted ledger lines of one scope: every profit and loss line for the
	 * result, the depreciation credits for depreciation, else the account's
	 * lines without the depreciation credits on an accumulated depreciation account.
	 *
	 * @param string                          $administrationId The administration.
	 * @param string                          $scope            An account number, or the result or depreciation scope.
	 * @param array{from: string, to: string} $period           The range.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function linesOfScope(string $administrationId, string $scope, array $period): array {
		if ($scope === self::SCOPE_RESULT) {
			return $this->statements->linesBetween(administrationId: $administrationId, accounts: [], class: 'pnl', period: $period)['lines'];
		}

		$depreciationAccounts = $this->depreciationAccounts(administrationId: $administrationId);
		if ($scope === self::SCOPE_DEPRECIATION) {
			return $this->depreciationLines(administrationId: $administrationId, accounts: $depreciationAccounts, period: $period);
		}

		$found = $this->statements->linesBetween(
			administrationId: $administrationId,
			accounts: [$scope],
			class: 'balance',
			period: $period
		);
		$lines = $found['lines'];
		if (isset($depreciationAccounts[$scope]) === true) {
			$lines = array_values(array_filter($lines, static fn (array $line): bool => $line['amount'] < 0.0));
		}

		return $lines;
	}//end linesOfScope()
	/**
	 * The depreciation credits posted on the accumulated depreciation accounts.
	 *
	 * @param string                          $administrationId The administration.
	 * @param array<string, true>             $accounts         The accumulated depreciation accounts, by number.
	 * @param array{from: string, to: string} $period           The range.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function depreciationLines(string $administrationId, array $accounts, array $period): array {
		if ($accounts === []) {
			return [];
		}

		$found = $this->statements->linesBetween(
			administrationId: $administrationId,
			accounts: array_keys($accounts),
			class: 'balance',
			period: $period
		);

		return array_values(array_filter($found['lines'], static fn (array $line): bool => $line['amount'] > 0.0));
	}//end depreciationLines()
	/**
	 * The accumulated depreciation accounts the administration's fixed assets name.
	 *
	 * @param string $administrationId The administration.
	 *
	 * @return array<string, true> Account number => true.
	 */
	private function depreciationAccounts(string $administrationId): array {
		$numbers = [];
		foreach ($this->read(schema: 'FixedAsset', filters: ['administrationId' => $administrationId]) as $asset) {
			foreach (['accumulatedDepreciationAccountNumber', 'accumulatedDepAccountNumber'] as $field) {
				$number = trim((string)($asset[$field] ?? ''));
				if ($number !== '') {
					$numbers[$number] = true;
				}
			}
		}

		return $numbers;
	}//end depreciationAccounts()
	/**
	 * Every row of a schema matching the filters, read in pages under the
	 * caller's own access rights; empty when the register cannot be read.
	 *
	 * @param string               $schema  The schema slug.
	 * @param array<string, mixed> $filters Equality filters.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function read(string $schema, array $filters): array {
		$rows = [];
		$offset = 0;
		try {
			do {
				$page = $this->objectService
					->setRegister($this->registerLocation->getRegisterSlug())
					->setSchema($schema)
					->findAll(['limit' => self::PAGE_SIZE, 'offset' => $offset, 'filters' => $filters]);
				$rows = array_merge($rows, self::pageRows(page: $page));
				$offset += self::PAGE_SIZE;
				$fetched = count($page);
			} while ($fetched >= self::PAGE_SIZE);
		} catch (Throwable $e) {
			return [];
		}

		return $rows;
	}//end read()
	/**
	 * The rows of one page as arrays, serialising objects and skipping anything else.
	 *
	 * @param array<int|string, mixed> $page The page as found.
	 *
	 * @return list<array<string, mixed>>
	 */
	private static function pageRows(array $page): array {
		$rows = [];
		foreach ($page as $row) {
			if ($row instanceof JsonSerializable) {
				$row = $row->jsonSerialize();
			}

			if (is_array($row) === true) {
				$rows[] = $row;
			}
		}

		return $rows;
	}//end pageRows()
	/**
	 * A row's lines key.
	 *
	 * @param string $scope An account number, or the result or depreciation scope.
	 * @param string $from  First date.
	 * @param string $to    Last date.
	 *
	 * @return string scope~from~to.
	 *
	 * @spec openspec/changes/archive/2026-11-24-reporting-cash-flow-statement/tasks.md#task-3.1
	 */
	public static function linesKey(string $scope, string $from, string $to): string {
		return $scope.'~'.$from.'~'.$to;
	}//end linesKey()

	/**
	 * Round to the cent; a value that rounds to nothing is zero, never minus zero.
	 *
	 * @param float $value The value.
	 *
	 * @return float The rounded value.
	 */
	private static function round(float $value): float {
		$rounded = round($value, 2);
		if (abs($rounded) < 0.005) {
			return 0.0;
		}

		return $rounded;
	}//end round()
}//end class
