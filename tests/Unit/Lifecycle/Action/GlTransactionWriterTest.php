<?php

/**
 * Unit tests for GlTransactionWriter.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Lifecycle\Action
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/bookkeeping-journal-entries/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Lifecycle\Action;

use OCA\Shillinq\Lifecycle\Action\GlTransactionWriter;
use OCA\Shillinq\Lifecycle\Action\TypedFxRate;
use OCA\Shillinq\Support\RegisterWrite;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * A GLTransaction is written with its lines, withdrawn when a line fails, and found again by its source.
 *
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 */
#[CoversClass(GlTransactionWriter::class)]
#[UsesClass(TypedFxRate::class)]
#[UsesClass(RegisterWrite::class)]
final class GlTransactionWriterTest extends TestCase {

	/**
	 * The store behind the ObjectService mock.
	 *
	 * @var InMemoryObjectStore
	 */
	private InMemoryObjectStore $store;

	/**
	 * Build the writer over a fresh store.
	 *
	 * @return GlTransactionWriter
	 */
	private function writer(): GlTransactionWriter {
		$this->store = new InMemoryObjectStore();
		return new GlTransactionWriter($this->store->mock($this), $this->createMock(LoggerInterface::class), 'shillinq');
	}//end writer()

	/**
	 * A transaction header.
	 *
	 * @return array<string,mixed>
	 */
	private function header(): array {
		return [
			'sourceReference' => 'JournalEntry:je-1',
			'currency' => 'EUR',
			'periodId' => 'p-1',
			'administrationId' => 'adm-1',
		];
	}//end header()

	/**
	 * The header and each line are saved; a line carries its number, amount in euros and optional columns.
	 *
	 * @return void
	 */
	public function testWritesTheHeaderAndItsLines(): void {
		$writer = $this->writer();
		$id = $writer->write(
			$this->header(),
			[
				['accountNumber' => '4000', 'side' => 'debit', 'cents' => 12000, 'projectCode' => 'P1'],
				['accountNumber' => '1100', 'side' => 'credit', 'cents' => 12000, 'fx' => ['fxRate' => 1.1, 'fxRateDate' => null]],
			],
			'je-1'
		);

		self::assertSame('GLTransaction-1', $id);
		$lines = $this->store->savedOf('GLLine');
		self::assertCount(2, $lines);
		self::assertSame(1, $lines[0]['lineNumber']);
		self::assertSame(120.0, $lines[0]['amount']);
		self::assertSame('P1', $lines[0]['projectCode']);
		self::assertSame('GLTransaction-1', $lines[1]['transactionId']);
		self::assertSame(1.1, $lines[1]['fxRate']);
		self::assertArrayNotHasKey('fxRateDate', $lines[1]);
	}//end testWritesTheHeaderAndItsLines()

	/**
	 * A failing line withdraws the header so no half-written transaction stays behind.
	 *
	 * @return void
	 */
	public function testWithdrawsTheTransactionWhenALineFails(): void {
		$writer = $this->writer();
		$this->store->failOnSchema = 'GLLine';

		try {
			$writer->write($this->header(), [['accountNumber' => '4000', 'side' => 'debit', 'cents' => 100]], 'je-1');
			self::fail('A failing line must refuse the write.');
		} catch (RuntimeException $e) {
			self::assertStringContainsString('could not be written', $e->getMessage());
		}

		self::assertSame([['GLTransaction', 'GLTransaction-1']], $this->store->deleted);
	}//end testWithdrawsTheTransactionWhenALineFails()

	/**
	 * The transaction already booked for a source is found by its source reference, and none for another.
	 *
	 * @return void
	 */
	public function testFindsTheTransactionBookedForASource(): void {
		$writer = $this->writer();
		$writer->write($this->header(), [['accountNumber' => '4000', 'side' => 'debit', 'cents' => 100]], 'je-1');

		self::assertSame('GLTransaction-1', $writer->find('JournalEntry:je-1'));
		self::assertSame('', $writer->find('JournalEntry:je-2'));
	}//end testFindsTheTransactionBookedForASource()
}//end class
