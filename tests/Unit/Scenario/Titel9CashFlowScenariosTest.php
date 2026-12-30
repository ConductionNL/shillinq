<?php

/**
 * Scenario tests for the cash-flow scenarios of bookkeeping-titel-9-jaarrekening.
 *
 * Each test drives the shipped CashFlowCalculator over a ledger built from the
 * GIVEN of one scenario and asserts the THEN.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Scenario
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/bookkeeping-titel-9-jaarrekening/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Scenario;

use OCA\Shillinq\Reporting\CashFlowCalculator;
use OCA\Shillinq\Service\RegisterLocation;
use OCA\Shillinq\Tests\Unit\Reporting\Statement\VanDijkLedger;
use OCA\Shillinq\Tests\Unit\Service\Support\InMemoryObjectServiceStub;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * The indirect cash-flow statement of a middelgrote BV, from a posted ledger.
 */
#[CoversClass(\OCA\Shillinq\Reporting\CashFlowCalculator::class)]
#[UsesClass(\OCA\Shillinq\Reporting\StatementCalculator::class)]
#[UsesClass(\OCA\Shillinq\Reporting\StatementPeriods::class)]
#[UsesClass(\OCA\Shillinq\Service\FiscalYearContextService::class)]
final class Titel9CashFlowScenariosTest extends TestCase {

	private const ADM = 'adm-bv';

	/**
	 * Transactions posted so far.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	private array $transactions = [];

	/**
	 * Lines posted so far.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	private array $lines = [];

	/**
	 * Post a transaction with its lines.
	 *
	 * @param string                                            $id    Transaction id.
	 * @param string                                            $date  Posting date.
	 * @param array<int, array{0: string, 1: string, 2: float}> $lines Account, side, amount.
	 *
	 * @return void
	 */
	private function post(string $id, string $date, array $lines): void {
		$this->transactions[] = ['id' => $id, 'administrationId' => self::ADM, 'state' => 'posted', 'postingDate' => $date, 'journalType' => 'manual'];
		foreach ($lines as [$account, $side, $amount]) {
			$this->lines[] = [
				'id' => $id.'-'.$account,
				'administrationId' => self::ADM,
				'transactionId' => $id,
				'accountNumber' => $account,
				'side' => $side,
				'amount' => $amount,
				'signedAmount' => self::signed(side: $side, amount: $amount),
				'countsInResult' => true,
			];
		}
	}

	/**
	 * The amount as the ledger stores it: credits positive, debits negative.
	 *
	 * @param string $side   The side of the line.
	 * @param float  $amount The amount.
	 *
	 * @return float
	 */
	private static function signed(string $side, float $amount): float {
		if ($side === 'credit') {
			return $amount;
		}

		return -$amount;
	}

	/**
	 * The accounts of the BV, with their cash-flow category.
	 *
	 * @return array<string, array<int, array<string, mixed>>>
	 */
	private function base(): array {
		$account = static fn (string $number, string $name, string $type, ?string $category = null): array => [
			'id' => 'acc-'.$number,
			'administrationId' => self::ADM,
			'accountNumber' => $number,
			'name' => $name,
			'accountType' => $type,
			'cashFlowCategory' => $category,
		];

		return [
			'Administration' => [['id' => self::ADM, 'administrationCode' => 'BV', 'fiscalYearStartMonth' => 1, 'fiscalYearStartDay' => 1]],
			'FiscalYear' => [],
			'Account' => [
				$account('0100', 'Inventaris', 'assets', 'fixed-assets'),
				$account('0110', 'Afschrijving inventaris', 'assets', 'fixed-assets'),
				$account('0500', 'Eigen vermogen', 'equity', 'equity'),
				$account('0700', 'Lening', 'liabilities', 'financing'),
				$account('1000', 'Bank', 'assets', 'cash'),
				$account('1200', 'Voorraad', 'assets', 'working-capital'),
				$account('1300', 'Debiteuren', 'assets', 'working-capital'),
				$account('1600', 'Crediteuren', 'liabilities', 'working-capital'),
				$account('4800', 'Afschrijvingskosten', 'expenses'),
				$account('8000', 'Omzet', 'revenue'),
				$account('8900', 'Boekwinst', 'revenue'),
			],
			'FixedAsset' => [
				['administrationId' => self::ADM, 'assetNumber' => 'INV-01', 'assetAccountNumber' => '0100', 'accumulatedDepreciationAccountNumber' => '0110'],
			],
		];
	}

