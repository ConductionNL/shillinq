<?php

/**
 * Unit tests for the CbcrLedgerFigures trait.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Service\Cbcr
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

namespace OCA\Shillinq\Tests\Unit\Service\Cbcr;

use OCA\Shillinq\Service\Cbcr\CbcrLedgerFigures;
use PHPUnit\Framework\TestCase;

/**
 * A figures service stand-in: the constants and helpers the trait expects from its host.
 */
final class LedgerFiguresProbe {
	use CbcrLedgerFigures;

	private const TAX_EXPENSE = ['income-tax-current', 'income-tax-deferred'];

	private const LEDGER_FIGURES = [
		'income-tax-current' => ['incomeTaxAccrued', -1.0, true],
		'stated-capital' => ['statedCapital', 1.0, false],
	];

	/**
	 * Cached documents the probe answers, by schema and id.
	 *
	 * @var array<string, array<string, mixed>>
	 */
	public array $documents = [];

	/**
	 * The amount when it applies, else zero.
	 *
	 * @param bool  $applies Whether the amount counts.
	 * @param float $amount  The amount.
	 *
	 * @return float
	 */
	private static function when(bool $applies, float $amount): float {
		return $applies === true ? $amount : 0.0;
	}//end when()

	/**
	 * A cached document, as the host's cache would answer it.
	 *
	 * @param string $schema The schema.
	 * @param string $id     The id.
	 *
	 * @return array<string, mixed>
	 */
	private function cached(string $schema, string $id): array {
		return ($this->documents[$schema . ':' . $id] ?? []);
	}//end cached()

	/**
	 * Call one of the trait's static methods.
	 *
	 * @param string            $method The method name.
	 * @param array<int, mixed> $args   Its arguments.
	 *
	 * @return mixed
	 */
	public static function call(string $method, mixed ...$args): mixed {
		return self::$method(...$args);
	}//end call()

	/**
	 * Apply an entry to the totals.
	 *
	 * @param array<string, mixed> $entry   The ledger entry.
	 * @param array<string, mixed> $totals  The running totals.
	 * @param array<string, mixed> $context The lookup context.
	 *
	 * @return array<string, mixed> The totals after the entry.
	 */
	public function applied(array $entry, array $totals, array $context): array {
		$this->apply(entry: $entry, totals: $totals, context: $context);
		return $totals;
	}//end applied()

	/**
	 * The counterparty references of a line.
	 *
	 * @param array<string, mixed> $line The ledger line.
	 *
	 * @return array<int, string>
	 */
	public function refs(array $line): array {
		return $this->counterpartyRefsOf(line: $line);
	}//end refs()
}//end class

/**
 * @covers \OCA\Shillinq\Service\Cbcr\CbcrLedgerFigures
 */
final class CbcrLedgerFiguresTest extends TestCase {

	/**
	 * Entry fields for a test, over the defaults.
	 *
	 * @param array<string, mixed> $over The fields to set.
	 *
	 * @return array<string, mixed>
	 */
	private function entry(array $over = []): array {
		return ($over + [
			'line' => ['transactionId' => 't-1'],
			'transaction' => null,
			'inYear' => true,
			'category' => null,
			'number' => '4000',
			'signed' => 10.0,
			'pnl' => true,
		]);
	}//end entry()

	/**
	 * The transactions that carry an in-year income-tax expense are collected by id.
	 *
	 * @return void
	 */
	public function testTaxTransactionsCollectsInYearTaxExpenseOnly(): void {
		$lines = [
			$this->entry(['category' => 'income-tax-current', 'line' => ['transactionId' => 't-1']]),
			$this->entry(['category' => 'income-tax-deferred', 'line' => ['transactionId' => 't-2']]),
			$this->entry(['category' => 'income-tax-current', 'inYear' => false, 'line' => ['transactionId' => 't-3']]),
			$this->entry(['category' => 'revenue', 'line' => ['transactionId' => 't-4']]),
		];

		$this->assertSame(['t-1' => true, 't-2' => true], LedgerFiguresProbe::call('taxTransactions', $lines));
	}//end testTaxTransactionsCollectsInYearTaxExpenseOnly()

	/**
	 * A zero amount never counts as unmapped; a prior-year result line does not either, a balance line does.
	 *
	 * @return void
	 */
	public function testCountsTowardsUnmappedSkipsZeroAndPriorYearResultLines(): void {
		$this->assertFalse(LedgerFiguresProbe::call('countsTowardsUnmapped', $this->entry(['signed' => 0.0])));
		$this->assertTrue(LedgerFiguresProbe::call('countsTowardsUnmapped', $this->entry()));
		$this->assertFalse(LedgerFiguresProbe::call('countsTowardsUnmapped', $this->entry(['inYear' => false, 'pnl' => true])));
		$this->assertTrue(LedgerFiguresProbe::call('countsTowardsUnmapped', $this->entry(['inYear' => false, 'pnl' => false])));
	}//end testCountsTowardsUnmappedSkipsZeroAndPriorYearResultLines()

