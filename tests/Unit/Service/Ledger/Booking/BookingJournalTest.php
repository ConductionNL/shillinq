<?php

/**
 * Unit tests for BookingJournal, BookingType, JournalBalance and VatSplit.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Service\Ledger\Booking
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/ledger-booking-types/tasks.md#task-3
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Service\Ledger\Booking;

use InvalidArgumentException;
use OCA\Shillinq\Service\Ledger\Booking\BookingJournal;
use OCA\Shillinq\Service\Ledger\Booking\BookingType;
use OCA\Shillinq\Service\Ledger\Booking\JournalBalance;
use OCA\Shillinq\Service\Ledger\Booking\UnbalancedJournalException;
use OCA\Shillinq\Service\Ledger\Booking\VatSplit;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Booking types, generated VAT lines and the balance refusal (REQ-LBT-001 to 003).
 *
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 */
#[CoversClass(BookingJournal::class)]
#[CoversClass(BookingType::class)]
#[CoversClass(JournalBalance::class)]
#[CoversClass(UnbalancedJournalException::class)]
#[CoversClass(VatSplit::class)]
final class BookingJournalTest extends TestCase {

	/**
	 * Synthetic VAT codes.
	 *
	 * @return BookingJournal
	 */
	private function journal(): BookingJournal {
		return new BookingJournal([
			'high-out' => ['rate' => 21, 'ledgerId' => 'vat-out'],
			'high-in'  => ['rate' => 21, 'ledgerId' => 'vat-in'],
			'low-in'   => ['rate' => 9, 'ledgerId' => 'vat-in'],
			'zero'     => ['rate' => 0, 'ledgerId' => 'vat-out'],
			'rc-eu'    => ['rate' => 21, 'ledgerId' => 'vat-in', 'reverseChargeLedgerId' => 'vat-rc'],
		]);
	}

	/**
	 * Lines as "ledger side amount" strings, order kept.
	 *
	 * @param array<int,array{ledgerId:string,side:string,amount:int}> $lines Journal lines.
	 *
	 * @return array<int,string>
	 */
	private static function flat(array $lines): array {
		return array_map(static fn (array $l): string => $l['ledgerId'].' '.$l['side'].' '.$l['amount'], $lines);
	}

	/**
	 * An invoice sent debits receivables gross.
	 *
	 * @return void
	 */
	public function testAnInvoiceSentDebitsReceivablesGross(): void {
		$lines = $this->journal()->lines([
			'type' => 2, 'mainLedgerId' => 'ar', 'inExVat' => 'ex',
			'lines' => [['ledgerId' => 'rev', 'amount' => 1000000, 'vatCode' => 'high-out']],
		]);
		$this->assertSame(['rev credit 1000000', 'vat-out credit 210000', 'ar debit 1210000'], self::flat($lines));
	}

	/**
	 * A credit note flips the sides.
	 *
	 * @return void
	 */
	public function testACreditNoteFlipsTheSides(): void {
		$lines = $this->journal()->lines([
			'type' => 2, 'mainLedgerId' => 'ar', 'inExVat' => 'ex',
			'lines' => [['ledgerId' => 'rev', 'amount' => -100000, 'vatCode' => 'high-out']],
		]);
		$this->assertSame(['rev debit 100000', 'vat-out debit 21000', 'ar credit 121000'], self::flat($lines));
	}

	/**
	 * An invoice received credits payables gross.
	 *
	 * @return void
	 */
	public function testAnInvoiceReceivedCreditsPayablesGross(): void {
		$lines = $this->journal()->lines([
			'type' => 1, 'mainLedgerId' => 'ap', 'inExVat' => 'ex',
			'lines' => [
				['ledgerId' => 'cost', 'amount' => 10000, 'vatCode' => 'high-in'],
				['ledgerId' => 'food', 'amount' => 5000, 'vatCode' => 'low-in'],
			],
		]);
		$this->assertSame(
			['cost debit 10000', 'vat-in debit 2100', 'food debit 5000', 'vat-in debit 450', 'ap credit 17550'],
			self::flat($lines)
		);
	}

	/**
	 * An including amount is split into net and vat.
	 *
	 * @return void
	 */
	public function testAnIncludingAmountIsSplitIntoNetAndVat(): void {
		$lines = $this->journal()->lines([
			'type' => 6, 'mainLedgerId' => 'bank', 'inExVat' => 'in',
			'lines' => [['ledgerId' => 'cost', 'amount' => 12100, 'vatCode' => 'high-in']],
		]);
		$this->assertSame(['cost debit 10000', 'vat-in debit 2100', 'bank credit 12100'], self::flat($lines));
	}

