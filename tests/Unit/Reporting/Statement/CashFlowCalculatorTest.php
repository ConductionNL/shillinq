<?php

/**
 * @category Tests
 * @package  OCA\Shillinq\Tests\Unit\Reporting\Statement
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-11-24-reporting-cash-flow-statement
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Reporting\Statement;

use OCA\Shillinq\Reporting\CashFlowCalculator;
use OCA\Shillinq\Service\RegisterLocation;
use OCA\Shillinq\Tests\Unit\Service\Support\InMemoryObjectServiceStub;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * The cash flow statement by the indirect method (REQ-RCF-002), over the
 * design's seed: Adviesbureau Van Dijk, 1 January to 30 September 2026.
 */
#[CoversClass(\OCA\Shillinq\Reporting\CashFlowCalculator::class)]
#[UsesClass(\OCA\Shillinq\Reporting\StatementCalculator::class)]
#[UsesClass(\OCA\Shillinq\Reporting\StatementPeriods::class)]
#[UsesClass(\OCA\Shillinq\Service\FiscalYearContextService::class)]
#[UsesClass(\OCA\Shillinq\Kernel\Exception\StatementRefusedException::class)]
class CashFlowCalculatorTest extends TestCase {

	private const ADM = 'adm-adviesbureau-van-dijk';

	/**
	 * Transactions built so far.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	private array $transactions = [];

	/**
	 * Lines built so far.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	private array $lines = [];

	/**
	 * Add a posted transaction with its lines.
	 *
	 * @param string                                            $id          Transaction id.
	 * @param string                                            $date        Posting date.
	 * @param array<int, array{0: string, 1: string, 2: float}> $lines       Account, side, amount.
	 * @param string                                            $journalType The journal type.
	 *
	 * @return void
	 */
	private function post(string $id, string $date, array $lines, string $journalType = 'manual'): void {
		$this->transactions[] = ['id' => $id, 'administrationId' => self::ADM, 'state' => 'posted', 'postingDate' => $date, 'journalType' => $journalType];
		foreach ($lines as [$account, $side, $amount]) {
			$this->lines[] = [
				'id' => $id.'-'.$account,
				'administrationId' => self::ADM,
				'transactionId' => $id,
				'accountNumber' => $account,
				'side' => $side,
				'amount' => $amount,
				'signedAmount' => ($side === 'credit' ? $amount : -$amount),
				'countsInResult' => true,
			];
		}
	}

