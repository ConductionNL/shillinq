<?php

/**
 * Unit tests for the booking type enum.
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
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Service\Ledger\Booking;

use OCA\Shillinq\Service\Ledger\Booking\BookingType;
use OCA\Shillinq\Service\Ledger\Booking\JournalBalance;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Each booking type names the side its main line lands on, the opposite side for its
 * other lines, and whether it carries VAT.
 */
#[CoversClass(BookingType::class)]
final class BookingTypeTest extends TestCase {

	/**
	 * Every booking type with its main side, line side and VAT flag.
	 *
	 * @return array<string, array{0: BookingType, 1: ?string, 2: ?string, 3: bool}>
	 */
	public static function typeProvider(): array {
		return [
			'invoice received' => [BookingType::InvoiceReceived, JournalBalance::CREDIT, JournalBalance::DEBIT, true],
			'invoice sent'     => [BookingType::InvoiceSent, JournalBalance::DEBIT, JournalBalance::CREDIT, true],
			'payment received' => [BookingType::PaymentReceived, JournalBalance::DEBIT, JournalBalance::CREDIT, false],
			'payment sent'     => [BookingType::PaymentSent, JournalBalance::CREDIT, JournalBalance::DEBIT, false],
			'money received'   => [BookingType::MoneyReceived, JournalBalance::DEBIT, JournalBalance::CREDIT, true],
			'money spent'      => [BookingType::MoneySpent, JournalBalance::CREDIT, JournalBalance::DEBIT, true],
			'memorial'         => [BookingType::Memorial, null, null, true],
		];
	}//end typeProvider()

	/**
	 * The main side, the line side and the VAT flag follow the type.
	 *
	 * @param BookingType $type     The booking type.
	 * @param string|null $main     The expected main side.
	 * @param string|null $line     The expected line side.
	 * @param bool        $carriesVat Whether the type carries VAT.
	 *
	 * @return void
	 */
	#[DataProvider('typeProvider')]
	public function testSidesAndVatFollowTheType(BookingType $type, ?string $main, ?string $line, bool $carriesVat): void {
		$this->assertSame(expected: $main, actual: $type->mainSide());
		$this->assertSame(expected: $line, actual: $type->lineSide());
		$this->assertSame(expected: $carriesVat, actual: $type->carriesVat());
	}//end testSidesAndVatFollowTheType()

	/**
	 * The stored integer of each type maps back to the same case, and an unknown one is refused.
	 *
	 * @return void
	 */
	public function testIntegerValuesRoundTrip(): void {
		foreach (BookingType::cases() as $case) {
			$this->assertSame(expected: $case, actual: BookingType::from($case->value));
		}

		$this->assertSame(expected: 7, actual: count(BookingType::cases()));
		$this->assertNull(actual: BookingType::tryFrom(8));
	}//end testIntegerValuesRoundTrip()
}//end class
