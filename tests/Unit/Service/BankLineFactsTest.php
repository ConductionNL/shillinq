<?php

/**
 * BankLineFactsTest — bank line facts normalise a statement line for matching.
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

use OCA\Shillinq\Service\BankLineFacts;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Covers OCA\Shillinq\Service\BankLineFacts.
 */
#[CoversClass(BankLineFacts::class)]
final class BankLineFactsTest extends TestCase {

	/**
	 * Line values are read as strings and the amount is made absolute.
	 *
	 * @return void
	 */
	public function testLineValuesAreReadAndAmountMadeAbsolute(): void {
		$facts = new BankLineFacts(
			line: [
				'amount' => '-12.50',
				'reference' => 'INV-1',
				'narrative' => 'Payment',
				'counterpartyName' => 'Acme',
				'counterpartyIban' => 'NL91ABNA0417164300',
				'valueDate' => '2026-12-01',
			],
			anchorDate: '2026-11-30'
		);

		self::assertSame(expected: 12.5, actual: $facts->absAmount);
		self::assertSame(expected: 'INV-1', actual: $facts->reference);
		self::assertSame(expected: 'Payment', actual: $facts->narrative);
		self::assertSame(expected: 'Acme', actual: $facts->counterpartyName);
		self::assertSame(expected: 'NL91ABNA0417164300', actual: $facts->counterpartyIban);
		self::assertSame(expected: '2026-12-01', actual: $facts->valueDate);
		self::assertSame(expected: '2026-11-30', actual: $facts->anchorDate);
		self::assertTrue(condition: $facts->hasDateWindowDates());
		self::assertSame(expected: 'INV-1', actual: $facts->referenceOrNarrative());
	}//end testLineValuesAreReadAndAmountMadeAbsolute()

	/**
	 * An empty line gives a zero amount and empty strings.
	 *
	 * @return void
	 */
	public function testMissingValuesDefaultToEmpty(): void {
		$facts = new BankLineFacts(line: [], anchorDate: null);

		self::assertSame(expected: 0.0, actual: $facts->absAmount);
		self::assertSame(expected: '', actual: $facts->reference);
		self::assertSame(expected: '', actual: $facts->valueDate);
		self::assertNull(actual: $facts->anchorDate);
		self::assertSame(expected: '', actual: $facts->referenceOrNarrative());
	}//end testMissingValuesDefaultToEmpty()

	/**
	 * The date window needs a non-empty anchor and a value date.
	 *
	 * @return void
	 */
	public function testDateWindowNeedsBothDates(): void {
		self::assertFalse(condition: (new BankLineFacts(line: ['valueDate' => '2026-12-01'], anchorDate: null))->hasDateWindowDates());
		self::assertFalse(condition: (new BankLineFacts(line: ['valueDate' => '2026-12-01'], anchorDate: ''))->hasDateWindowDates());
		self::assertFalse(condition: (new BankLineFacts(line: [], anchorDate: '2026-12-01'))->hasDateWindowDates());
	}//end testDateWindowNeedsBothDates()

	/**
	 * Without a reference the narrative is used.
	 *
	 * @return void
	 */
	public function testNarrativeIsUsedWithoutReference(): void {
		$facts = new BankLineFacts(line: ['narrative' => 'Invoice 42'], anchorDate: null);

		self::assertSame(expected: 'Invoice 42', actual: $facts->referenceOrNarrative());
	}//end testNarrativeIsUsedWithoutReference()
}//end class
