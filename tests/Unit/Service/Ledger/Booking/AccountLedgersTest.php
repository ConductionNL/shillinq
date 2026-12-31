<?php

/**
 * Unit tests for AccountLedgers.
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
use OCA\Shillinq\Service\Ledger\Booking\MappedPostingLines;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * An account number resolves to exactly one ledger identity, or is refused by name.
 *
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 */
#[CoversClass(AccountLedgers::class)]
#[UsesClass(MappedPostingLines::class)]
final class AccountLedgersTest extends TestCase {

	/**
	 * Synthetic accounts: 1600 is carried by two ledgers.
	 *
	 * @return AccountLedgers
	 */
	private static function ledgers(): AccountLedgers {
		return new AccountLedgers([
			['id' => 'acc-1300', 'accountNumber' => '1300'],
			['uuid' => 'acc-8000', 'accountNumber' => ' 8000 '],
			['id' => 'acc-1600-a', 'accountNumber' => '1600'],
			['id' => 'acc-1600-b', 'accountNumber' => '1600'],
			['id' => 'acc-1300', 'accountNumber' => '1300'],
			['id' => 'no-number'],
			['accountNumber' => '9999'],
		]);
	}

	/**
	 * A number one account carries gives that account's identity; the same account twice is still one.
	 *
	 * @return void
	 */
	public function testANumberGivesItsAccountsIdentity(): void {
		$this->assertSame('acc-1300', self::ledgers()->ledgerIdOf('1300'));
		$this->assertSame('acc-8000', self::ledgers()->ledgerIdOf('8000 '));
	}

	/**
	 * A shared number is refused naming both ledgers.
	 *
	 * @return void
	 */
	public function testASharedNumberIsRefusedNamingBothLedgers(): void {
		$this->expectException(DomainException::class);
		$this->expectExceptionMessage('Account number 1600 is shared by acc-1600-a, acc-1600-b');
		self::ledgers()->ledgerIdOf('1600');
	}

	/**
	 * A number no account carries, also one without an identity, is refused naming it.
	 *
	 * @return void
	 */
	public function testAnUnknownNumberIsRefusedNamingIt(): void {
		$this->expectException(DomainException::class);
		$this->expectExceptionMessage('No account carries number 9999.');
		self::ledgers()->ledgerIdOf('9999');
	}

	/**
	 * A line that names its ledger posts on it although its number is shared.
	 *
	 * @return void
	 */
	public function testALineNamingItsLedgerPostsOnItWhereTheNumberIsShared(): void {
		$lines = new MappedPostingLines(ledgers: self::ledgers());

		$this->assertSame('acc-1600-b', $lines->ledgerOf(['accountNumber' => '1600', 'ledgerId' => ' acc-1600-b ']));
		$this->assertSame('acc-1300', $lines->ledgerOf(['accountNumber' => '1300']));
		$this->assertSame('acc-1300', $lines->ledgerOf(['accountNumber' => '1300', 'ledgerId' => '']));
	}

	/**
	 * A shared number without a named ledger is still refused.
	 *
	 * @return void
	 */
	public function testASharedNumberWithoutANamedLedgerIsStillRefused(): void {
		$lines = new MappedPostingLines(ledgers: self::ledgers());

		$this->expectException(DomainException::class);
		$lines->ledgerOf(['accountNumber' => '1600']);
	}

	/**
	 * A named ledger that carries another number is refused instead of taking the line.
	 *
	 * @return void
	 */
	public function testANamedLedgerOfAnotherNumberIsRefused(): void {
		$lines = new MappedPostingLines(ledgers: self::ledgers());

		$this->expectException(DomainException::class);
		$this->expectExceptionMessage('Ledger acc-1300 does not carry account number 1600.');
		$lines->ledgerOf(['accountNumber' => '1600', 'ledgerId' => 'acc-1300']);
	}

	/**
	 * A named ledger that does not exist is refused.
	 *
	 * @return void
	 */
	public function testAnUnknownNamedLedgerIsRefused(): void {
		$lines = new MappedPostingLines(ledgers: self::ledgers());

		$this->expectException(DomainException::class);
		$this->expectExceptionMessage('No account has identity acc-gone.');
		$lines->ledgerOf(['accountNumber' => '1600', 'ledgerId' => 'acc-gone']);
	}
}