	/**
	 * The seed: cash 20,000 at the start of 2026, then result 48,000,
	 * depreciation 6,000, debtors up 10,000, creditors up 4,000, a laptop fleet
	 * of 12,000 and a loan repayment of 8,000.
	 *
	 * @return array<string, array<int, array<string, mixed>>>
	 */
	private function seed(): array {
		$this->post('tx-capital', '2025-01-02', [['1000', 'debit', 10000.0], ['0500', 'credit', 10000.0]]);
		$this->post('tx-loan', '2025-01-03', [['1000', 'debit', 30000.0], ['0700', 'credit', 30000.0]]);
		$this->post('tx-fit-out', '2025-02-01', [['0100', 'debit', 20000.0], ['1000', 'credit', 20000.0]]);

		$this->post('tx-sales', '2026-03-31', [['1300', 'debit', 100000.0], ['8000', 'credit', 100000.0]]);
		$this->post('tx-receipts', '2026-06-30', [['1000', 'debit', 90000.0], ['1300', 'credit', 90000.0]]);
		$this->post('tx-costs', '2026-04-30', [['4000', 'debit', 46000.0], ['1600', 'credit', 46000.0]]);
		$this->post('tx-payments', '2026-07-31', [['1600', 'debit', 42000.0], ['1000', 'credit', 42000.0]]);
		$this->post('tx-depreciation', '2026-09-30', [['4800', 'debit', 6000.0], ['0110', 'credit', 6000.0]]);
		$this->post('tx-laptops', '2026-05-15', [['0100', 'debit', 12000.0], ['1000', 'credit', 12000.0]]);
		$this->post('tx-repayment', '2026-08-01', [['0700', 'debit', 8000.0], ['1000', 'credit', 8000.0]]);
		$this->post('tx-after', '2026-10-05', [['1000', 'debit', 900.0], ['8000', 'credit', 900.0]]);

		return [
			'Administration' => [['id' => self::ADM, 'administrationCode' => 'AVD', 'fiscalYearStartMonth' => 1, 'fiscalYearStartDay' => 1]],
			'FiscalYear' => [],
			'Account' => [
				['id' => 'acc-0100', 'administrationId' => self::ADM, 'accountNumber' => '0100', 'name' => 'Inventaris', 'accountType' => 'assets', 'cashFlowCategory' => 'fixed-assets'],
				['id' => 'acc-0110', 'administrationId' => self::ADM, 'accountNumber' => '0110', 'name' => 'Afschrijving inventaris', 'accountType' => 'assets', 'cashFlowCategory' => 'fixed-assets'],
				['id' => 'acc-0500', 'administrationId' => self::ADM, 'accountNumber' => '0500', 'name' => 'Eigen vermogen', 'accountType' => 'equity', 'cashFlowCategory' => 'equity'],
				['id' => 'acc-0700', 'administrationId' => self::ADM, 'accountNumber' => '0700', 'name' => 'Lening', 'accountType' => 'liabilities', 'cashFlowCategory' => 'financing'],
				['id' => 'acc-1000', 'administrationId' => self::ADM, 'accountNumber' => '1000', 'name' => 'Bank', 'accountType' => 'assets', 'cashFlowCategory' => 'cash'],
				['id' => 'acc-1300', 'administrationId' => self::ADM, 'accountNumber' => '1300', 'name' => 'Debiteuren', 'accountType' => 'assets', 'cashFlowCategory' => 'working-capital'],
				['id' => 'acc-1600', 'administrationId' => self::ADM, 'accountNumber' => '1600', 'name' => 'Crediteuren', 'accountType' => 'liabilities', 'cashFlowCategory' => 'working-capital'],
				['id' => 'acc-4000', 'administrationId' => self::ADM, 'accountNumber' => '4000', 'name' => 'Kosten', 'accountType' => 'expenses'],
				['id' => 'acc-4800', 'administrationId' => self::ADM, 'accountNumber' => '4800', 'name' => 'Afschrijvingskosten', 'accountType' => 'expenses'],
				['id' => 'acc-8000', 'administrationId' => self::ADM, 'accountNumber' => '8000', 'name' => 'Omzet', 'accountType' => 'revenue'],
			],
			'FixedAsset' => [
				['administrationId' => self::ADM, 'assetNumber' => 'INV-01', 'assetAccountNumber' => '0100', 'accumulatedDepreciationAccountNumber' => '0110'],
			],
		];
	}

	/**
	 * A calculator over the rows built so far plus the given base rows.
	 *
	 * @param array<string, array<int, array<string, mixed>>> $base The non-ledger rows.
	 *
	 * @return CashFlowCalculator
	 */
	private function calculator(array $base): CashFlowCalculator {
		$rows = $base + ['GLTransaction' => $this->transactions, 'GLLine' => $this->lines];
		$location = $this->getMockBuilder(RegisterLocation::class)->disableOriginalConstructor()->getMock();
		$location->method('getRegisterSlug')->willReturn('shillinq');

		return new CashFlowCalculator(
			VanDijkLedger::calculator($this, $rows),
			new InMemoryObjectServiceStub($rows),
			$location
		);
	}

	/**
	 * Amount per label of a section's rows.
	 *
	 * @param array<int, array<string, mixed>> $rows The rows.
	 *
	 * @return array<string, float>
	 */
	private static function amounts(array $rows): array {
		return array_column($rows, 'amount', 'label');
	}

