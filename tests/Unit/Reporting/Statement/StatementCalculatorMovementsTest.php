<?php

/**
 * Unit tests for StatementCalculator cash flow movements and lookup fallbacks.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Reporting\Statement
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-11-24-reporting-cash-flow-statement/tasks.md#task-2.1
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Reporting\Statement;

use OCA\Shillinq\Reporting\StatementCalculator;
use OCA\Shillinq\Service\RegisterLocation;
use OCA\Shillinq\Tests\Unit\Service\Support\InMemoryObjectServiceStub;
use OCA\Shillinq\Tests\Unit\Service\Support\ObjectEntityStub;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * Cash flow movements, account lookups, trial balance line ordering and fallbacks.
 */
#[CoversClass(\OCA\Shillinq\Reporting\StatementCalculator::class)]
#[UsesClass(\OCA\Shillinq\Service\FiscalYearContextService::class)]
#[UsesClass(\OCA\Shillinq\Util\ObjectIdentifier::class)]
#[UsesClass(\OCA\Shillinq\Reporting\StatementPeriods::class)]
class StatementCalculatorMovementsTest extends TestCase {

	/**
	 * The Van Dijk ledger with the 2025 closing entry marked as a closing journal.
	 *
	 * @return array<string, array<int, array<string, mixed>>>
	 */
	private static function rowsWithClosingJournal(): array {
		$rows = VanDijkLedger::rows();
		foreach ($rows['GLTransaction'] as $i => $transaction) {
			if ($transaction['id'] === 'tx-closing-2025') {
				$rows['GLTransaction'][$i]['journalType'] = 'closing';
			}
		}

		return $rows;
	}//end rowsWithClosingJournal()

	/**
	 * September year to date: the P&L lines make the result, each balance
	 * account carries its net, credit and debit movement, sorted by number.
	 *
	 * @return void
	 */
	public function testCashFlowMovementsOfARange(): void {
		$movements = VanDijkLedger::calculator($this, self::rowsWithClosingJournal())
			->cashFlowMovements(VanDijkLedger::ADM, '2026-01-01', '2026-09-30');

		self::assertSame(
			[
				'result' => 48000.0,
				'accounts' => [
					'1100' => ['net' => -84000.0, 'credit' => 96000.0, 'debit' => 180000.0],
					'1600' => ['net' => 36000.0, 'credit' => 36000.0, 'debit' => 0.0],
				],
			],
			$movements
		);

	}//end testCashFlowMovementsOfARange()

	/**
	 * Without a lower bound everything up to the date counts, except the
	 * year-closing entry, which only moves the result to equity.
	 *
	 * @return void
	 */
	public function testCashFlowMovementsLeaveOutTheClosingEntry(): void {
		$movements = VanDijkLedger::calculator($this, self::rowsWithClosingJournal())
			->cashFlowMovements(VanDijkLedger::ADM, '', '2026-09-30');

		self::assertSame(88000.0, $movements['result']);
		self::assertSame(['0500', '1100', '1600'], array_map('strval', array_keys($movements['accounts'])));
		self::assertSame(['net' => 50000.0, 'credit' => 50000.0, 'debit' => 0.0], $movements['accounts']['0500']);
		self::assertSame(['net' => -174000.0, 'credit' => 216000.0, 'debit' => 390000.0], $movements['accounts']['1100']);

	}//end testCashFlowMovementsLeaveOutTheClosingEntry()

	/**
	 * Entity rows from the store are unwrapped, and accounts are listed by number.
	 *
	 * @return void
	 */
	public function testEntityRowsAreUnwrapped(): void {
		$location = $this->getMockBuilder(RegisterLocation::class)->disableOriginalConstructor()->getMock();
		$location->method('getRegisterSlug')->willReturn('shillinq');
		$store = new class(VanDijkLedger::rows()) extends InMemoryObjectServiceStub {
			/**
			 * Answer rows as entities, as OpenRegister does.
			 *
			 * @param array<string,mixed> $config Query config.
			 * @param bool $_rbac Apply RBAC.
			 * @param bool $_multitenancy Apply multitenancy.
			 *
			 * @return array<int,mixed>
			 */
			public function findAll(array $config = [], bool $_rbac = true, bool $_multitenancy = true): array {
				return array_map(
					static fn (array $row): ObjectEntityStub => new ObjectEntityStub(payload: $row),
					parent::findAll($config, $_rbac, $_multitenancy)
				);
			}//end findAll()
		};
		$calculator = new StatementCalculator($store, $location, VanDijkLedger::fiscalYears(test: $this));

		self::assertSame(48000.0, $calculator->resultsBetween(VanDijkLedger::ADM, '2026-01-01', '2026-09-30')['totals']['result']);
		$accounts = $calculator->accountsByNumber(VanDijkLedger::ADM);
		self::assertSame(['0500', '1100', '1600', '4000', '4100', '8000'], array_map('strval', array_keys($accounts)));
		self::assertSame('Bank', $accounts['1100']['name']);

	}//end testEntityRowsAreUnwrapped()

