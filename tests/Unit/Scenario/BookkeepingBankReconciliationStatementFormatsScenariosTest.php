<?php

/**
 * Scenario test for the statement formats of the bookkeeping-bank-reconciliation spec.
 *
 * The same 25 transactions are parsed from a CAMT.053 file and from an MT940
 * file by the shipped StatementParser. The parsed lines are what the import
 * turns into BankStatementLine records, so equal lines mean equal records.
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
 * @spec openspec/specs/bookkeeping-bank-reconciliation/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Scenario;

use OCA\Shillinq\Lifecycle\StatementParser;
use OCP\IAppConfig;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * An MT940 statement parses to the same lines as the CAMT.053 one.
 */
final class BookkeepingBankReconciliationStatementFormatsScenariosTest extends TestCase {

	/**
	 * Number of transactions in the statement.
	 *
	 * @var int
	 */
	private const TRANSACTIONS = 25;

	/**
	 * The parser under test.
	 *
	 * @var StatementParser
	 */
	private StatementParser $parser;

	/**
	 * Build the parser with mocked dependencies.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturn('shillinq');
		$this->parser = new StatementParser(
			container: $this->createMock(ContainerInterface::class),
			appConfig: $appConfig,
			logger: $this->createMock(LoggerInterface::class),
		);
	}//end setUp()

	/**
	 * The transactions: day of April 2026, amount in cents, credit or debit.
	 *
	 * @return array<int,array{day:int,cents:int,credit:bool}>
	 */
	private static function transactions(): array {
		$rows = [];
		for ($index = 1; $index <= self::TRANSACTIONS; $index++) {
			$rows[] = [
				'day'    => (($index % 28) + 1),
				'cents'  => ((($index * 3719) % 90000) + 150),
				'credit' => ($index % 3 !== 0),
			];
		}

		return $rows;
	}//end transactions()

	/**
	 * One of two values.
	 *
	 * @param bool       $condition Which one.
	 * @param string|int $yes       When true.
	 * @param string|int $no        When false.
	 *
	 * @return string|int
	 */
	private static function pick(bool $condition, string|int $yes, string|int $no): string|int {
		if ($condition === true) {
			return $yes;
		}

		return $no;
	}//end pick()

	/**
	 * The statement as CAMT.053 XML.
	 *
	 * @return string
	 */
	private static function camt053(): string {
		$xml = '<?xml version="1.0" encoding="UTF-8"?><Document><BkToCstmrStmt><Stmt>';
		foreach (self::transactions() as $row) {
			$xml .= sprintf(
				'<Ntry><Amt Ccy="EUR">%s</Amt><CdtDbtInd>%s</CdtDbtInd><ValDt><Dt>2026-04-%02d</Dt></ValDt></Ntry>',
				number_format(($row['cents'] / 100), 2, '.', ''),
				self::pick(condition: $row['credit'], yes: 'CRDT', no: 'DBIT'),
				$row['day']
			);
		}

		return $xml.'</Stmt></BkToCstmrStmt></Document>';
	}//end camt053()

	/**
	 * The same statement as MT940 text.
	 *
	 * @return string
	 */
	private static function mt940(): string {
		$text = ":20:APRIL\r\n";
		foreach (self::transactions() as $row) {
			$text .= sprintf(
				":61:2604%02d%s%sNTRFNONREF\r\n:86:Betaling\r\n",
				$row['day'],
				self::pick(condition: $row['credit'], yes: 'C', no: 'D'),
				number_format(($row['cents'] / 100), 2, ',', '')
			);
		}

		return $text;
	}//end mt940()

	/**
	 * Scenario: MT940 import produces equivalent output.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/bookkeeping-bank-reconciliation/spec.md
	 */
	public function testMt940ParsesToTheSameLinesAsCamt053(): void {
		$fromCamt = $this->parser->parse(contents: self::camt053(), format: 'camt053');
		$fromMt940 = $this->parser->parse(contents: self::mt940(), format: 'mt940');

		self::assertCount(self::TRANSACTIONS, $fromCamt);
		self::assertCount(self::TRANSACTIONS, $fromMt940);
		foreach ($fromCamt as $position => $line) {
			self::assertSame($line['valueDate'], $fromMt940[$position]['valueDate'], 'date of line '.$position);
			self::assertEqualsWithDelta($line['amount'], $fromMt940[$position]['amount'], 0.001, 'amount of line '.$position);
			self::assertSame($line['status'], $fromMt940[$position]['status']);
		}
	}//end testMt940ParsesToTheSameLinesAsCamt053()

	/**
	 * Scenario: CAMT.053 import produces one line per transaction, with signed amounts.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/bookkeeping-bank-reconciliation/spec.md
	 */
	public function testCamt053ProducesOneSignedLinePerTransaction(): void {
		$lines = $this->parser->parse(contents: self::camt053(), format: 'camt053');

		self::assertCount(self::TRANSACTIONS, $lines);
		foreach (self::transactions() as $position => $row) {
			$expected = (self::pick(condition: $row['credit'], yes: 1, no: -1) * ($row['cents'] / 100));
			self::assertEqualsWithDelta($expected, $lines[$position]['amount'], 0.001);
			self::assertSame(sprintf('2026-04-%02d', $row['day']), $lines[$position]['valueDate']);
		}
	}//end testCamt053ProducesOneSignedLinePerTransaction()
}//end class
