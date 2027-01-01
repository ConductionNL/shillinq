<?php

/**
 * Unit tests for the data access every CSV/XML report generator shares
 * (ReportDataTrait), driven through the trial balance: the queries it sends
 * for each context, what happens when the store fails, how rows are
 * normalised, how accounts are keyed and how the file is named.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Reporting
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Reporting;

use JsonSerializable;
use OCA\Shillinq\Kernel\Model\GeneratedFile;
use OCA\Shillinq\Reporting\Generator\ReportDataTrait;
use OCA\Shillinq\Reporting\ReportGeneratorInterface;
use PHPUnit\Framework\Attributes\CoversTrait;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Shared report data access, seen through a trial-balance-shaped probe.
 *
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 */
#[CoversTrait(\OCA\Shillinq\Reporting\Generator\ReportDataTrait::class)]
#[UsesClass(\OCA\Shillinq\Reporting\Generator\ReportDataTrait::class)]
#[UsesClass(\OCA\Shillinq\Kernel\Model\GeneratedFile::class)]
final class ReportDataQueriesTest extends TestCase {

	/**
	 * Every query the store received, as [register, schema, config].
	 *
	 * @var array<int, array{string, string, array<string, mixed>}>
	 */
	private array $queries = [];

	/**
	 * A container whose object service answers the given rows per schema, or throws.
	 *
	 * @param array<string, mixed> $rows    Rows per schema.
	 * @param bool                 $failing Whether every query throws.
	 *
	 * @return ContainerInterface
	 */
	private function container(array $rows, bool $failing = false): ContainerInterface {
		$queries = &$this->queries;
		$store = new class($rows, $failing, $queries) {
			/**
			 * The register asked for.
			 *
			 * @var string
			 */
			private string $register = '';

			/**
			 * The schema asked for.
			 *
			 * @var string
			 */
			private string $schema = '';

			/**
			 * Where queries are recorded.
			 *
			 * @var array<int, mixed>
			 */
			private array $queries;

			/**
			 * @param array<string, mixed> $rows    Rows per schema.
			 * @param bool                 $failing Whether every query throws.
			 * @param array<int, mixed>    $queries The query sink.
			 */
			public function __construct(
				private readonly array $rows,
				private readonly bool $failing,
				array &$queries,
			) {
				$this->queries = &$queries;
			}

			/**
			 * @param string $register The register.
			 *
			 * @return self
			 */
			public function setRegister(string $register): self {
				$this->register = $register;
				return $this;
			}

			/**
			 * @param string $schema The schema.
			 *
			 * @return self
			 */
			public function setSchema(string $schema): self {
				$this->schema = $schema;
				return $this;
			}

			/**
			 * @param array<string, mixed> $config The query.
			 *
			 * @return mixed
			 */
			public function findAll(array $config): mixed {
				$this->queries[] = [$this->register, $this->schema, $config];
				if ($this->failing === true) {
					throw new RuntimeException('store offline');
				}

				return ($this->rows[$this->schema] ?? []);
			}
		};
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->with('OCA\OpenRegister\Service\ObjectService')->willReturn($store);

		return $container;
	}//end container()

	/**
	 * Lines are read for the administration and period, accounts for the administration, both capped at 10000.
	 *
	 * @return void
	 */
	public function testTheQueriesCarryTheAdministrationAndPeriod(): void {
		$generator = new ReportDataTraitProbe($this->container([]), $this->createMock(LoggerInterface::class));

		$generator->generate(['administrationId' => ' adm-1 ', 'period' => '2026-Q1'], 'csv');

		$this->assertSame(
			[
				['shillinq', 'GLLine', ['limit' => 10000, 'filters' => ['administrationId' => 'adm-1', 'periodId' => '2026-Q1']]],
				['shillinq', 'Account', ['limit' => 10000, 'filters' => ['administrationId' => 'adm-1']]],
			],
			$this->queries
		);
	}//end testTheQueriesCarryTheAdministrationAndPeriod()