	/**
	 * An unparseable date falls back to 1 January of its first four characters;
	 * an unreadable administration does too.
	 *
	 * @return void
	 */
	public function testFiscalYearStartFallbacks(): void {
		self::assertSame(
			'2026-01-01',
			VanDijkLedger::calculator($this, VanDijkLedger::rows())->fiscalYearStart(VanDijkLedger::ADM, '2026-99-99')
		);

		$location = $this->getMockBuilder(RegisterLocation::class)->disableOriginalConstructor()->getMock();
		$location->method('getRegisterSlug')->willThrowException(new RuntimeException('no register'));
		$calculator = new StatementCalculator(new InMemoryObjectServiceStub([]), $location, VanDijkLedger::fiscalYears(test: $this));

		self::assertSame('2025-01-01', $calculator->fiscalYearStart(VanDijkLedger::ADM, '2025-06-30'));

	}//end testFiscalYearStartFallbacks()

	/**
	 * An untyped account with a debit balance is shown debit positive.
	 *
	 * @return void
	 */
	public function testUntypedDebitAccountLinesAreFlipped(): void {
		$rows = VanDijkLedger::rows();
		$rows['GLTransaction'][] = ['id' => 'tx-misc', 'administrationId' => VanDijkLedger::ADM, 'state' => 'posted', 'postingDate' => '2026-06-01'];
		$rows['GLLine'][] = ['id' => 'l-misc', 'administrationId' => VanDijkLedger::ADM, 'transactionId' => 'tx-misc', 'accountNumber' => '9100', 'side' => 'debit', 'amount' => 250.0, 'accountClass' => 'pnl', 'countsInResult' => true];

		$found = VanDijkLedger::calculator($this, $rows)->accountLines(VanDijkLedger::ADM, '9100~2026-01-01~2026-09-30');

		self::assertSame(250.0, $found['total']);
		self::assertSame(250.0, $found['lines'][0]['amount']);

	}//end testUntypedDebitAccountLinesAreFlipped()

	/**
	 * A trial balance line lists its account's lines in its period, by date then id.
	 *
	 * @return void
	 */
	public function testTrialBalanceLineLinesAreOrderedByDateThenId(): void {
		$rows = VanDijkLedger::rows();
		$rows['TrialBalanceLine'] = [['id' => 'tbl-1', 'administrationId' => VanDijkLedger::ADM, 'accountNumber' => '1300', 'periodId' => 'P06']];
		$rows['GLTransaction'][] = ['id' => 'tx-b', 'administrationId' => VanDijkLedger::ADM, 'state' => 'posted', 'postingDate' => '2026-06-20'];
		$rows['GLTransaction'][] = ['id' => 'tx-a', 'administrationId' => VanDijkLedger::ADM, 'state' => 'posted', 'postingDate' => '2026-06-10'];
		$rows['GLLine'][] = ['id' => 'l-3', 'administrationId' => VanDijkLedger::ADM, 'transactionId' => 'tx-b', 'accountNumber' => '1300', 'side' => 'debit', 'amount' => 30.0, 'accountClass' => 'balance', 'countsInResult' => true, 'periodId' => 'P06'];
		$rows['GLLine'][] = ['id' => 'l-2', 'administrationId' => VanDijkLedger::ADM, 'transactionId' => 'tx-a', 'accountNumber' => '1300', 'side' => 'debit', 'amount' => 20.0, 'accountClass' => 'balance', 'countsInResult' => true, 'periodId' => 'P06'];
		$rows['GLLine'][] = ['id' => 'l-1', 'administrationId' => VanDijkLedger::ADM, 'transactionId' => 'tx-a', 'accountNumber' => '1300', 'side' => 'credit', 'amount' => 5.0, 'accountClass' => 'balance', 'countsInResult' => true, 'periodId' => 'P06'];

		$found = VanDijkLedger::calculator($this, $rows)->accountLines(VanDijkLedger::ADM, 'tbl-1');

		self::assertSame(['l-1', 'l-2', 'l-3'], array_column($found['lines'], 'id'));
		self::assertSame([-5.0, 20.0, 30.0], array_column($found['lines'], 'amount'));
		self::assertSame(45.0, $found['total']);
		self::assertSame('P06', $found['periodId']);

	}//end testTrialBalanceLineLinesAreOrderedByDateThenId()
}//end class
