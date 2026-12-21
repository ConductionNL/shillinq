<?php

/**
 * Scenario tests for the IB-aangifte export of bookkeeping-zzp-tax-regime.
 *
 * The test evaluates the calculation the register ships on the export schema.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Scenario
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/bookkeeping-zzp-tax-regime/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Scenario;

use OCA\Shillinq\Tests\Unit\Service\Support\RegisterSchema;
use PHPUnit\Framework\TestCase;

/**
 * The taxable income of an IB-aangifte export is its income less its deductions.
 */
final class ZzpIbAangifteExportScenariosTest extends TestCase {

	/**
	 * Scenario: Taxable income is income less deductions.
	 *
	 * @return void
	 */
	public function testTaxableIncomeIsIncomeLessDeductions(): void {
		$expression = RegisterSchema::schema(slug: 'IbAangifteExport')['x-openregister-calculations']['taxableIncome']['expr'];
		$this->assertMatchesRegularExpression(pattern: '/^@self\.(\w+) - @self\.(\w+)$/', string: $expression);

		$export = ['totalIncome' => 60000, 'allowableDeductions' => 4750];
		preg_match('/^@self\.(\w+) - @self\.(\w+)$/', $expression, $fields);
		$taxableIncome = $export[$fields[1]] - $export[$fields[2]];

		$this->assertSame(expected: 55250, actual: $taxableIncome);
	}//end testTaxableIncomeIsIncomeLessDeductions()
}//end class