	/**
	 * A calculator over the rows posted so far.
	 *
	 * @return CashFlowCalculator
	 */
	private function calculator(): CashFlowCalculator {
		$rows = $this->base() + ['GLTransaction' => $this->transactions, 'GLLine' => $this->lines];
		$location = $this->getMockBuilder(RegisterLocation::class)->disableOriginalConstructor()->getMock();
		$location->method('getRegisterSlug')->willReturn('shillinq');

		return new CashFlowCalculator(
			VanDijkLedger::calculator($this, $rows),
			new InMemoryObjectServiceStub($rows),
			$location
		);
	}

	/**
	 * Result 266k, depreciation 80k, debtors +30k, stock +15k, creditors -20k,
	 * investments 120k, loan repayment 50k and a dividend of 100k give operating
	 * 281k, investing -120k, financing -150k and a net movement of 11k.
	 *
	 * @return void
	 */
	public function testIndirectCashFlowForAMiddelgroteBv(): void {
		$this->post('tx-opening', '2025-01-02', [['1000', 'debit', 85000.0], ['0500', 'credit', 85000.0]]);
		$this->post('tx-asset', '2025-01-03', [['0100', 'debit', 500000.0], ['0500', 'credit', 500000.0]]);
		$this->post('tx-loan', '2025-01-04', [['1000', 'debit', 50000.0], ['0700', 'credit', 50000.0]]);
		$this->post('tx-stock-up', '2026-02-01', [['1200', 'debit', 15000.0], ['1000', 'credit', 15000.0]]);
		$this->post('tx-sales', '2026-03-31', [['1300', 'debit', 346000.0], ['8000', 'credit', 346000.0]]);
		$this->post('tx-receipts', '2026-04-30', [['1000', 'debit', 316000.0], ['1300', 'credit', 316000.0]]);
		$this->post('tx-creditors', '2026-05-01', [['1600', 'debit', 20000.0], ['1000', 'credit', 20000.0]]);
		$this->post('tx-depreciation', '2026-12-31', [['4800', 'debit', 80000.0], ['0110', 'credit', 80000.0]]);
		$this->post('tx-invest', '2026-06-01', [['0100', 'debit', 120000.0], ['1000', 'credit', 120000.0]]);
		$this->post('tx-repay', '2026-07-01', [['0700', 'debit', 50000.0], ['1000', 'credit', 50000.0]]);
		$this->post('tx-dividend', '2026-08-01', [['0500', 'debit', 100000.0], ['1000', 'credit', 100000.0]]);

		$statement = $this->calculator()->between(self::ADM, '2026-01-01', '2026-12-31');

		self::assertSame(
			['Resultaat' => 266000.0, 'Afschrijvingen' => 80000.0, '1200 Voorraad' => -15000.0, '1300 Debiteuren' => -30000.0, '1600 Crediteuren' => -20000.0],
			array_column($statement['operating']['rows'], 'amount', 'label')
		);
		self::assertSame(
			[
				'operating' => 281000.0,
				'investing' => -120000.0,
				'financing' => -150000.0,
				'unclassified' => 0.0,
				'netCashFlow' => 11000.0,
				'cashChange' => 11000.0,
				'difference' => 0.0,
			],
			$statement['totals']
		);
		self::assertSame('indirect', $statement['method']);
	}//end testIndirectCashFlowForAMiddelgroteBv()

}//end class
