<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Tests
 * @package  OCA\Shillinq\Tests\Unit\Budget
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/bookkeeping-programmabegroting/spec.md
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Budget;

use OCA\Shillinq\Budget\BbvParagraphType;
use PHPUnit\Framework\TestCase;

/**
 * The mandatory paragraph list and the missing-paragraph check.
 */
class BbvParagraphTypeTest extends TestCase {

	/**
	 * All seven types present: nothing is missing.
	 *
	 * @return void
	 */
	public function testNothingMissingWhenAllSevenPresent(): void {
		$rows = array_map(
			callback: static fn (string $type): array => ['type' => $type],
			array: array_reverse(array: BbvParagraphType::REQUIRED)
		);

		self::assertSame(expected: [], actual: BbvParagraphType::missing(rows: $rows));
	}//end testNothingMissingWhenAllSevenPresent()

	/**
	 * Missing types come back in BBV order, whatever order the rows have.
	 *
	 * @return void
	 */
	public function testMissingTypesInBbvOrder(): void {
		$rows = [['type' => 'financing'], ['type' => 'local-levies'], ['type' => 'land-policy'], ['type' => 'operations']];

		self::assertSame(
			expected: ['resilience', 'maintenance-of-capital-goods', 'affiliated-parties'],
			actual: BbvParagraphType::missing(rows: $rows)
		);
	}//end testMissingTypesInBbvOrder()

	/**
	 * The old Dutch type values and malformed rows do not count as present.
	 *
	 * @return void
	 */
	public function testOldDutchValuesAndMalformedRowsDoNotCount(): void {
		$rows = [['type' => 'lokaleHeffingen'], ['type' => 'grondbeleid'], 'resilience', ['type' => 7], []];

		self::assertSame(expected: BbvParagraphType::REQUIRED, actual: BbvParagraphType::missing(rows: $rows));
	}//end testOldDutchValuesAndMalformedRowsDoNotCount()

	/**
	 * The list matches the BudgetParagraph schema's type enum exactly.
	 *
	 * @return void
	 */
	public function testListMatchesSchemaEnum(): void {
		$path     = __DIR__.'/../../../lib/Settings/register.d/bookkeeping-programmabegroting.json';
		$fragment = json_decode(json: (string) file_get_contents(filename: $path), associative: true, flags: JSON_THROW_ON_ERROR);
		$enum     = $fragment['components']['schemas']['BudgetParagraph']['properties']['type']['enum'];

		self::assertSame(expected: BbvParagraphType::REQUIRED, actual: $enum);
	}//end testListMatchesSchemaEnum()
}//end class
