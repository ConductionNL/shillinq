<?php

/**
 * Unit tests for the ReadsVatFields field readers.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Standards\Support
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

namespace OCA\Shillinq\Tests\Unit\Standards\Support;

use OCA\Shillinq\Standards\Support\ReadsVatFields;
use PHPUnit\Framework\TestCase;

/**
 * A check provider stand-in exposing the trait's readers.
 */
final class VatFieldsProbe {
	use ReadsVatFields;

	/**
	 * Call one of the trait's readers.
	 *
	 * @param string            $reader The reader name.
	 * @param array<int, mixed> $args   Its arguments.
	 *
	 * @return mixed
	 */
	public static function read(string $reader, mixed ...$args): mixed {
		return self::$reader(...$args);
	}//end read()
}//end class

/**
 * @covers \OCA\Shillinq\Standards\Support\ReadsVatFields
 */
final class ReadsVatFieldsTest extends TestCase {

	/**
	 * A numeric value counts as present, text and a missing key do not.
	 *
	 * @return void
	 */
	public function testNumericPresentNeedsAKeyHoldingANumber(): void {
		$this->assertTrue(VatFieldsProbe::read('numericPresent', ['a' => 0], 'a'));
		$this->assertTrue(VatFieldsProbe::read('numericPresent', ['a' => '12.50'], 'a'));
		$this->assertFalse(VatFieldsProbe::read('numericPresent', ['a' => 'n/a'], 'a'));
		$this->assertFalse(VatFieldsProbe::read('numericPresent', ['a' => null], 'a'));
		$this->assertFalse(VatFieldsProbe::read('numericPresent', [], 'a'));
	}//end testNumericPresentNeedsAKeyHoldingANumber()

	/**
	 * A numeric value is read as a float; anything else reads as zero.
	 *
	 * @return void
	 */
	public function testNumericOrZeroReadsNumbersAndDefaultsToZero(): void {
		$this->assertSame(12.5, VatFieldsProbe::read('numericOrZero', ['a' => '12.5'], 'a'));
		$this->assertSame(-3.0, VatFieldsProbe::read('numericOrZero', ['a' => -3], 'a'));
		$this->assertSame(0.0, VatFieldsProbe::read('numericOrZero', ['a' => 'x'], 'a'));
		$this->assertSame(0.0, VatFieldsProbe::read('numericOrZero', [], 'a'));
	}//end testNumericOrZeroReadsNumbersAndDefaultsToZero()

	/**
	 * Booleans pass through; the strings 1, true and yes (any case, trimmed) are true.
	 *
	 * @return void
	 */
	public function testTruthyAcceptsBooleansAndTheAffirmativeStrings(): void {
		$this->assertTrue(VatFieldsProbe::read('truthy', ['a' => true], 'a'));
		$this->assertFalse(VatFieldsProbe::read('truthy', ['a' => false], 'a'));
		foreach (['1', 'true', ' TRUE ', 'Yes'] as $value) {
			$this->assertTrue(VatFieldsProbe::read('truthy', ['a' => $value], 'a'), $value);
		}

		foreach (['0', 'no', 'false', '', 'ja'] as $value) {
			$this->assertFalse(VatFieldsProbe::read('truthy', ['a' => $value], 'a'), $value);
		}

		$this->assertFalse(VatFieldsProbe::read('truthy', [], 'a'));
	}//end testTruthyAcceptsBooleansAndTheAffirmativeStrings()

	/**
	 * A key is present when it holds more than whitespace; a date also has to parse.
	 *
	 * @return void
	 */
	public function testPresentAndIsDateRejectBlankValues(): void {
		$this->assertTrue(VatFieldsProbe::read('present', ['a' => 'x'], 'a'));
		$this->assertTrue(VatFieldsProbe::read('present', ['a' => 0], 'a'));
		$this->assertFalse(VatFieldsProbe::read('present', ['a' => '   '], 'a'));
		$this->assertFalse(VatFieldsProbe::read('present', [], 'a'));

		$this->assertTrue(VatFieldsProbe::read('isDate', ['a' => '2026-12-26'], 'a'));
		$this->assertFalse(VatFieldsProbe::read('isDate', ['a' => 'not a date'], 'a'));
		$this->assertFalse(VatFieldsProbe::read('isDate', ['a' => ''], 'a'));
		$this->assertFalse(VatFieldsProbe::read('isDate', [], 'a'));
	}//end testPresentAndIsDateRejectBlankValues()

	/**
	 * The VAT id shape check is delegated: a known prefix with a body passes, an unknown prefix does not.
	 *
	 * @return void
	 */
	public function testVatIdShapeOkDelegatesToTheShapeCheck(): void {
		$this->assertTrue(VatFieldsProbe::read('vatIdShapeOk', 'NL 8200.98.395.B01'));
		$this->assertFalse(VatFieldsProbe::read('vatIdShapeOk', 'US123456789'));
		$this->assertFalse(VatFieldsProbe::read('vatIdShapeOk', 'NL1'));
	}//end testVatIdShapeOkDelegatesToTheShapeCheck()

}//end class
