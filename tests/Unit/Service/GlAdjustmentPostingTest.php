<?php

/**
 * Unit tests for GlAdjustmentPosting.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/inventory-accounting-correctness/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Service;

use OCA\Shillinq\Service\GlAdjustmentPosting;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * One inventory GL adjustment: the euro amount of each leg and the sub-ledger
 * fields both legs carry.
 *
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 */
#[CoversClass(GlAdjustmentPosting::class)]
final class GlAdjustmentPostingTest extends TestCase {

	/**
	 * Cents and the euro amount they read as.
	 *
	 * @return array<string, array{int, float}>
	 */
	public static function amountProvider(): array {
		return [
			'zero' => [0, 0.0],
			'one cent' => [1, 0.01],
			'whole euros' => [12300, 123.0],
			'cents' => [12345, 123.45],
			'negative cents stay negative' => [-250, -2.5],
		];
	}//end amountProvider()

	/**
	 * Each leg's amount is the cents divided by one hundred, rounded to two decimals.
	 *
	 * @param int   $cents    The cents.
	 * @param float $expected The euros.
	 *
	 * @return void
	 */
	#[DataProvider('amountProvider')]
	public function testTheLegAmountIsTheCentsInEuros(int $cents, float $expected): void {
		$posting              = new GlAdjustmentPosting('adm-1', 'NRV');
		$posting->amountCents = $cents;

		self::assertSame($expected, $posting->amount());
	}//end testTheLegAmountIsTheCentsInEuros()

	/**
	 * Without a valuation the legs carry only the inventory sub-ledger type.
	 *
	 * @return void
	 */
	public function testWithoutAValuationOnlyTheSubLedgerTypeIsCarried(): void {
		$posting = new GlAdjustmentPosting('adm-1', 'LAND');

		self::assertSame(['subLedgerType' => 'inventory'], $posting->subLedgerFields());
	}//end testWithoutAValuationOnlyTheSubLedgerTypeIsCarried()

	/**
	 * With a valuation both legs point at it as their sub-ledger reference.
	 *
	 * @return void
	 */
	public function testAValuationBecomesTheSubLedgerReference(): void {
		$posting              = new GlAdjustmentPosting('adm-1', 'LAND');
		$posting->valuationId = 'val-7';

		self::assertSame(['subLedgerType' => 'inventory', 'subLedgerRef' => 'val-7'], $posting->subLedgerFields());
	}//end testAValuationBecomesTheSubLedgerReference()

	/**
	 * The administration and journal are fixed at construction and the rest starts empty.
	 *
	 * @return void
	 */
	public function testAPostingKeepsItsAdministrationAndJournalAndStartsEmpty(): void {
		$posting = new GlAdjustmentPosting('adm-1', 'NRV');

		self::assertSame('adm-1', $posting->administrationId);
		self::assertSame('NRV', $posting->journalCode);
		self::assertSame(0, $posting->amountCents);
		self::assertSame('', $posting->debitAccount);
		self::assertSame('', $posting->creditAccount);
		self::assertSame('', $posting->valuationId);
	}//end testAPostingKeepsItsAdministrationAndJournalAndStartsEmpty()
}//end class