	/**
	 * A stated VAT wins over the computed one, excluding: 3.33 at 21% computes 0.70, the document says 0.69.
	 *
	 * @return void
	 */
	public function testAStatedVatWinsExcluding(): void {
		$lines = $this->journal()->lines([
			'type' => 2, 'mainLedgerId' => 'ar', 'inExVat' => 'ex',
			'lines' => [['ledgerId' => 'rev', 'amount' => 333, 'vatCode' => 'high-out', 'vatAmount' => 69]],
		]);
		$this->assertSame(['rev credit 333', 'vat-out credit 69', 'ar debit 402'], self::flat($lines));
	}

	/**
	 * A stated VAT wins over the computed one, including, and on a credit note its sign follows the line.
	 *
	 * @return void
	 */
	public function testAStatedVatWinsIncludingAndOnACreditNote(): void {
		$lines = $this->journal()->lines([
			'type' => 6, 'mainLedgerId' => 'bank', 'inExVat' => 'in',
			'lines' => [['ledgerId' => 'cost', 'amount' => 1000, 'vatCode' => 'high-in', 'vatAmount' => 173]],
		]);
		$this->assertSame(['cost debit 827', 'vat-in debit 173', 'bank credit 1000'], self::flat($lines));

		$credit = $this->journal()->lines([
			'type' => 2, 'mainLedgerId' => 'ar', 'inExVat' => 'ex',
			'lines' => [['ledgerId' => 'rev', 'amount' => -333, 'vatCode' => 'high-out', 'vatAmount' => -69]],
		]);
		$this->assertSame(['rev debit 333', 'vat-out debit 69', 'ar credit 402'], self::flat($credit));
	}

	/**
	 * Money received credits the line and output vat.
	 *
	 * @return void
	 */
	public function testMoneyReceivedCreditsTheLineAndOutputVat(): void {
		$lines = $this->journal()->lines([
			'type' => 5, 'mainLedgerId' => 'bank', 'inExVat' => 'in',
			'lines' => [['ledgerId' => 'rev', 'amount' => 1000, 'vatCode' => 'high-out']],
		]);
		$this->assertSame(['rev credit 826', 'vat-out credit 174', 'bank debit 1000'], self::flat($lines));
	}

	/**
	 * Payments settle an open item and carry no VAT line, whatever the VAT code.
	 *
	 * @return array<string,array{int,array<int,string>}>
	 */
	public static function payments(): array {
		return [
			'payment received' => [3, ['ar credit 12100', 'bank debit 12100']],
			'payment sent'     => [4, ['ar debit 12100', 'bank credit 12100']],
		];
	}

	/**
	 * @param int               $type     The booking type.
	 * @param array<int,string> $expected The flat lines.
	 *
	 * @return void
	 */
	#[DataProvider('payments')]
	public function testAPaymentCarriesNoVat(int $type, array $expected): void {
		$lines = $this->journal()->lines([
			'type' => $type, 'mainLedgerId' => 'bank', 'inExVat' => 'in',
			'lines' => [['ledgerId' => 'ar', 'amount' => 12100, 'vatCode' => 'high-out']],
		]);
		$this->assertSame($expected, self::flat($lines));
	}

	/**
	 * Reverse charge nets to zero.
	 *
	 * @return void
	 */
	public function testReverseChargeNetsToZero(): void {
		$lines = $this->journal()->lines([
			'type' => 1, 'mainLedgerId' => 'ap', 'inExVat' => 'in',
			'lines' => [['ledgerId' => 'cost', 'amount' => 10000, 'vatCode' => 'rc-eu']],
		]);
		$this->assertSame(['cost debit 10000', 'vat-in debit 2100', 'vat-rc credit 2100', 'ap credit 10000'], self::flat($lines));
	}

	/**
	 * A zero rate line has no vat line.
	 *
	 * @return void
	 */
	public function testAZeroRateLineHasNoVatLine(): void {
		$lines = $this->journal()->lines([
			'type' => 2, 'mainLedgerId' => 'ar', 'inExVat' => 'ex',
			'lines' => [['ledgerId' => 'export', 'amount' => 5000, 'vatCode' => 'zero']],
		]);
		$this->assertSame(['export credit 5000', 'ar debit 5000'], self::flat($lines));
	}

	/**
	 * A balanced memorial keeps its own sides.
	 *
	 * @return void
	 */
	public function testABalancedMemorialKeepsItsOwnSides(): void {
		$lines = $this->journal()->lines([
			'type' => 7,
			'lines' => [
				['ledgerId' => 'cost', 'amount' => 10000, 'side' => 'debit'],
				['ledgerId' => 'accrual', 'amount' => 10000, 'side' => 'credit'],
			],
		]);
		$this->assertSame(['cost debit 10000', 'accrual credit 10000'], self::flat($lines));
	}

