<?php

/**
 * ExemptLeaseReclassificationTest — an extended short-term lease loses its exemption and its postings are reversed.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Service;

use OCA\Shillinq\Service\ExemptLeaseReclassification;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Covers OCA\Shillinq\Service\ExemptLeaseReclassification.
 */
#[CoversClass(ExemptLeaseReclassification::class)]
final class ExemptLeaseReclassificationTest extends TestCase {

	/**
	 * Only a short-term-exempt lease extended past 12 months loses its exemption.
	 *
	 * @return void
	 */
	public function testExtensionPastTwelveMonthsEndsTheShortTermExemption(): void {
		$reclass = new ExemptLeaseReclassification();

		self::assertTrue(condition: $reclass->endsExemption(lease: ['classification' => 'short-term-exempt'], newTermMonths: 30));
		self::assertFalse(condition: $reclass->endsExemption(lease: ['classification' => 'short-term-exempt'], newTermMonths: 12));
		self::assertFalse(condition: $reclass->endsExemption(lease: ['classification' => 'low-value-exempt'], newTermMonths: 30));
		self::assertFalse(condition: $reclass->endsExemption(lease: ['classification' => 'IFRS16-capitalised'], newTermMonths: 30));
	}//end testExtensionPastTwelveMonthsEndsTheShortTermExemption()

	/**
	 * Scenario: each booked exempt-expense entry gets a reversal that swaps its sides, dated on the extension date.
	 *
	 * @return void
	 */
	public function testReversalsSwapTheSidesOfEachBookedEntry(): void {
		$booked = [
			'journalNumber'    => 'LSE-abc',
			'entryDate'        => '2024-02-01',
			'description'      => 'IFRS 16 short-term-exempt lease expense VH-1 (2024-02)',
			'administrationId' => 'adm-1',
			'lines'            => [
				['accountNumber' => '4410', 'side' => 'debit', 'amount' => 500.0],
				['accountNumber' => '1020', 'side' => 'credit', 'amount' => 500.0],
			],
		];

		$reversals = (new ExemptLeaseReclassification())->reversals(journals: [$booked, $booked], date: '2024-06-15');

		self::assertCount(expectedCount: 2, haystack: $reversals);
		[$debit, $credit] = $reversals[0]['lines'];
		self::assertSame(expected: ['4410', 'credit', 500.0], actual: [$debit['accountNumber'], $debit['side'], $debit['amount']]);
		self::assertSame(expected: ['1020', 'debit', 500.0], actual: [$credit['accountNumber'], $credit['side'], $credit['amount']]);
		self::assertSame(expected: 'REV-LSE-abc', actual: $reversals[0]['journalNumber']);
		self::assertSame(expected: '2024-06-15', actual: $reversals[0]['entryDate']);
		self::assertSame(expected: 'adm-1', actual: $reversals[0]['administrationId']);
		self::assertStringStartsWith(prefix: 'Reversal: ', string: $reversals[0]['description']);
	}//end testReversalsSwapTheSidesOfEachBookedEntry()
}//end class