	/**
	 * The income-tax-payable line counts as cash tax paid only when it is a debit in the year outside the tax transactions.
	 *
	 * @return void
	 */
	public function testFigureOfCountsCashTaxPaidOnlyOutsideTaxTransactions(): void {
		$payable = $this->entry(['category' => 'income-tax-payable', 'signed' => -40.0]);
		$context = ['taxTransactions' => []];

		$this->assertSame(['incomeTaxPaidCash', 40.0], LedgerFiguresProbe::call('figureOf', $payable, $context));
		$this->assertSame(
			['incomeTaxPaidCash', 0.0],
			LedgerFiguresProbe::call('figureOf', $payable, ['taxTransactions' => ['t-1' => true]])
		);
		$this->assertSame(['incomeTaxPaidCash', 0.0], LedgerFiguresProbe::call('figureOf', $this->entry(['category' => 'income-tax-payable', 'signed' => 5.0]), $context));
		$this->assertSame(['incomeTaxPaidCash', 0.0], LedgerFiguresProbe::call('figureOf', $this->entry(['category' => 'income-tax-payable', 'signed' => -5.0, 'inYear' => false]), $context));
	}//end testFigureOfCountsCashTaxPaidOnlyOutsideTaxTransactions()

	/**
	 * Mapped categories follow their ledger target: in-year-only figures flip the sign and need the year, others scale by their sign.
	 *
	 * @return void
	 */
	public function testFigureOfFollowsTheLedgerTarget(): void {
		$tax = $this->entry(['category' => 'income-tax-current', 'signed' => -25.0]);
		$this->assertSame(['incomeTaxAccrued', 25.0], LedgerFiguresProbe::call('figureOf', $tax, []));
		$this->assertSame(['incomeTaxAccrued', 0.0], LedgerFiguresProbe::call('figureOf', ['inYear' => false] + $tax, []));

		$capital = $this->entry(['category' => 'stated-capital', 'signed' => 300.0, 'inYear' => false]);
		$this->assertSame(['statedCapital', 300.0], LedgerFiguresProbe::call('figureOf', $capital, []));

		$this->assertNull(LedgerFiguresProbe::call('figureOf', $this->entry(['category' => 'unknown']), []));
	}//end testFigureOfFollowsTheLedgerTarget()

	/**
	 * A revenue line is related through an intercompany journal, an intercompany entry or a related counterparty.
	 *
	 * @return void
	 */
	public function testIsRelatedFollowsJournalTypeIntercompanyEntriesAndCounterparties(): void {
		$plain = $this->entry(['transaction' => ['journalType' => 'sales', 'journalEntryId' => 'je-1']]);

		$this->assertFalse(LedgerFiguresProbe::call('isRelated', $plain, [], []));
		$this->assertTrue(LedgerFiguresProbe::call('isRelated', ['transaction' => ['journalType' => 'intercompany']] + $plain, [], []));
		$this->assertTrue(LedgerFiguresProbe::call('isRelated', $plain, [], ['intercompany' => ['je-1' => true]]));
		$this->assertTrue(LedgerFiguresProbe::call('isRelated', $plain, ['c-1', 'c-2'], ['related' => ['c-2' => true]]));
		$this->assertFalse(LedgerFiguresProbe::call('isRelated', $plain, ['c-1'], ['related' => ['c-2' => true]]));
	}//end testIsRelatedFollowsJournalTypeIntercompanyEntriesAndCounterparties()

	/**
	 * An employee is in service from the start date up to and including the end date; an open end runs on.
	 *
	 * @return void
	 */
	public function testInServiceOnIsInclusiveAndOpenEnded(): void {
		$closed = ['id' => 'e-1', 'startDate' => '2026-01-01T00:00:00', 'endDate' => '2026-06-30'];

		$this->assertTrue(LedgerFiguresProbe::call('inServiceOn', $closed, '2026-01-01'));
		$this->assertTrue(LedgerFiguresProbe::call('inServiceOn', $closed, '2026-06-30'));
		$this->assertFalse(LedgerFiguresProbe::call('inServiceOn', $closed, '2025-12-31'));
		$this->assertFalse(LedgerFiguresProbe::call('inServiceOn', $closed, '2026-07-01'));
		$this->assertTrue(LedgerFiguresProbe::call('inServiceOn', ['id' => 'e-2', 'startDate' => '2026-01-01'], '2030-01-01'));
		$this->assertFalse(LedgerFiguresProbe::call('inServiceOn', ['id' => 'e-3', 'endDate' => '2030-01-01'], '2026-01-01'));
		$this->assertFalse(LedgerFiguresProbe::call('inServiceOn', null, '2026-01-01'));
	}//end testInServiceOnIsInclusiveAndOpenEnded()

