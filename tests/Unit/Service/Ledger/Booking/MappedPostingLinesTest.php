<?php

/**
 * MappedPostingLinesTest — how a posting line is mapped to a ledger booking line, and how the booking context resolves accounts.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Service\Ledger\Booking
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/ledger-booking-types/tasks.md#task-8
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Service\Ledger\Booking;

use DomainException;
use OCA\Shillinq\Service\Ledger\Booking\AccountLedgers;
use OCA\Shillinq\Service\Ledger\Booking\BookingContext;
use OCA\Shillinq\Service\Ledger\Booking\MappedPostingLines;
use PHPUnit\Framework\TestCase;

/**
 * Covers OCA\Shillinq\Service\Ledger\Booking\MappedPostingLines and OCA\Shillinq\Service\Ledger\Booking\BookingContext.
 */
final class MappedPostingLinesTest extends TestCase {

	private function ledgers(): AccountLedgers {
		return new AccountLedgers([['id' => 'led-1100', 'accountNumber' => '1100'], ['id' => 'led-8000', 'accountNumber' => '8000']]);
	}

	public function testALineIsResolvedToTheLedgerOfItsAccountNumber(): void {
		$lines = new MappedPostingLines($this->ledgers());

		$this->assertSame('led-1100', $lines->ledgerOf(['accountNumber' => '1100']));
		$this->assertSame('led-8000', $lines->ledgerOf(['accountNumber' => ' 8000 ']));
	}

	public function testAnAccountNumberNoLedgerCarriesIsRefused(): void {
		$this->expectException(DomainException::class);
		$this->expectExceptionMessage('No account carries number 9999.');

		(new MappedPostingLines($this->ledgers()))->ledgerOf(['accountNumber' => '9999']);
	}

	public function testTheCarryKeepsEverythingButTheSideAndTheCents(): void {
		$carry = (new MappedPostingLines($this->ledgers()))->carry(['accountNumber' => '1100', 'side' => 'debit', 'cents' => 500, 'vatCode' => 'high']);

		$this->assertSame(['accountNumber' => '1100', 'vatCode' => 'high'], $carry);
	}

	public function testABookingLineHasTheLedgerAmountAndCarry(): void {
		$line = ['accountNumber' => '8000', 'side' => 'credit', 'cents' => '12100', 'vatCode' => 'high'];

		$booked = (new MappedPostingLines($this->ledgers()))->bookingLine($line, false);

		$this->assertSame(['ledgerId' => 'led-8000', 'amount' => 12100, 'carry' => ['accountNumber' => '8000', 'vatCode' => 'high']], $booked);
	}

	public function testABookingLineKeepsItsSideWhenAsked(): void {
		$line = ['accountNumber' => '1100', 'side' => 'debit', 'cents' => 12100];

		$booked = (new MappedPostingLines($this->ledgers()))->bookingLine($line, true);

		$this->assertSame('debit', $booked['side']);
		$this->assertSame('led-1100', $booked['ledgerId']);
	}

	public function testTheBookingContextNamesTheAccountOfARoleOrNone(): void {
		$context = new BookingContext([], ['accounts' => ['receivable' => '1100'], 'ledgers' => $this->ledgers()]);

		$this->assertSame('1100', $context->accountOf('receivable'));
		$this->assertSame('', $context->accountOf('unknown-role'));
	}

	public function testTheBookingContextResolvesALedgerThroughItsBooks(): void {
		$context = new BookingContext([], ['accounts' => [], 'ledgers' => $this->ledgers()]);

		$this->assertSame('led-8000', $context->ledgerOf('8000'));
	}
}