	/**
	 * A numeric administration id is used as text; a period alone narrows only the lines; an empty or non-text context filters nothing.
	 *
	 * @return void
	 */
	public function testContextValuesThatAreMissingOrNotTextAreLeftOut(): void {
		$logger = $this->createMock(LoggerInterface::class);

		(new ReportDataTraitProbe($this->container([]), $logger))->generate(['administrationId' => 42], 'csv');
		(new ReportDataTraitProbe($this->container([]), $logger))->generate(['period' => '2026-03'], 'csv');
		(new ReportDataTraitProbe($this->container([]), $logger))->generate(['administrationId' => ['x'], 'period' => '  '], 'csv');

		$this->assertSame(
			[
				['limit' => 10000, 'filters' => ['administrationId' => '42']],
				['limit' => 10000, 'filters' => ['administrationId' => '42']],
				['limit' => 10000, 'filters' => ['periodId' => '2026-03']],
				['limit' => 10000],
				['limit' => 10000],
				['limit' => 10000],
			],
			array_column($this->queries, 2)
		);
	}//end testContextValuesThatAreMissingOrNotTextAreLeftOut()

	/**
	 * A failing store is logged per schema and yields an empty, balanced report.
	 *
	 * @return void
	 */
	public function testAFailingStoreIsLoggedAndGivesAnEmptyReport(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$warnings = [];
		$logger->expects($this->exactly(2))->method('warning')->willReturnCallback(
			static function (string $message) use (&$warnings): void {
				$warnings[] = $message;
			}
		);

		$file = (new ReportDataTraitProbe($this->container([], true), $logger))->generate(['period' => '2026-Q1'], 'csv');

		$this->assertSame(
			[
				'Shillinq report generator: could not load GLLine: store offline',
				'Shillinq report generator: could not load Account: store offline',
			],
			$warnings
		);
		$this->assertSame("accountNumber,accountName,debit,credit,balance\nTOTAL,,0.00,0.00,0.00\n", $file->content);
	}//end testAFailingStoreIsLoggedAndGivesAnEmptyReport()

	/**
	 * Serialisable entities are read as arrays, other rows are dropped, and accounts may be keyed by code.
	 *
	 * @return void
	 */
	public function testEntityRowsAreNormalisedAndAccountsMayBeKeyedByCode(): void {
		$entity = new class implements JsonSerializable {
			/**
			 * @return array<string, mixed>
			 */
			public function jsonSerialize(): array {
				return ['accountNumber' => '4000', 'amount' => 30, 'side' => 'debit'];
			}
		};
		$rows = [
			'GLLine'  => [$entity, new \stdClass(), 7, ['accountNumber' => '4000', 'amount' => '10', 'side' => 'credit']],
			'Account' => [['code' => '4000', 'name' => 'Huur'], ['name' => 'Geen nummer']],
		];

		$file = (new ReportDataTraitProbe($this->container($rows), $this->createMock(LoggerInterface::class)))->generate(['period' => '2026-Q1'], 'csv');

		$this->assertSame(
			"accountNumber,accountName,debit,credit,balance\n4000,Huur,30.00,10.00,20.00\nTOTAL,,30.00,10.00,20.00\n",
			$file->content
		);
	}//end testEntityRowsAreNormalisedAndAccountsMayBeKeyedByCode()

	/**
	 * A store answer that is not a list gives no rows.
	 *
	 * @return void
	 */
	public function testANonListAnswerGivesNoRows(): void {
		$file = (new ReportDataTraitProbe($this->container(['GLLine' => 'oops', 'Account' => null]), $this->createMock(LoggerInterface::class)))
			->generate(['period' => '2026-Q1'], 'csv');

		$this->assertSame("accountNumber,accountName,debit,credit,balance\nTOTAL,,0.00,0.00,0.00\n", $file->content);
	}//end testANonListAnswerGivesNoRows()

	/**
	 * The file is named after the report and the period, stripped to safe characters, or today without a period.
	 *
	 * @return void
	 */
	public function testTheFileIsNamedAfterThePeriodOrToday(): void {
		$logger = $this->createMock(LoggerInterface::class);

		$named = (new ReportDataTraitProbe($this->container([]), $logger))->generate(['period' => ' 2026/Q1 (concept) '], 'csv');
		$this->assertSame(['trial-balance-2026Q1concept.csv', 'text/csv', 'csv'], [$named->fileName, $named->mimeType, $named->format]);

		$before = gmdate('Y-m-d');
		$dated = (new ReportDataTraitProbe($this->container([]), $logger))->generate([], 'csv');
		$after = gmdate('Y-m-d');
		$this->assertContains($dated->fileName, ['trial-balance-' . $before . '.csv', 'trial-balance-' . $after . '.csv']);
	}//end testTheFileIsNamedAfterThePeriodOrToday()
}//end class

