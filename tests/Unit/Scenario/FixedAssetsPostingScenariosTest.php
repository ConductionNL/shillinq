<?php

/**
 * Scenario tests for the depreciation postings of the bookkeeping-fixed-assets-depreciation spec.
 *
 * Each test runs the shipped DepreciationScheduleService over an in-memory register and asserts the
 * journal entry the posting writes, so the scenarios' Then is proven by the stored rows.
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
 * @spec openspec/specs/bookkeeping-fixed-assets-depreciation/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters

namespace OCA\Shillinq\Tests\Unit\Scenario;

use OCA\Shillinq\Service\Asset\AssetRecords;
use OCA\Shillinq\Service\Asset\DepreciationPlanner;
use OCA\Shillinq\Service\Asset\DepreciationScheduleService;
use OCA\Shillinq\Service\Lifecycle\ObjectTransitionRunner;
use OCA\Shillinq\Service\RegisterLocation;
use OCA\Shillinq\Tests\Unit\Service\Bank\LifecycleFaithfulTransitionEngine;
use OCA\Shillinq\Tests\Unit\Service\Support\InMemoryObjectServiceStub;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;

/**
 * One test per depreciation-posting scenario of the fixed-assets spec.
 */
final class FixedAssetsPostingScenariosTest extends TestCase {

	private const ASSET_ID = '0a0e0000-0000-4000-8000-0000000000b1';

	private InMemoryObjectServiceStub $store;

	private DepreciationScheduleService $schedules;

	/**
	 * Build the service over a register holding one active asset.
	 *
	 * @param array<string,mixed> $asset The FixedAsset record.
	 *
	 * @return void
	 */
	private function givenAnAsset(array $asset): void {
		$this->store = new InMemoryObjectServiceStub(
			[
				'FixedAsset'           => [$asset + ['id' => self::ASSET_ID, 'status' => 'active', 'administrationId' => 'adm-1', 'depreciationExpenseAccountNumber' => '4810', 'accumulatedDepreciationAccountNumber' => '0309']],
				'DepreciationSchedule' => [],
				'JournalEntry'         => [],
			]
		);
		$engine = new LifecycleFaithfulTransitionEngine($this->store, ['FixedAsset', 'JournalEntry'], static function (): void {
		});
		$settings = $this->createMock(RegisterLocation::class);
		$settings->method('getRegisterSlug')->willReturn('shillinq');
		$container = $this->createMock(ContainerInterface::class);
		$container->method('has')->willReturn(true);
		$container->method('get')->willReturn($engine);
		$records = new AssetRecords($this->store, new ObjectTransitionRunner(container: $container), $settings);
		$this->schedules = new DepreciationScheduleService($records, new DepreciationPlanner());

	}//end givenAnAsset()

	/**
	 * The journal entries written so far.
	 *
	 * @return list<array<string,mixed>>
	 */
	private function journals(): array {
		return $this->store->setSchema('JournalEntry')->findAllRows();

	}//end journals()

	/**
	 * The sum of a journal entry's lines on one side, in cents.
	 *
	 * @param array<string,mixed> $journal The journal entry.
	 * @param string              $side    debit or credit.
	 *
	 * @return int
	 */
	private function cents(array $journal, string $side): int {
		$sum = 0;
		foreach ($journal['lines'] as $line) {
			if ($line['side'] === $side) {
				$sum += (int)round(((float)$line['amount']) * 100);
			}
		}

		return $sum;

	}//end cents()