	/**
	 * September year to date: operating 48,000, investing -12,000, financing
	 * -8,000, and the change in cash 28,000 with no unclassified line.
	 *
	 * @return void
	 */
	public function testSeptemberYearToDateReconcilesToTheChangeInCash(): void {
		$statement = $this->calculator($this->seed())->between(self::ADM, '2026-01-01', '2026-09-30');

		self::assertSame(
			[
				'operating' => 48000.0,
				'investing' => -12000.0,
				'financing' => -8000.0,
				'unclassified' => 0.0,
				'netCashFlow' => 28000.0,
				'cashChange' => 28000.0,
				'difference' => 0.0,
			],
			$statement['totals']
		);
		self::assertSame(['opening' => 20000.0, 'change' => 28000.0, 'closing' => 48000.0], $statement['cash']);
		self::assertSame('indirect', $statement['method']);
		self::assertSame([], $statement['unclassified']['rows']);
		self::assertSame(
			[
				['label' => 'Kasstroom uit operationele activiteiten', 'amount' => 48000.0],
				['label' => 'Kasstroom uit investeringsactiviteiten', 'amount' => -12000.0],
				['label' => 'Kasstroom uit financieringsactiviteiten', 'amount' => -8000.0],
				['label' => 'Mutatie liquide middelen', 'amount' => 28000.0],
			],
			$statement['summary']
		);
	}

	/**
	 * Operating starts at the result, adds back depreciation, then the working
	 * capital: debtors up is cash not received, creditors up is cash not paid.
	 *
	 * @return void
	 */
	public function testOperatingIsResultPlusDepreciationPlusWorkingCapital(): void {
		$statement = $this->calculator($this->seed())->between(self::ADM, '2026-01-01', '2026-09-30');

		self::assertSame(
			['Resultaat' => 48000.0, 'Afschrijvingen' => 6000.0, '1300 Debiteuren' => -10000.0, '1600 Crediteuren' => 4000.0],
			self::amounts($statement['operating']['rows'])
		);
		self::assertSame(['0100 Inventaris' => -12000.0], self::amounts($statement['investing']['rows']));
		self::assertSame(['0700 Lening' => -8000.0], self::amounts($statement['financing']['rows']));
	}

	/**
	 * Each account row names its account and the range behind the figure, so
	 * the page can open the lines (REQ-RCF-003).
	 *
	 * @return void
	 */
	public function testAnAccountRowCarriesItsAccountAndRange(): void {
		$statement = $this->calculator($this->seed())->between(self::ADM, '2026-01-01', '2026-09-30');

		self::assertSame(
			['accountNumber' => '0100', 'accountId' => 'acc-0100', 'label' => '0100 Inventaris', 'amount' => -12000.0, 'from' => '2026-01-01', 'to' => '2026-09-30', 'linesKey' => '0100~2026-01-01~2026-09-30'],
			$statement['investing']['rows'][0]
		);
	}

	/**
	 * A balance account with a movement of 500 and no category shows as
	 * "Niet ingedeeld" naming that account, and the statement still adds up.
	 *
	 * @return void
	 */
	public function testAnUnclassifiedAccountShowsAsItsOwnLine(): void {
		$base = $this->seed();
		$base['Account'][] = ['id' => 'acc-1900', 'administrationId' => self::ADM, 'accountNumber' => '1900', 'name' => 'Overige vorderingen', 'accountType' => 'assets'];
		$this->post('tx-refund', '2026-09-01', [['1000', 'debit', 500.0], ['1900', 'credit', 500.0]]);

		$statement = $this->calculator($base)->between(self::ADM, '2026-01-01', '2026-09-30');

		self::assertSame(['1900 Overige vorderingen' => 500.0], self::amounts($statement['unclassified']['rows']));
		self::assertSame(500.0, $statement['unclassified']['total']);
		self::assertSame(28500.0, $statement['totals']['cashChange']);
		self::assertSame(0.0, $statement['totals']['difference']);
		self::assertSame(['Niet ingedeeld', 500.0], [$statement['summary'][3]['label'], $statement['summary'][3]['amount']]);
	}

