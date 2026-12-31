<?php

/**
 * Journal Posting Rows test
 *
 * Journal lines become posting rows in cents: a main line keeps its own
 * account, a generated VAT line gets its ledger's account number, the
 * document's label and the stamp of its code's tariff.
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
 * @spec openspec/changes/ledger-booking-types/tasks.md#task-8
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Service\Ledger\Booking;

use DomainException;
use OCA\Shillinq\Service\Ledger\Booking\AccountLedgers;
use OCA\Shillinq\Service\Ledger\Booking\JournalPostingRows;
use OCA\Shillinq\Service\Vat\VatLineStamper;
use OCA\Shillinq\Tests\Unit\Service\Support\InMemoryObjectServiceStub;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * Journal lines as posting rows.
 *
 * @spec openspec/changes/ledger-booking-types/tasks.md#task-8
 */
#[CoversClass(JournalPostingRows::class)]
#[UsesClass(AccountLedgers::class)]
#[UsesClass(VatLineStamper::class)]
final class JournalPostingRowsTest extends TestCase {

	/**
	 * A line that already has its account keeps everything and only moves its amount to cents.
	 *
	 * @return void
	 */
	public function testAMainLineKeepsItsFieldsAndMovesTheAmountToCents(): void {
		$rows = $this->rows()->rows(lines: [
			['ledgerId' => 'l-1', 'side' => 'debit', 'amount' => '12345', 'accountNumber' => '4000', 'description' => 'Goods'],
		]);

		$this->assertSame(
			[['ledgerId' => 'l-1', 'side' => 'debit', 'accountNumber' => '4000', 'description' => 'Goods', 'cents' => 12345]],
			$rows
		);
	}//end testAMainLineKeepsItsFieldsAndMovesTheAmountToCents()

	/**
	 * A generated VAT line gets its account number, the label and the stamp of its code's tariff; an input code is a purchase stamp.
	 *
	 * @return void
	 */
	public function testAVatLineGetsItsAccountLabelAndTariffStamp(): void {
		$rows = $this->rows()->rows(lines: [
			['ledgerId' => 'l-vat', 'side' => 'debit', 'amount' => 2100, 'vatCode' => 'IN21'],
		]);

		$this->assertSame(
			[
				'ledgerId'      => 'l-vat',
				'side'          => 'debit',
				'vatCode'       => 'IN21',
				'accountNumber' => '1520',
				'description'   => 'Invoice F-1 VAT',
				'stamp'         => 'vat:high:purchase',
				'cents'         => 2100,
			],
			$rows[0]
		);
	}//end testAVatLineGetsItsAccountLabelAndTariffStamp()

	/**
	 * An output code is stamped as a sale.
	 *
	 * @return void
	 */
	public function testAnOutputCodeIsStampedAsASale(): void {
		$rows = $this->rows()->rows(lines: [
			['ledgerId' => 'l-vat', 'side' => 'credit', 'amount' => 900, 'vatCode' => 'OUT9'],
		]);

		$this->assertSame('vat:low:sale', $rows[0]['stamp']);
		$this->assertSame('credit', $rows[0]['side']);
	}//end testAnOutputCodeIsStampedAsASale()

	/**
	 * The owed line of a reverse charge is described as such and stamped in the box of the tariff that owes it.
	 *
	 * @return void
	 */
	public function testTheOwedLineOfAReverseChargeIsStampedAsOwed(): void {
		$rows = $this->rows()->rows(lines: [
			['ledgerId' => 'l-owed', 'side' => 'credit', 'amount' => 2100, 'vatCode' => 'RC'],
		]);

		$this->assertSame('1530', $rows[0]['accountNumber']);
		$this->assertSame('Invoice F-1 reverse-charged VAT owed', $rows[0]['description']);
		$this->assertSame('owed:high', $rows[0]['stamp']);
		$this->assertSame(2100, $rows[0]['cents']);
	}//end testTheOwedLineOfAReverseChargeIsStampedAsOwed()

	/**
	 * A VAT line on a ledger no account carries is refused.
	 *
	 * @return void
	 */
	public function testAVatLineOnAnUnknownLedgerIsRefused(): void {
		$this->expectException(DomainException::class);
		$this->expectExceptionMessage('No account has identity l-missing.');

		$this->rows()->rows(lines: [['ledgerId' => 'l-missing', 'side' => 'debit', 'amount' => 1, 'vatCode' => 'IN21']]);
	}//end testAVatLineOnAnUnknownLedgerIsRefused()

	/**
	 * Several lines come out in order, reindexed from zero.
	 *
	 * @return void
	 */
	public function testTheRowsKeepTheOrderOfTheLines(): void {
		$rows = $this->rows()->rows(lines: [
			5 => ['ledgerId' => 'a', 'side' => 'debit', 'amount' => 1, 'accountNumber' => '1'],
			9 => ['ledgerId' => 'b', 'side' => 'credit', 'amount' => 2, 'accountNumber' => '2'],
		]);

		$this->assertSame([0, 1], array_keys($rows));
		$this->assertSame([1, 2], array_column($rows, 'cents'));
	}//end testTheRowsKeepTheOrderOfTheLines()

	/**
	 * Build the rows over two VAT ledgers, three VAT codes and a stamper that names what it was asked for.
	 *
	 * @return JournalPostingRows
	 */
	private function rows(): JournalPostingRows {
		$stamper = new class(new InMemoryObjectServiceStub(), 'reg') extends VatLineStamper {

			/**
			 * Name the tariff and side asked for.
			 *
			 * @param string $code     The tariff code.
			 * @param string $kind     Unused.
			 * @param bool   $purchase Whether it is a purchase.
			 *
			 * @return array<string,string>
			 */
			public function stamp(string $code, string $kind, bool $purchase): array {
				return ['stamp' => $kind.':'.$code.':'.($purchase ? 'purchase' : 'sale')];
			}//end stamp()

			/**
			 * Name the tariff that owes.
			 *
			 * @param string $code The tariff code.
			 *
			 * @return array<string,string>
			 */
			public function stampOwed(string $code): array {
				return ['stamp' => 'owed:'.$code];
			}//end stampOwed()
		};

		return new JournalPostingRows(
			stamper: $stamper,
			context: [
				'label'   => 'Invoice F-1',
				'ledgers' => new AccountLedgers(accounts: [
					['id' => 'l-vat', 'accountNumber' => '1520'],
					['id' => 'l-owed', 'accountNumber' => '1530'],
				]),
				'codes'   => [
					'IN21' => ['tariffCode' => 'high', 'direction' => 'input'],
					'OUT9' => ['tariffCode' => 'low', 'direction' => 'output'],
					'RC'   => ['tariffCode' => 'high', 'direction' => 'input', 'reverseChargeLedgerId' => 'l-owed'],
				],
			]
		);
	}//end rows()
}//end class
