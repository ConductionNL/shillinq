<?php

/**
 * Scenario tests for the general-ledger scenarios of reporting-report-library.
 *
 * Each test drives the shipped GeneralLedgerReportGenerator over an object
 * service that applies the query filters it is given, so the filters the
 * generator sends decide what the CSV holds.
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
 * @spec openspec/specs/reporting-report-library/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Scenario;

use OCA\Shillinq\Reporting\Generator\GeneralLedgerReportGenerator;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * The general ledger gives one card per account, narrowed by period and administration.
 */
#[CoversClass(\OCA\Shillinq\Reporting\Generator\GeneralLedgerReportGenerator::class)]
#[UsesClass(\OCA\Shillinq\Kernel\Model\GeneratedFile::class)]
final class GeneralLedgerScenariosTest extends TestCase {

	/**
	 * The generator over the given GL lines.
	 *
	 * @param array<int, array<string, mixed>> $lines The GLLine rows of the register.
	 *
	 * @return GeneralLedgerReportGenerator
	 */
	private function generator(array $lines): GeneralLedgerReportGenerator {
		$objectService = new class($lines) {
			/**
			 * The schema the next findAll reads.
			 *
			 * @var string
			 */
			private string $schema = '';

			/**
			 * Hold the GL lines.
			 *
			 * @param array<int, array<string, mixed>> $lines The GLLine rows.
			 */
			public function __construct(private readonly array $lines) {
			}

			/**
			 * Accept the register.
			 *
			 * @param string $register The register slug.
			 *
			 * @return self
			 */
			public function setRegister(string $register): self {
				return $this;
			}

			/**
			 * Remember the schema.
			 *
			 * @param string $schema The schema slug.
			 *
			 * @return self
			 */
			public function setSchema(string $schema): self {
				$this->schema = $schema;
				return $this;
			}

			/**
			 * The rows of the schema that match every filter by equality.
			 *
			 * @param array<string, mixed> $config The query.
			 *
			 * @return array<int, array<string, mixed>>
			 */
			public function findAll(array $config): array {
				if ($this->schema !== 'GLLine') {
					return [];
				}

				$rows = [];
				foreach ($this->lines as $line) {
					$matches = true;
					foreach (($config['filters'] ?? []) as $field => $value) {
						if (($line[$field] ?? null) !== $value) {
							$matches = false;
						}
					}

					if ($matches === true) {
						$rows[] = $line;
					}
				}

				return $rows;
			}
		};
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturn($objectService);

		return new GeneralLedgerReportGenerator($container, $this->createMock(LoggerInterface::class));
	}//end generator()

	/**
	 * A GL line of the ledger.
	 *
	 * @param string $account     The account number.
	 * @param int    $number      The line number.
	 * @param string $side        debit or credit.
	 * @param float  $amount      The amount.
	 * @param string $period      The period id.
	 * @param string $transaction The transaction id.
	 *
	 * @return array<string, mixed>
	 */
	private static function line(string $account, int $number, string $side, float $amount, string $period, string $transaction): array {
		return [
			'administrationId' => 'adm-1',
			'periodId' => $period,
			'accountNumber' => $account,
			'lineNumber' => $number,
			'transactionId' => $transaction,
			'side' => $side,
			'amount' => $amount,
		];
	}

	/**
	 * The CSV rows of a generated file, header left out, as column maps.
	 *
	 * @param string $content The CSV bytes.
	 *
	 * @return array<int, array<string, string|null>>
	 */
	private static function rows(string $content): array {
		$parsed = array_map(
			static fn (string $row): array => str_getcsv($row, ',', '"', ''),
			array_filter(explode("\n", $content), static fn (string $row): bool => $row !== '')
		);
		$header = array_shift($parsed);

		return array_map(static fn (array $row): array => array_combine($header, $row), $parsed);
	}

	/**
	 * Account 1100 with a debit of 100.00 and then a credit of 30.00 shows
	 * running balances 100.00 and 70.00.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/reporting-report-library/spec.md#scenario-running-balance-per-account
	 */
	public function testRunningBalancePerAccount(): void {
		$generator = $this->generator(
			[
				self::line('1100', 2, 'credit', 30.0, 'P2026-03', 'tx-2'),
				self::line('1100', 1, 'debit', 100.0, 'P2026-03', 'tx-1'),
				self::line('8000', 1, 'credit', 500.0, 'P2026-03', 'tx-3'),
			]
		);

		$rows = self::rows($generator->generate(['period' => 'P2026-03', 'administrationId' => 'adm-1'], 'csv')->content);

		$card = array_values(array_filter($rows, static fn (array $row): bool => $row['accountNumber'] === '1100'));
		self::assertSame(['100.00', '70.00'], array_column($card, 'runningBalance'));
		self::assertSame(['100.00', '0.00'], array_column($card, 'debit'));
		self::assertSame(['0.00', '30.00'], array_column($card, 'credit'));

		$other = array_values(array_filter($rows, static fn (array $row): bool => $row['accountNumber'] === '8000'));
		self::assertSame(['-500.00'], array_column($other, 'runningBalance'), 'the running balance starts at zero per account');
	}//end testRunningBalancePerAccount()

	/**
	 * Generating for period P2026-03 holds only the lines with that periodId.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/reporting-report-library/spec.md#scenario-period-filter-narrows-the-lines
	 */
	public function testPeriodFilterNarrowsTheLines(): void {
		$generator = $this->generator(
			[
				self::line('1100', 1, 'debit', 100.0, 'P2026-02', 'tx-feb'),
				self::line('1100', 2, 'debit', 40.0, 'P2026-03', 'tx-mar'),
				self::line('4000', 1, 'debit', 15.0, 'P2026-04', 'tx-apr'),
			]
		);

		$march = self::rows($generator->generate(['period' => 'P2026-03', 'administrationId' => 'adm-1'], 'csv')->content);
		self::assertSame(['tx-mar'], array_column($march, 'transactionId'));
		self::assertSame(['40.00'], array_column($march, 'runningBalance'), 'no balance is carried from an earlier period');

		$all = self::rows($generator->generate(['administrationId' => 'adm-1'], 'csv')->content);
		self::assertSame(['tx-feb', 'tx-mar', 'tx-apr'], array_column($all, 'transactionId'));
	}//end testPeriodFilterNarrowsTheLines()
}//end class