	/**
	 * A one-sided posting on the bank (cash in with no counter line) cannot be
	 * explained by any section: the summary closes with a "Verschil" row of
	 * that amount instead of hiding it.
	 *
	 * @return void
	 */
	public function testAnUnexplainedCashMovementShowsAsADifferenceRow(): void {
		$base = $this->seed();
		$this->post('tx-one-sided', '2026-09-15', [['1000', 'debit', 500.0]]);

		$statement = $this->calculator($base)->between(self::ADM, '2026-01-01', '2026-09-30');

		self::assertSame(28500.0, $statement['totals']['cashChange']);
		self::assertSame(500.0, $statement['totals']['difference']);
		self::assertSame(
			[
				['label' => 'Mutatie liquide middelen', 'amount' => 28500.0],
				['label' => 'Verschil', 'amount' => 500.0],
			],
			array_slice($statement['summary'], -2)
		);
	}

	/**
	 * A year-closing entry moves no cash: closing the result into equity
	 * inside the period leaves operating and financing as they were.
	 *
	 * @return void
	 */
	public function testAClosingEntryInThePeriodIsLeftOut(): void {
		$base = $this->seed();
		$this->post(
			'tx-close',
			'2026-09-30',
			[['8000', 'debit', 100000.0], ['4000', 'credit', 46000.0], ['4800', 'credit', 6000.0], ['0500', 'credit', 48000.0]],
			'closing'
		);

		$statement = $this->calculator($base)->between(self::ADM, '2026-01-01', '2026-09-30');

		self::assertSame(48000.0, $statement['totals']['operating']);
		self::assertSame(-8000.0, $statement['totals']['financing']);
		self::assertSame(0.0, $statement['totals']['difference']);
	}

	/**
	 * Without a fixed asset naming the accumulated depreciation account there
	 * is nothing to add back: the credit stays an investing movement.
	 *
	 * @return void
	 */
	public function testNoDepreciationIsAddedBackWithoutAFixedAssetNamingTheAccount(): void {
		$base = $this->seed();
		$base['FixedAsset'] = [];

		$statement = $this->calculator($base)->between(self::ADM, '2026-01-01', '2026-09-30');

		self::assertSame(['Resultaat' => 48000.0, '1300 Debiteuren' => -10000.0, '1600 Crediteuren' => 4000.0], self::amounts($statement['operating']['rows']));
		self::assertSame(['0100 Inventaris' => -12000.0, '0110 Afschrijving inventaris' => 6000.0], self::amounts($statement['investing']['rows']));
		self::assertSame(28000.0, $statement['totals']['netCashFlow']);
	}

	/**
	 * Postings after the period stay out; the opening cash carries everything before it.
	 *
	 * @return void
	 */
	public function testTheOpeningCashIsTheBalanceTheDayBefore(): void {
		$statement = $this->calculator($this->seed())->between(self::ADM, '2026-01-01', '2026-12-31');

		self::assertSame(['opening' => 20000.0, 'change' => 28900.0, 'closing' => 48900.0], $statement['cash']);
		self::assertSame(48900.0, $statement['totals']['operating']);
	}

	/**
	 * Every figure's lines add up to that figure (REQ-RCF-003): each account
	 * row, the result row and the depreciation row of every section.
	 *
	 * @return void
	 */
	public function testEveryFigureOpensLinesThatAddUpToIt(): void {
		$calculator = $this->calculator($this->seed());
		$statement = $calculator->between(self::ADM, '2026-01-01', '2026-09-30');

		$checked = 0;
		foreach (['operating', 'investing', 'financing', 'unclassified'] as $section) {
			foreach ($statement[$section]['rows'] as $row) {
				$lines = $calculator->lines(self::ADM, $row['linesKey']);
				self::assertSame($row['amount'], $lines['total'], $row['label']);
				self::assertSame(
					$row['amount'],
					round(array_sum(array_column($lines['lines'], 'amount')), 2),
					$row['label']
				);
				$checked++;
			}
		}

		// Result, depreciation, debtors, creditors, the fit-out and the loan.
		self::assertSame(6, $checked);
	}

