<?php

/**
 * Unit tests for the VIES shape check of a VAT identifier.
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

use OCA\Shillinq\Standards\Support\VatIdShape;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Covers the country prefix list and the well-formed check.
 */
#[CoversClass(VatIdShape::class)]
final class VatIdShapeTest extends TestCase {
	/**
	 * Identifiers with an EU prefix and a body of at least two characters pass.
	 *
	 * @param string $vatId The identifier.
	 *
	 * @return void
	 */
	#[DataProvider('wellFormedProvider')]
	public function testAcceptsWellFormedIdentifiers(string $vatId): void {
		$this->assertTrue(condition: VatIdShape::isWellFormed($vatId));
	}//end testAcceptsWellFormedIdentifiers()

	/**
	 * Identifiers that are too short, have no EU prefix or carry no body fail.
	 *
	 * @param string $vatId The identifier.
	 *
	 * @return void
	 */
	#[DataProvider('malformedProvider')]
	public function testRejectsMalformedIdentifiers(string $vatId): void {
		$this->assertFalse(condition: VatIdShape::isWellFormed($vatId));
	}//end testRejectsMalformedIdentifiers()

	/**
	 * Greece uses EL, Northern Ireland XI, and both are in the prefix list.
	 *
	 * @return void
	 */
	public function testListsTheGreekAndNorthernIrishPrefixes(): void {
		$this->assertContains(needle: 'EL', haystack: VatIdShape::PREFIXES);
		$this->assertContains(needle: 'XI', haystack: VatIdShape::PREFIXES);
		$this->assertNotContains(needle: 'GB', haystack: VatIdShape::PREFIXES);
	}//end testListsTheGreekAndNorthernIrishPrefixes()

	/**
	 * Well-formed identifiers.
	 *
	 * @return array<string, array<int, string>>
	 */
	public static function wellFormedProvider(): array {
		return [
			'dutch'                     => ['NL123456789B01'],
			'lowercase is normalised'   => ['nl123456789b01'],
			'spaces and dots dropped'   => ['NL 1234.56.789 B01'],
			'greek alias'               => ['EL123456789'],
			'northern ireland'          => ['XI123456789'],
			'shortest accepted'         => ['DE12'],
			'letters in the body'       => ['IEABCDE'],
		];
	}//end wellFormedProvider()

	/**
	 * Malformed identifiers.
	 *
	 * @return array<string, array<int, string>>
	 */
	public static function malformedProvider(): array {
		return [
			'empty'                    => [''],
			'too short'                => ['NL1'],
			'prefix only'              => ['NL'],
			'non EU prefix'            => ['GB123456789'],
			'no prefix'                => ['123456789'],
			'only punctuation'         => ['--  ..'],
			'prefix hidden by symbols' => ['1NL23456789'],
		];
	}//end malformedProvider()
}//end class
