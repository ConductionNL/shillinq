<?php

/**
 * Unit tests for UsGaapRules.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Standards\Checks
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

namespace OCA\Shillinq\Tests\Unit\Standards\Checks;

use OCA\Shillinq\Standards\Checks\IfrsInstrumentLeaseConditions;
use OCA\Shillinq\Standards\Checks\IfrsUsGaapConditions;
use OCA\Shillinq\Standards\Checks\StatementFields;
use OCA\Shillinq\Standards\Checks\UsGaapRules;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * Each US GAAP rule answers what the condition it names answers.
 *
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 */
#[CoversClass(UsGaapRules::class)]
#[UsesClass(IfrsInstrumentLeaseConditions::class)]
#[UsesClass(IfrsUsGaapConditions::class)]
#[UsesClass(StatementFields::class)]
#[UsesClass(\OCA\Shillinq\Standards\Checks\CheckFields::class)]
#[UsesClass(\OCA\Shillinq\Standards\Checks\TailCheckValues::class)]
final class UsGaapRulesTest extends TestCase {

	/**
	 * Every rule with the condition it delegates to.
	 *
	 * @return array<string,array{0:callable,1:callable}>
	 */
	public static function rules(): array {
		return [
			'ASC 230' => [UsGaapRules::asc230ThreeCategories(...), IfrsUsGaapConditions::cashFlowThreeCategories(...)],
			'ASC 805' => [UsGaapRules::asc805MeasurementPeriodOneYear(...), IfrsInstrumentLeaseConditions::measurementPeriodWithinYear(...)],
			'ASC 323' => [UsGaapRules::asc323EquityMethodSignificantInfluence(...), IfrsInstrumentLeaseConditions::significantInfluenceConsistent(...)],
			'ASC 842' => [UsGaapRules::asc842ShortTermExemption(...), IfrsInstrumentLeaseConditions::shortTermLeaseConsistent(...)],
			'ASC 210' => [UsGaapRules::asc210ClassifiedBalanceSheet(...), IfrsUsGaapConditions::classifiedBalanceSheet(...)],
			'ASC 220' => [UsGaapRules::asc220ComprehensiveIncome(...), IfrsUsGaapConditions::comprehensiveIncomeConsistent(...)],
			'ASC 848' => [UsGaapRules::asc848SunsetDate2024(...), IfrsUsGaapConditions::asc848BeforeSunset(...)],
		];
	}

	/**
	 * A rule answers its condition, for an empty statement and for one with fields set.
	 *
	 * @param callable $rule The rule.
	 * @param callable $condition The condition it names.
	 *
	 * @return void
	 */
	#[DataProvider('rules')]
	public function testARuleAnswersItsCondition(callable $rule, callable $condition): void {
		$statement = [
			'deferredTaxClassification' => 'current',
			'measurementPeriodMonths' => 18,
			'leaseTermMonths' => 6,
			'sunsetDate' => '2025-01-01',
		];

		$this->assertSame($condition([]), $rule([]));
		$this->assertSame($condition($statement), $rule($statement));
	}

	/**
	 * ASC 740: deferred tax is classified noncurrent, and nothing else passes.
	 *
	 * @return void
	 */
	public function testDeferredTaxMustBeNoncurrent(): void {
		$this->assertTrue(UsGaapRules::asc740DtaDtlNoncurrent(['deferredTaxClassification' => 'noncurrent']));
		$this->assertFalse(UsGaapRules::asc740DtaDtlNoncurrent(['deferredTaxClassification' => 'current']));
		$this->assertSame(
			StatementFields::equalsField([], 'deferredTaxClassification', 'noncurrent'),
			UsGaapRules::asc740DtaDtlNoncurrent([])
		);
	}
}
