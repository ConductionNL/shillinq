<?php

/**
 * BbvProgrammeBudgetReaderRowsTest — what the BBV programme budget reader selects and adds up.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/bookkeeping-provincies-bbv-variant/spec.md
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Service;

use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\Shillinq\Service\BbvProgrammeBudgetReader;
use OCP\IAppConfig;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Covers OCA\Shillinq\Service\BbvProgrammeBudgetReader: budgetsFor, budgetByProgramme, spendByProgramme,
 * committedByProgramme, fiscalYearsFor and accountsFor.
 */
final class BbvProgrammeBudgetReaderRowsTest extends TestCase {

	/**
	 * Build a reader over rows per schema; the administration filter is applied as the register would.
	 *
	 * @param array<string, array<int, array<string, mixed>>> $rows The register rows by schema.
	 *
	 * @return BbvProgrammeBudgetReader
	 */
	private function reader(array $rows): BbvProgrammeBudgetReader {
		$schema  = '';
		$objects = $this->createMock(ObjectServiceInterface::class);
		$objects->method('setRegister')->willReturnSelf();
		$objects->method('setSchema')->willReturnCallback(
			function (string $name) use (&$schema, $objects): ObjectServiceInterface {
				$schema = $name;
				return $objects;
			}
		);
		$objects->method('findAll')->willReturnCallback(
			static function (array $query) use (&$schema, $rows): array {
				$filters = ($query['filters'] ?? []);
				return array_values(
					array_filter(
						($rows[$schema] ?? []),
						static function (array $row) use ($filters): bool {
							foreach ($filters as $key => $value) {
								if (($row[$key] ?? null) !== $value) {
									return false;
								}
							}

							return true;
						}
					)
				);
			}
		);
		$config = $this->createMock(IAppConfig::class);
		$config->method('getValueString')->willReturn('shillinq');

		return new BbvProgrammeBudgetReader($config, $this->createMock(LoggerInterface::class), $objects);
	}

	public function testBudgetsAreSelectedByAdministrationYearAndStatus(): void {
		$reader = $this->reader(
			[
				'BbvProgrammeBudget' => [
					['id' => 'b1', 'administrationId' => 'adm-1', 'fiscalYear' => 2026, 'status' => 'approved'],
					['id' => 'b2', 'administrationId' => 'adm-1', 'fiscalYear' => 2025, 'status' => 'approved'],
					['id' => 'b3', 'administrationId' => 'adm-1', 'fiscalYear' => 2026, 'status' => 'draft'],
					['id' => 'b4', 'administrationId' => 'adm-2', 'fiscalYear' => 2026, 'status' => 'approved'],
				],
			]
		);

		$all      = array_column($reader->budgetsFor(['adm-1', 'adm-2'], 2026, null), 'id');
		$approved = array_column($reader->budgetsFor(['adm-1'], 2026, ['approved']), 'id');

		$this->assertSame(['b1', 'b3', 'b4'], $all);
		$this->assertSame(['b1'], $approved);
	}

	public function testBudgetsAreAddedUpPerProgrammeSkippingThoseWithoutOne(): void {
		$totals = $this->reader([])->budgetByProgramme(
			[
				['programmeStructure' => 'P1', 'totalAmount' => 100],
				['programmeStructure' => 'P1', 'totalAmount' => '50.5'],
				['programmeStructure' => 'P2', 'totalAmount' => 10],
				['programmeStructure' => '', 'totalAmount' => 999],
			]
		);

		$this->assertSame(['P1' => 150.5, 'P2' => 10.0], $totals);
	}

	public function testSpendIsPostedLinesInTheWindowDebitsPositiveAndCreditsNegative(): void {
		$reader = $this->reader(
			[
				'GLTransaction' => [
					['id' => 'tx-1', 'administrationId' => 'adm-1', 'state' => 'posted', 'postingDate' => '2026-02-10'],
					['id' => 'tx-2', 'administrationId' => 'adm-1', 'state' => 'posted', 'postingDate' => '2026-03-05', 'transactionNumber' => 'N-2'],
					['id' => 'tx-3', 'administrationId' => 'adm-1', 'state' => 'posted', 'postingDate' => '2025-12-31'],
					['id' => 'tx-4', 'administrationId' => 'adm-1', 'state' => 'draft', 'postingDate' => '2026-02-11'],
				],
				'GLLine' => [
					['transactionId' => 'tx-1', 'programmeStructure' => 'P1', 'amount' => 100, 'side' => 'debit'],
					['transactionId' => 'N-2', 'programmeStructure' => 'P1', 'amount' => 30, 'side' => 'credit'],
					['transactionId' => 'tx-1', 'programmeStructure' => '', 'amount' => 5, 'side' => 'debit'],
					['transactionId' => 'tx-3', 'programmeStructure' => 'P1', 'amount' => 1000, 'side' => 'debit'],
					['transactionId' => 'tx-4', 'programmeStructure' => 'P1', 'amount' => 1000, 'side' => 'debit'],
				],
			]
		);

		$spend = $reader->spendByProgramme(['adm-1'], ['fiscalYear' => 2026, 'startDate' => '2026-01-01', 'endDate' => '2026-12-31']);

		$this->assertSame(['P1' => 70.0], $spend['byProgramme']);
		$this->assertSame(['2026-02' => 100.0, '2026-03' => -30.0], $spend['byMonth']);
	}

	public function testCommitmentsRemainingAreAddedUpPerProgrammeForTheYear(): void {
		$reader = $this->reader(
			[
				'CommitmentLine' => [
					['administrationId' => 'adm-1', 'programme' => 'P1', 'financialYear' => 2026, 'remaining_committed' => 40],
					['administrationId' => 'adm-1', 'programme' => 'P1', 'financialYear' => 2026, 'remaining_committed' => '2.5'],
					['administrationId' => 'adm-1', 'programme' => 'P1', 'financialYear' => 2025, 'remaining_committed' => 900],
					['administrationId' => 'adm-1', 'programme' => '', 'financialYear' => 2026, 'remaining_committed' => 900],
					['administrationId' => 'adm-2', 'programme' => 'P2', 'financialYear' => 2026, 'remaining_committed' => 7],
				],
			]
		);

		$this->assertSame(['P1' => 42.5, 'P2' => 7.0], $reader->committedByProgramme(['adm-1', 'adm-2'], 2026));
	}

	public function testTheFiscalYearsWithABudgetAreListedNewestFirstWithoutDuplicates(): void {
		$reader = $this->reader(
			[
				'BbvProgrammeBudget' => [
					['administrationId' => 'adm-1', 'fiscalYear' => 2024],
					['administrationId' => 'adm-1', 'fiscalYear' => 2026],
					['administrationId' => 'adm-2', 'fiscalYear' => 2026],
					['administrationId' => 'adm-2', 'fiscalYear' => 2025],
					['administrationId' => 'adm-2'],
				],
			]
		);

		$this->assertSame([2026, 2025, 2024], $reader->fiscalYearsFor(['adm-1', 'adm-2']));
	}

	public function testTheAccountsOfEveryAdministrationAreCollected(): void {
		$reader = $this->reader(
			[
				'Account' => [
					['id' => 'a1', 'administrationId' => 'adm-1'],
					['id' => 'a2', 'administrationId' => 'adm-2'],
					['id' => 'a3', 'administrationId' => 'adm-3'],
				],
			]
		);

		$this->assertSame(['a1', 'a2'], array_column($reader->accountsFor(['adm-1', 'adm-2']), 'id'));
		$this->assertSame([], $reader->accountsFor([]));
	}
}