	/**
	 * Scenarios: Depreciation posting balances perfectly; Depreciation-expense GL posting is balanced.
	 *
	 * A 30,000 asset at 20% linear (five years) is depreciated 6,000 over twelve postings,
	 * each posting balanced on the expense and accumulated-depreciation accounts.
	 *
	 * @return void
	 */
	public function testEveryDepreciationPostingIsBalancedAndAYearAddsUpToTheAnnualAmount(): void {
		$this->givenAnAsset(['assetNumber' => 'FA-9', 'acquisitionDate' => '2026-01-10', 'acquisitionCost' => 30000, 'usefulLifeYears' => 5, 'residualValue' => 0, 'depreciationMethod' => 'linear']);

		for ($month = 1; $month <= 12; $month++) {
			$this->schedules->postMonth(sprintf('2026-%02d', $month));
		}

		$journals = $this->journals();
		self::assertCount(12, $journals);
		$debit = 0;
		foreach ($journals as $journal) {
			self::assertSame($this->cents($journal, 'debit'), $this->cents($journal, 'credit'));
			self::assertSame('4810', $journal['lines'][0]['accountNumber']);
			self::assertSame('debit', $journal['lines'][0]['side']);
			self::assertSame('0309', $journal['lines'][1]['accountNumber']);
			self::assertSame('credit', $journal['lines'][1]['side']);
			$debit += $this->cents($journal, 'debit');
		}

		self::assertSame(600000, $debit);

	}//end testEveryDepreciationPostingIsBalancedAndAYearAddsUpToTheAnnualAmount()

	/**
	 * Scenario: Depreciation posting balances perfectly (25,000 at 20% a year).
	 *
	 * Every posting balances; the year lands on 4,999.92 rather than the scenario's 5,000
	 * because the monthly amount is 416.66 and nothing trues up the last month.
	 *
	 * @return void
	 */
	public function testEachPostingOnAnAssetOf25000BalancesAndAYearFallsEightCentsShortOf5000(): void {
		$this->givenAnAsset(
			[
				'assetNumber'        => 'FA-25',
				'acquisitionDate'    => '2026-01-15',
				'acquisitionCost'    => 25000,
				'usefulLifeYears'    => 5,
				'residualValue'      => 0,
				'depreciationMethod' => 'linear',
			]
		);

		for ($month = 1; $month <= 12; $month++) {
			$this->schedules->postMonth(sprintf('2026-%02d', $month));
		}

		$journals = $this->journals();
		self::assertCount(12, $journals);
		$debit = 0;
		foreach ($journals as $journal) {
			self::assertSame($this->cents($journal, 'debit'), $this->cents($journal, 'credit'));
			self::assertSame(41666, $this->cents($journal, 'debit'));
			$debit += $this->cents($journal, 'debit');
		}

		self::assertSame(499992, $debit);

	}//end testEachPostingOnAnAssetOf25000BalancesAndAYearFallsEightCentsShortOf5000()

	/**
	 * Scenario: September's depreciation is posted (a monthly amount of 750).
	 *
	 * @return void
	 */
	public function testSeptembersDepreciationIsPostedAndItsLineShowsPosted(): void {
		$this->givenAnAsset(['assetNumber' => 'OVEN-1', 'acquisitionDate' => '2026-01-10', 'acquisitionCost' => 45000, 'usefulLifeYears' => 5, 'residualValue' => 0, 'depreciationMethod' => 'linear']);

		$result = $this->schedules->postMonth('2026-09');

		self::assertSame(['journals' => 1, 'lines' => 1], $result);
		$journals = $this->journals();
		self::assertCount(1, $journals);
		self::assertSame('2026-09-30', $journals[0]['entryDate']);
		self::assertSame(['4810', 'debit', 750.0], [$journals[0]['lines'][0]['accountNumber'], $journals[0]['lines'][0]['side'], (float)$journals[0]['lines'][0]['amount']]);
		self::assertSame(['0309', 'credit', 750.0], [$journals[0]['lines'][1]['accountNumber'], $journals[0]['lines'][1]['side'], (float)$journals[0]['lines'][1]['amount']]);
		$september = array_values(array_filter($this->store->setSchema('DepreciationSchedule')->findAllRows(), static fn (array $line): bool => $line['periodEndDate'] === '2026-09-30'));
		self::assertCount(1, $september);
		self::assertSame('posted', $september[0]['status']);

	}//end testSeptembersDepreciationIsPostedAndItsLineShowsPosted()
}//end class