	/**
	 * The director checks the investments: the laptop fleet's posted line of
	 * the period, opening its transaction, and nothing from before the period.
	 *
	 * @return void
	 */
	public function testTheInvestmentFigureListsThePostedFixedAssetLine(): void {
		$lines = $this->calculator($this->seed())->lines(self::ADM, '0100~2026-01-01~2026-09-30');

		self::assertSame(
			[
				'administrationId' => self::ADM,
				'scope' => '0100',
				'from' => '2026-01-01',
				'to' => '2026-09-30',
				'lines' => [
					[
						'id' => 'tx-laptops-0100',
						'transactionId' => 'tx-laptops',
						'date' => '2026-05-15',
						'accountNumber' => '0100',
						'account' => '0100 Inventaris',
						'description' => '',
						'amount' => -12000.0,
					],
				],
				'total' => -12000.0,
			],
			$lines
		);
	}

	/**
	 * The result row lists the profit and loss lines of the period in date
	 * order; the October sale after the period is not among them.
	 *
	 * @return void
	 */
	public function testTheResultFigureListsTheProfitAndLossLinesOfThePeriod(): void {
		$lines = $this->calculator($this->seed())->lines(self::ADM, 'result~2026-01-01~2026-09-30');

		self::assertSame(['tx-sales', 'tx-costs', 'tx-depreciation'], array_column($lines['lines'], 'transactionId'));
		self::assertSame([100000.0, -46000.0, -6000.0], array_column($lines['lines'], 'amount'));
		self::assertSame(48000.0, $lines['total']);
	}

	/**
	 * The depreciation row lists the credits on the accumulated depreciation
	 * account; that account's own row would list only its debits.
	 *
	 * @return void
	 */
	public function testTheDepreciationFigureListsTheDepreciationCredits(): void {
		$lines = $this->calculator($this->seed())->lines(self::ADM, 'depreciation~2026-01-01~2026-09-30');

		self::assertSame(['tx-depreciation-0110'], array_column($lines['lines'], 'id'));
		self::assertSame(6000.0, $lines['total']);
	}

	/**
	 * A malformed key or range is refused before anything is read.
	 *
	 * @return void
	 */
	public function testAMalformedKeyIsRefused(): void {
		$calculator = $this->calculator($this->seed());
		foreach (['', '0100', '0100~2026-01-01', '01 00~2026-01-01~2026-09-30', '0100~2026-09-30~2026-01-01', '0100~2026-02-30~2026-03-01'] as $key) {
			try {
				$calculator->lines(self::ADM, $key);
				self::fail('Accepted '.$key);
			} catch (\InvalidArgumentException $e) {
				self::assertNotSame('', $e->getMessage());
			}
		}
	}