	/**
	 * An unbalanced memorial is refused with both totals.
	 *
	 * @return void
	 */
	public function testAnUnbalancedMemorialIsRefusedWithBothTotals(): void {
		try {
			$this->journal()->lines([
				'type' => 7,
				'lines' => [
					['ledgerId' => 'cost', 'amount' => 10000, 'side' => 'debit'],
					['ledgerId' => 'accrual', 'amount' => 9999, 'side' => 'credit'],
				],
			]);
			$this->fail('An unbalanced entry must be refused.');
		} catch (UnbalancedJournalException $e) {
			$this->assertSame([10000, 9999], [$e->debit, $e->credit]);
			$this->assertStringContainsString('debit 10000 cents, credit 9999 cents', $e->getMessage());
		}
	}

	/**
	 * An unknown vat code is refused.
	 *
	 * @return void
	 */
	public function testAnUnknownVatCodeIsRefused(): void {
		$this->expectException(InvalidArgumentException::class);
		$this->journal()->lines([
			'type' => 2, 'mainLedgerId' => 'ar',
			'lines' => [['ledgerId' => 'rev', 'amount' => 100, 'vatCode' => 'nope']],
		]);
	}

	/**
	 * Every type fixes its sides.
	 *
	 * @return void
	 */
	public function testEveryTypeFixesItsSides(): void {
		$sides = array_map(static fn (BookingType $t): array => [$t->mainSide(), $t->lineSide(), $t->carriesVat()], BookingType::cases());
		$this->assertSame([
			['credit', 'debit', true],
			['debit', 'credit', true],
			['debit', 'credit', false],
			['credit', 'debit', false],
			['debit', 'credit', true],
			['credit', 'debit', true],
			[null, null, true],
		], $sides);
	}

	/**
	 * Vat is rounded half away from zero per line.
	 *
	 * @return void
	 */
	public function testVatIsRoundedHalfAwayFromZeroPerLine(): void {
		$this->assertSame([50, 11], VatSplit::excluding(50, 21));
		$this->assertSame([1000, 0], VatSplit::excluding(1000, 0));
		$this->assertSame([10000, 2100], VatSplit::including(12100, 21));
		$this->assertSame([92, 8], VatSplit::including(100, 9));
	}
	/**
	 * A line's carry and the booking's main carry reach their journal lines; the VAT line names its code.
	 *
	 * @return void
	 */
	public function testCarriedFieldsReachTheirJournalLines(): void {
		$lines = $this->journal()->lines([
			'type' => 2, 'mainLedgerId' => 'ar', 'inExVat' => 'ex',
			'mainCarry' => ['accountNumber' => '1300', 'subLedgerType' => 'customer', 'subLedgerRef' => 'c-1'],
			'lines' => [[
				'ledgerId' => 'rev', 'amount' => 10000, 'vatCode' => 'high-out',
				'carry'    => ['accountNumber' => '8000', 'description' => 'Consultancy'],
			]],
		]);
		$this->assertSame([
			['accountNumber' => '8000', 'description' => 'Consultancy', 'ledgerId' => 'rev', 'side' => 'credit', 'amount' => 10000],
			['vatCode' => 'high-out', 'ledgerId' => 'vat-out', 'side' => 'credit', 'amount' => 2100],
			['accountNumber' => '1300', 'subLedgerType' => 'customer', 'subLedgerRef' => 'c-1', 'ledgerId' => 'ar', 'side' => 'debit', 'amount' => 12100],
		], $lines);
	}

	/**
	 * A carry cannot move a line: the ledger, side and amount stay the journal's own.
	 *
	 * @return void
	 */
	public function testACarryCannotOverrideTheLedgerSideOrAmount(): void {
		$lines = $this->journal()->lines([
			'type' => 6, 'mainLedgerId' => 'bank', 'inExVat' => 'ex',
			'lines' => [['ledgerId' => 'cost', 'amount' => 1000, 'carry' => ['ledgerId' => 'elsewhere', 'side' => 'credit', 'amount' => 1]]],
		]);
		$this->assertSame(['cost debit 1000', 'bank credit 1000'], self::flat($lines));
	}

	/**
	 * Reverse charge: both generated VAT lines name the code they came from; a non-array carry adds nothing.
	 *
	 * @return void
	 */
	public function testReverseChargeVatLinesBothNameTheirCode(): void {
		$lines = $this->journal()->lines([
			'type' => 1, 'mainLedgerId' => 'ap', 'inExVat' => 'ex',
			'lines' => [['ledgerId' => 'cost', 'amount' => 1000, 'vatCode' => 'rc-eu', 'carry' => 'not-an-array']],
		]);
		$this->assertSame(['cost', null], [$lines[0]['ledgerId'], ($lines[0]['vatCode'] ?? null)]);
		$this->assertSame(['rc-eu', 'rc-eu'], [$lines[1]['vatCode'], $lines[2]['vatCode']]);
		$this->assertSame(['vat-in debit 210', 'vat-rc credit 210'], self::flat([$lines[1], $lines[2]]));
	}
}
