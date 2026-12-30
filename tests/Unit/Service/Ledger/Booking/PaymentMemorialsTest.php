<?php

/**
 * Tests for PaymentMemorials: hand-booked payment memorials in open periods.
 *
 * @category Test
 * @package  OCA\\Shillinq\\Tests\\Unit\\Service\\Ledger\\Booking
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

use OCA\Shillinq\Service\Ledger\Booking\PaymentMemorials;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Only a posted memorial booked by hand, bank against a control account, in an open period is listed.
 *
 * @spec openspec/changes/ledger-booking-types/tasks.md#task-8
 */
#[CoversClass(PaymentMemorials::class)]
final class PaymentMemorialsTest extends TestCase {

	/**
	 * Open in September, closed in August.
	 *
	 * @var list<array<string,string>>
	 */
	private const PERIODS = [
		['state' => 'closed', 'startDate' => '2026-08-01', 'endDate' => '2026-08-31'],
		['state' => 'open', 'startDate' => '2026-09-01', 'endDate' => '2026-09-30'],
		['state' => 'closing', 'startDate' => '2026-10-01', 'endDate' => '2026-10-31'],
	];

	/**
	 * A receipt and a payment by hand are listed, oldest first, with the bank line's amount.
	 *
	 * @return void
	 */
	public function testAHandBookedPaymentInAnOpenPeriodIsListed(): void {
		$rows = self::scan()->inOpenPeriods(
			entries: [self::entry(id: 'je-2', date: '2026-10-02', control: '1600'), self::entry(id: 'je-1', date: '2026-09-15', control: '1300')],
			periods: self::PERIODS
		);

		$this->assertSame(
			[
				['id' => 'je-1', 'journalNumber' => 'MEM-je-1', 'entryDate' => '2026-09-15', 'bankAccount' => '1100', 'controlAccount' => '1300', 'amount' => 121.0],
				['id' => 'je-2', 'journalNumber' => 'MEM-je-2', 'entryDate' => '2026-10-02', 'bankAccount' => '1100', 'controlAccount' => '1600', 'amount' => 121.0],
			],
			$rows
		);
	}

	/**
	 * A closed period, a posting rule's entry, a draft and a recurring entry are left out.
	 *
	 * @return void
	 */
	public function testEntriesThePostingWouldNotDoubleAreLeftOut(): void {
		$entries = [
			self::entry(id: 'closed', date: '2026-08-15', control: '1300'),
			self::entry(id: 'bank', date: '2026-09-15', control: '1300', extra: ['sourceApp' => 'bank']),
			self::entry(id: 'draft', date: '2026-09-15', control: '1300', extra: ['state' => 'draft']),
			self::entry(id: 'recurring', date: '2026-09-15', control: '1300', extra: ['journalType' => 'recurring']),
			self::entry(id: 'no-period', date: '2027-01-15', control: '1300'),
		];

		$this->assertSame([], self::scan()->inOpenPeriods(entries: $entries, periods: self::PERIODS));
	}

	/**
	 * A bank line against a cost account, or a control account without the bank, is no payment.
	 *
	 * @return void
	 */
	public function testAnEntryWithoutBankAndControlAccountIsNoPayment(): void {
		$entries = [self::entry(id: 'cost', date: '2026-09-15', control: '4500'), self::entry(id: 'netting', date: '2026-09-15', control: '1300', bank: '1600')];

		$this->assertSame([], self::scan()->inOpenPeriods(entries: $entries, periods: self::PERIODS));
	}

	/**
	 * A control account that is also the bank's ledger counts as the bank, so a cost paid from it is no payment.
	 *
	 * @return void
	 */
	public function testAControlAccountThatIsTheBankCountsAsTheBank(): void {
		$scan = new PaymentMemorials(bankAccounts: ['1100'], controlAccounts: ['1100', '1300']);

		$this->assertSame([], $scan->inOpenPeriods(entries: [self::entry(id: 'cost', date: '2026-09-15', control: '4500')], periods: self::PERIODS));
	}

	/**
	 * A period without an end date runs on, and a missing journal type reads as manual.
	 *
	 * @return void
	 */
	public function testAnOpenEndedPeriodAndAMissingTypeCount(): void {
		$entry = self::entry(id: 'je-3', date: '2027-03-01', control: '1300');
		unset($entry['journalType']);

		$rows = self::scan()->inOpenPeriods(entries: [$entry], periods: [['startDate' => '2027-01-01']]);

		$this->assertSame(['je-3'], array_column($rows, 'id'));
	}

	/**
	 * The scan with bank 1100 and control accounts 1300 and 1600.
	 *
	 * @return PaymentMemorials
	 */
	private static function scan(): PaymentMemorials {
		return new PaymentMemorials(bankAccounts: ['1100'], controlAccounts: ['1300', '1600']);
	}

	/**
	 * A posted manual memorial, bank debited against the given account.
	 *
	 * @param string              $id      The entry id.
	 * @param string              $date    The entry date.
	 * @param string              $control The counter account.
	 * @param string              $bank    The bank side's account.
	 * @param array<string,mixed> $extra   Fields to override.
	 *
	 * @return array<string,mixed>
	 */
	private static function entry(string $id, string $date, string $control, string $bank = '1100', array $extra = []): array {
		return array_merge(
			[
				'id' => $id, 'journalNumber' => 'MEM-'.$id, 'entryDate' => $date.'T00:00:00+00:00', 'journalType' => 'manual', 'state' => 'posted',
				'lines' => [['accountNumber' => $bank, 'side' => 'debit', 'amount' => 121.0], ['accountNumber' => $control, 'side' => 'credit', 'amount' => 121.0]],
			],
			$extra
		);
	}
}