	/**
	 * A disposal debits the accumulated depreciation account: that account's
	 * row lists the debit only, and still adds up to its figure, while the
	 * depreciation row keeps the credits.
	 *
	 * @return void
	 */
	public function testADepreciationAccountRowListsItsDebitsOnly(): void {
		$base = $this->seed();
		$this->post('tx-disposal', '2026-09-15', [['0110', 'debit', 1000.0], ['0100', 'credit', 1000.0]]);
		$calculator = $this->calculator($base);
		$statement = $calculator->between(self::ADM, '2026-01-01', '2026-09-30');

		$rows = array_column($statement['investing']['rows'], null, 'accountNumber');
		self::assertSame(-1000.0, $rows['0110']['amount']);
		$lines = $calculator->lines(self::ADM, $rows['0110']['linesKey']);
		self::assertSame(['tx-disposal-0110'], array_column($lines['lines'], 'id'));
		self::assertSame(-1000.0, $lines['total']);
		self::assertSame(6000.0, $calculator->lines(self::ADM, 'depreciation~2026-01-01~2026-09-30')['total']);
	}
	/**
	 * Entity rows are read through jsonSerialize(); the cash figures match the array store.
	 *
	 * @return void
	 */
	public function testEntityRowsGiveTheSameStatement(): void {
		$rows = $this->seed() + ['GLTransaction' => $this->transactions, 'GLLine' => $this->lines];
		$location = $this->getMockBuilder(RegisterLocation::class)->disableOriginalConstructor()->getMock();
		$location->method('getRegisterSlug')->willReturn('shillinq');
		$entities = new CashFlowCalculator(
			VanDijkLedger::calculator($this, $rows),
			new InMemoryObjectServiceStub($rows),
			$location
		);

		$statement = $entities->between(self::ADM, '2026-01-01', '2026-09-30');
		self::assertSame(['opening' => 20000.0, 'change' => 28000.0, 'closing' => 48000.0], $statement['cash']);
		self::assertSame(-12000.0, $statement['totals']['investing']);
	}

	/**
	 * A store that fails reads as no rows instead of failing the statement.
	 *
	 * @return void
	 */
	public function testAFailingStoreReadsAsNoRows(): void {
		$rows = $this->seed() + ['GLTransaction' => $this->transactions, 'GLLine' => $this->lines];
		$location = $this->getMockBuilder(RegisterLocation::class)->disableOriginalConstructor()->getMock();
		$location->method('getRegisterSlug')->willReturn('shillinq');
		$store = $this->createMock(\OCA\OpenRegister\Contract\ObjectServiceInterface::class);
		$store->expects($this->atLeastOnce())->method('setRegister')->willThrowException(new \RuntimeException('down'));

		$statement = (new CashFlowCalculator(VanDijkLedger::calculator($this, $rows), $store, $location))
			->between(self::ADM, '2026-01-01', '2026-09-30');

		self::assertSame(28000.0, $statement['totals']['cashChange']);
	}

	/**
	 * Parity (shillinq#4287): the engine template, evaluated over the same lines stamped by GlLineResultStamps,
	 * gives every figure the calculator gives for September year to date.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/cash-flow-statement-template/specs/bookkeeping-financial-statements/spec.md#requirement-the-cash-flow-statement-is-a-report-template-on-the-engine-req-rcf-005
	 */
	public function testTheEngineTemplateGivesTheSameFigures(): void {
		$this->assertTemplateParity($this->seed());

	}//end testTheEngineTemplateGivesTheSameFigures()

	/**
	 * Parity with a year-closing entry in the period: the template leaves it out, as the calculator does.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/cash-flow-statement-template/specs/bookkeeping-financial-statements/spec.md#requirement-the-cash-flow-statement-is-a-report-template-on-the-engine-req-rcf-005
	 */
	public function testTheEngineTemplateLeavesAClosingEntryOut(): void {
		$base = $this->seed();
		$this->post(
			'tx-close',
			'2026-09-30',
			[['8000', 'debit', 100000.0], ['4000', 'credit', 46000.0], ['4800', 'credit', 6000.0], ['0500', 'credit', 48000.0]],
			'closing'
		);

		$this->assertTemplateParity($base);

	}//end testTheEngineTemplateLeavesAClosingEntryOut()

	/**
	 * Assert that the template's figures over the lines built so far equal the calculator's for September year to date.
	 *
	 * @param array<string, array<int, array<string, mixed>>> $base The non-ledger rows.
	 *
	 * @return void
	 */
	private function assertTemplateParity(array $base): void {
		$statement = $this->calculator($base)->between(self::ADM, '2026-01-01', '2026-09-30');
		$figures = $this->templateFigures($base);

		self::assertSame($statement['totals']['operating'], $figures['result'] + $figures['depreciation'] + $figures['operating']);
		self::assertSame($statement['totals']['investing'], $figures['investing']);
		self::assertSame($statement['totals']['financing'], $figures['financing']);
		self::assertSame($statement['totals']['unclassified'], $figures['unclassified']);
		self::assertSame($statement['totals']['cashChange'], $figures['cashChange']);
		self::assertSame($statement['totals']['difference'], $figures['difference']);
		self::assertSame($statement['cash']['opening'], $figures['openingCash']);
		self::assertSame(6000.0, $figures['depreciation']);

	}//end assertTemplateParity()