	/**
	 * A line without a sub-ledger reference has no counterparty; an invoice reference adds its customer or vendor.
	 *
	 * @return void
	 */
	public function testCounterpartyRefsAddTheInvoicePartyForSubLedgers(): void {
		$probe = new LedgerFiguresProbe();
		$probe->documents = [
			'ARInvoice:inv-1' => ['customerId' => 'cust-9'],
			'APInvoice:bill-1' => ['vendorId' => ' '],
		];

		$this->assertSame([], $probe->refs(['subLedgerRef' => '  ']));
		$this->assertSame(['inv-1', 'cust-9'], $probe->refs(['subLedgerRef' => 'inv-1', 'subLedgerType' => 'ar']));
		$this->assertSame(['bill-1'], $probe->refs(['subLedgerRef' => 'bill-1', 'subLedgerType' => 'ap']));
		$this->assertSame(['x-1'], $probe->refs(['subLedgerRef' => 'x-1', 'subLedgerType' => 'gl']));
	}//end testCounterpartyRefsAddTheInvoicePartyForSubLedgers()

	/**
	 * An in-year revenue line goes to related or unrelated revenue and is tallied against its last counterparty reference.
	 *
	 * @return void
	 */
	public function testApplyRoutesRevenueToRelatedOrUnrelatedAndTalliesTheCounterparty(): void {
		$probe  = new LedgerFiguresProbe();
		$probe->documents = ['ARInvoice:inv-1' => ['customerId' => 'cust-9']];
		$totals = ['figures' => ['relatedPartyRevenue' => 0.0, 'unrelatedPartyRevenue' => 0.0, 'profitBeforeTax' => 0.0], 'result' => 0.0, 'unmapped' => [], 'counterparties' => []];
		$line   = ['subLedgerRef' => 'inv-1', 'subLedgerType' => 'ar'];

		$unrelated = $probe->applied($this->entry(['category' => 'revenue', 'signed' => 100.0, 'line' => $line]), $totals, ['related' => []]);
		$this->assertSame(100.0, $unrelated['figures']['unrelatedPartyRevenue']);
		$this->assertSame(0.0, $unrelated['figures']['relatedPartyRevenue']);
		$this->assertSame(['ref' => 'cust-9', 'amount' => 100.0, 'related' => false], $unrelated['counterparties']['cust-9']);

		$related = $probe->applied($this->entry(['category' => 'revenue', 'signed' => 60.0, 'line' => $line]), $totals, ['related' => ['cust-9' => true]]);
		$this->assertSame(60.0, $related['figures']['relatedPartyRevenue']);
		$this->assertTrue($related['counterparties']['cust-9']['related']);

		$priorYear = $probe->applied($this->entry(['category' => 'revenue', 'signed' => 70.0, 'inYear' => false, 'line' => $line]), $totals, ['related' => []]);
		$this->assertSame(0.0, $priorYear['figures']['unrelatedPartyRevenue']);
		$this->assertSame([], $priorYear['counterparties']);
	}//end testApplyRoutesRevenueToRelatedOrUnrelatedAndTalliesTheCounterparty()

	/**
	 * A result line adds to the result and to profit before tax, except tax expense which only reduces the result.
	 *
	 * @return void
	 */
	public function testApplyKeepsTaxExpenseOutOfProfitBeforeTax(): void {
		$probe  = new LedgerFiguresProbe();
		$totals = ['figures' => ['profitBeforeTax' => 0.0, 'incomeTaxAccrued' => 0.0], 'result' => 0.0, 'unmapped' => [], 'counterparties' => []];

		$other = $probe->applied($this->entry(['category' => null, 'signed' => 50.0]), $totals, []);
		$this->assertSame(50.0, $other['result']);
		$this->assertSame(50.0, $other['figures']['profitBeforeTax']);
		$this->assertSame(['4000' => true], $other['unmapped']);

		$tax = $probe->applied($this->entry(['category' => 'income-tax-current', 'signed' => -20.0]), $totals, []);
		$this->assertSame(-20.0, $tax['result']);
		$this->assertSame(0.0, $tax['figures']['profitBeforeTax']);
		$this->assertSame(20.0, $tax['figures']['incomeTaxAccrued']);
		$this->assertSame([], $tax['unmapped']);
	}//end testApplyKeepsTaxExpenseOutOfProfitBeforeTax()

}//end class