/**
 * The shared report data access exercised through the trial balance shape the
 * removed TrialBalanceReportGenerator had (the trial balance itself now
 * renders through OpenRegister's report engine). Test fixture only.
 *
 * phpcs:disable
 */
final class ReportDataTraitProbe implements ReportGeneratorInterface {

	use ReportDataTrait;

	/**
	 * Construct the trial-balance report generator.
	 *
	 * @param ContainerInterface $container DI container for lazy ObjectService resolution.
	 * @param LoggerInterface $logger Logger.
	 */
	public function __construct(
		private readonly ContainerInterface $container,
		private readonly LoggerInterface $logger,
	) {

	}//end __construct()

	/**
	 * {@inheritDoc}
	 *
	 * @return string
	 */
	public static function reportType(): string {
		return 'trial-balance';
	}//end reportType()

	/**
	 * {@inheritDoc}
	 *
	 * @return array<int, string>
	 */
	public static function supportedFormats(): array {
		return ['csv'];
	}//end supportedFormats()

	/**
	 * Render the trial balance for the context administration + period.
	 *
	 * @param array<string, mixed> $context `{ period?, administrationId? }`.
	 * @param string $format Must be 'csv'.
	 *
	 * @return GeneratedFile
	 */
	public function generate(array $context, string $format): GeneratedFile {
		$filters = $this->lineFilters($context);
		$lines = $this->loadAll('GLLine', $filters);
		$accounts = $this->indexAccountsByNumber($this->loadAll('Account', $this->administrationFilter($context)));

		return new GeneratedFile(
			fileName: $this->fileName('trial-balance', $context, 'csv'),
			mimeType: 'text/csv',
			format: 'csv',
			content: $this->csvContent(rows: $this->balanceRows(totals: $this->totalsByAccount(lines: $lines, accounts: $accounts))),
		);

	}//end generate()

	/**
	 * Debit and credit totals per account (eliminated and unassigned lines
	 * left out), accounts in key order; the name comes from the Account,
	 * else the first line's accountName.
	 *
	 * @param list<array<string, mixed>>          $lines    The GL lines.
	 * @param array<string, array<string, mixed>> $accounts Accounts by number.
	 *
	 * @return array<string, array{name: string, debit: float, credit: float}> accountNumber => totals.
	 */
	private function totalsByAccount(array $lines, array $accounts): array {
		$byAccount = [];
		foreach ($lines as $line) {
			$accountNumber = (string)($line['accountNumber'] ?? '');
			if (($line['eliminationFlag'] ?? false) === true || $accountNumber === '') {
				continue;
			}

			$byAccount[$accountNumber] ??= [
				'name' => (string)($accounts[$accountNumber]['name'] ?? $line['accountName'] ?? ''),
				'debit' => 0.0,
				'credit' => 0.0,
			];
			$side = $this->sideOf(line: $line);
			$byAccount[$accountNumber][$side] += $this->toFloat($line['amount'] ?? 0);
		}

		ksort($byAccount);

		return $byAccount;
	}//end totalsByAccount()

	/**
	 * The side a line books on: `debit`, anything else counts as `credit`.
	 *
	 * @param array<string, mixed> $line The GL line.
	 *
	 * @return string debit or credit.
	 */
	private function sideOf(array $line): string {
		if ((string)($line['side'] ?? '') === 'debit') {
			return 'debit';
		}

		return 'credit';
	}//end sideOf()

	/**
	 * The CSV rows: header, one row per account with its balance, and a
	 * footing row so the balance is self-checking.
	 *
	 * @param array<string, array{name: string, debit: float, credit: float}> $totals Totals per account.
	 *
	 * @return list<list<string>> The rows.
	 */
	private function balanceRows(array $totals): array {
		$rows = [['accountNumber', 'accountName', 'debit', 'credit', 'balance']];
		$totalDebit = 0.0;
		$totalCredit = 0.0;
		foreach ($totals as $accountNumber => $row) {
			$totalDebit += $row['debit'];
			$totalCredit += $row['credit'];
			$rows[] = [
				$accountNumber,
				$row['name'],
				$this->money($row['debit']),
				$this->money($row['credit']),
				$this->money(($row['debit'] - $row['credit'])),
			];
		}

		$rows[] = ['TOTAL', '', $this->money($totalDebit), $this->money($totalCredit), $this->money(($totalDebit - $totalCredit))];

		return $rows;
	}//end balanceRows()
}//end class