	/**
	 * Every section figure of the engine template over the lines built so far, stamped by GlLineResultStamps.
	 *
	 * @param array<string, array<int, array<string, mixed>>> $base The non-ledger rows.
	 *
	 * @return array<string, float> Figure per section key.
	 */
	private function templateFigures(array $base): array {
		$rows = $base + ['GLTransaction' => $this->transactions, 'GLLine' => $this->lines];

		$saved = [];
		$store = new InMemoryObjectServiceStub($rows, $saved, true);
		$location = $this->createStub(RegisterLocation::class);
		$location->method('getRegisterSlug')->willReturn('shillinq');
		$stamps = new \OCA\Shillinq\Service\Ledger\GlLineResultStamps($store, $location);
		foreach ($this->transactions as $transaction) {
			$stamps->stampTransaction((string)$transaction['id']);
		}

		$dates = array_column($this->transactions, 'postingDate', 'id');
		$types = array_column($this->transactions, 'journalType', 'id');
		$lines = [];
		foreach ($store->setSchema('GLLine')->findAll() as $row) {
			$line = $row->getObject();
			$line['transactionId.postingDate'] = $dates[(string)$line['transactionId']];
			$line['transactionId.journalType'] = $types[(string)$line['transactionId']];
			$lines[] = $line;
		}

		$fragment = json_decode((string)file_get_contents(__DIR__.'/../../../../lib/Settings/register.d/reporting-statement-cash-flow-statement.json'), true, 512, JSON_THROW_ON_ERROR);
		$params = ['administrationId' => self::ADM, 'from' => '2026-01-01', 'to' => '2026-09-30'];
		$figures = [];
		foreach ($fragment['components']['objects'][0]['sections'] as $section) {
			$filters = $fragment['components']['objects'][0]['dataSource']['filters'] + $section['filters'];
			$sum = 0.0;
			foreach ($lines as $line) {
				if (self::meetsTemplateFilters($line, $filters, $params) === true) {
					$sum += (float)$line['signedAmount'];
				}
			}

			$figures[$section['key']] = round(str_starts_with((string)($section['expression'] ?? ''), '-') === true ? -$sum : $sum, 2);
		}

		return $figures;

	}//end templateFigures()

	/**
	 * Whether a line meets a template's filters, with its parameters bound: plain values, `in` lists and the date operators.
	 *
	 * @param array<string, mixed> $line    The line, its transaction's posting date under `transactionId.postingDate`.
	 * @param array<string, mixed> $filters The data source and section filters.
	 * @param array<string, mixed> $params  The parameter values.
	 *
	 * @return bool
	 */
	private static function meetsTemplateFilters(array $line, array $filters, array $params): bool {
		foreach ($filters as $field => $want) {
			$value = ($line[$field] ?? null);
			if (is_array($want) === true && isset($want['$param']) === true) {
				$want = $params[$want['$param']];
			}

			if (is_array($want) === false) {
				if ($value !== $want) {
					return false;
				}

				continue;
			}

			foreach ($want as $operator => $operand) {
				$operand = (is_array($operand) === true && isset($operand['$param']) === true) ? $params[$operand['$param']] : $operand;
				$meets = match ($operator) {
					'in' => in_array($value, $operand, true),
					'ne' => $value !== null && $value !== $operand,
					'gte' => $value !== null && $value >= $operand,
					'lte' => $value !== null && $value <= $operand,
					'lt' => $value !== null && $value < $operand,
				};
				if ($meets === false) {
					return false;
				}
			}
		}

		return true;

	}//end meetsTemplateFilters()
}
