<?php

/**
 * Unit tests for the NationalExtraStatementRules predicates.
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
 * @spec openspec/specs/bookkeeping-rule-engine/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Standards\Support;

use OCA\Shillinq\Standards\Support\NationalExtraStatementRules;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * A check provider stand-in: the trait's predicates over helpers the test sets.
 */
final class NationalExtraStatementRulesProbe {
	use NationalExtraStatementRules;

	/**
	 * What each host helper answers, by helper name; an unset helper answers false.
	 *
	 * @var array<string, bool>
	 */
	public static array $helpers = [];

	/**
	 * The arguments the helpers with extra arguments were called with, by helper name.
	 *
	 * @var array<string, mixed>
	 */
	public static array $arguments = [];

	/**
	 * Call one of the trait's predicates.
	 *
	 * @param string $predicate The predicate name.
	 * @param array  $object    The object to check.
	 *
	 * @return bool
	 */
	public static function check(string $predicate, array $object): bool {
		return self::$predicate($object);
	}//end check()

	/**
	 * Host helper: a string field equals a value.
	 *
	 * @param array<string, mixed> $o     The object.
	 * @param string               $key   The field.
	 * @param string               $value The expected value.
	 *
	 * @return bool
	 */
	private static function equalsField(array $o, string $key, string $value): bool {
		return (($o[$key] ?? null) === $value);
	}//end equalsField()

	/**
	 * Host helper: a flag field is true.
	 *
	 * @param array<string, mixed> $o   The object.
	 * @param string               $key The field.
	 *
	 * @return bool
	 */
	private static function isTrue(array $o, string $key): bool {
		return (($o[$key] ?? false) === true);
	}//end isTrue()

	/**
	 * Host helper: the statement has a component.
	 *
	 * @param array<string, mixed> $o         The object.
	 * @param string               $component The component name.
	 *
	 * @return bool
	 */
	private static function hasComponent(array $o, string $component): bool {
		return in_array($component, ($o['components'] ?? []), true);
	}//end hasComponent()

	/**
	 * Host helper: the period starts before a date.
	 *
	 * @param array<string, mixed> $o    The object.
	 * @param string               $date The date.
	 *
	 * @return bool
	 */
	private static function periodStartsBefore(array $o, string $date): bool {
		self::$arguments['periodStartsBefore'][] = $date;

		return (($o['periodStart'] ?? '9999-12-31') < $date);
	}//end periodStartsBefore()

	/**
	 * Host helper: filed within a number of days of adoption.
	 *
	 * @param array<string, mixed> $o    The object.
	 * @param int                  $days The limit.
	 *
	 * @return bool
	 */
	private static function filedAfterAdoptionWithinDays(array $o, int $days): bool {
		self::$arguments['filedAfterAdoptionWithinDays'] = $days;

		return self::$helpers['filedAfterAdoptionWithinDays'] ?? false;
	}//end filedAfterAdoptionWithinDays()

	/**
	 * Host helper: filed within a number of months.
	 *
	 * @param array<string, mixed> $o      The object.
	 * @param int                  $months The limit.
	 *
	 * @return bool
	 */
	private static function filedWithinMonths(array $o, int $months): bool {
		self::$arguments['filedWithinMonths'] = $months;

		return self::$helpers['filedWithinMonths'] ?? false;
	}//end filedWithinMonths()

	/**
	 * Host helper stubs that only answer what the test set.
	 *
	 * @param string            $name The helper.
	 * @param array<int, mixed> $args The arguments.
	 *
	 * @return bool
	 */
	public static function __callStatic(string $name, array $args): bool {
		return self::$helpers[$name] ?? false;
	}//end __callStatic()
}//end class

/**
 * @covers \OCA\Shillinq\Standards\Support\NationalExtraStatementRules
 *
 * @spec openspec/specs/bookkeeping-rule-engine/spec.md
 */
final class NationalExtraStatementRulesPredicatesTest extends TestCase {

	/**
	 * Reset the helper answers.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		NationalExtraStatementRulesProbe::$helpers   = [];
		NationalExtraStatementRulesProbe::$arguments = [];
	}//end setUp()

	/**
	 * Predicates that are one host helper: true exactly when the helper is true.
	 *
	 * @return array<string, array{0: string, 1: string}>
	 */
	public static function singleHelperProvider(): array {
		return [
			'balance sheet layout'      => ['itCcArt2424BalanceSheetSchema', 'balanceLayoutComplete'],
			'income statement layout'   => ['itCcArt2425IncomeStatementSchema', 'pnlLayoutComplete'],
			'inventories lower of'      => ['itCcArt24269InventoriesLowerOf', 'inventoryLowerOf'],
			'abbreviated it'            => ['itCcArt2435bisAbbreviated', 'abbreviatedAllowed'],
			'abbreviated es'            => ['esPgcCuentasAnualesAbreviado', 'abbreviatedAllowed'],
			'pymes'                     => ['esPgcPymes', 'pymesAllowed'],
			'belgian statement models'  => ['beCarAnnualAccountsModels', 'statementModelConsistent'],
		];
	}//end singleHelperProvider()

	/**
	 * A one-helper predicate follows its helper.
	 *
	 * @param string $predicate The predicate.
	 * @param string $helper    The helper it delegates to.
	 *
	 *
	 * @return void
	 */
	#[DataProvider('singleHelperProvider')]
	public function testSingleHelperPredicatesFollowTheirHelper(string $predicate, string $helper): void {
		NationalExtraStatementRulesProbe::$helpers[$helper] = true;
		$this->assertTrue(NationalExtraStatementRulesProbe::check($predicate, []));

		NationalExtraStatementRulesProbe::$helpers[$helper] = false;
		$this->assertFalse(NationalExtraStatementRulesProbe::check($predicate, []));
	}//end testSingleHelperPredicatesFollowTheirHelper()

	/**
	 * The euro rounding needs the EUR currency and the rounded flag together.
	 *
	 * @return void
	 */
	public function testEuroRoundingNeedsEurAndTheRoundedFlag(): void {
		$check = 'itCcArt2423EuroRounding';
		$this->assertTrue(NationalExtraStatementRulesProbe::check($check, ['currency' => 'EUR', 'roundedToEuro' => true]));
		$this->assertFalse(NationalExtraStatementRulesProbe::check($check, ['currency' => 'EUR', 'roundedToEuro' => false]));
		$this->assertFalse(NationalExtraStatementRulesProbe::check($check, ['currency' => 'USD', 'roundedToEuro' => true]));
		$this->assertFalse(NationalExtraStatementRulesProbe::check($check, []));
	}//end testEuroRoundingNeedsEurAndTheRoundedFlag()

	/**
	 * The OIC 12 structure needs the balance, income statement and notes components.
	 *
	 * @return void
	 */
	public function testOic12NeedsAllThreeComponents(): void {
		$all = ['balance', 'pnl', 'notes'];
		$this->assertTrue(NationalExtraStatementRulesProbe::check('itOic12StatementStructure', ['components' => $all]));

		foreach ($all as $missing) {
			$some = array_values(array_diff($all, [$missing]));
			$this->assertFalse(NationalExtraStatementRulesProbe::check('itOic12StatementStructure', ['components' => $some]), $missing);
		}
	}//end testOic12NeedsAllThreeComponents()

	/**
	 * Predicates that need both inventory helpers true.
	 *
	 * @return array<string, array{0: string}>
	 */
	public static function inventoryPairProvider(): array {
		return [
			'oic 13'    => ['itOic13Inventories'],
			'es norma 10' => ['esPgcNorma10Existencias'],
		];
	}//end inventoryPairProvider()

	/**
	 * Both the lower-of rule and the cost formula must hold.
	 *
	 * @param string $predicate The predicate.
	 *
	 *
	 * @return void
	 */
	#[DataProvider('inventoryPairProvider')]
	public function testInventoryPredicatesNeedBothHelpers(string $predicate): void {
		$h = &NationalExtraStatementRulesProbe::$helpers;

		$h = ['inventoryLowerOf' => true, 'inventoryCostFormulaOk' => true];
		$this->assertTrue(NationalExtraStatementRulesProbe::check($predicate, []));

		$h = ['inventoryLowerOf' => true, 'inventoryCostFormulaOk' => false];
		$this->assertFalse(NationalExtraStatementRulesProbe::check($predicate, []));

		$h = ['inventoryLowerOf' => false, 'inventoryCostFormulaOk' => true];
		$this->assertFalse(NationalExtraStatementRulesProbe::check($predicate, []));
	}//end testInventoryPredicatesNeedBothHelpers()

	/**
	 * The cost formula rule also needs the disclosure flag.
	 *
	 * @return void
	 */
	public function testCostFormulaNeedsTheDisclosure(): void {
		NationalExtraStatementRulesProbe::$helpers = ['inventoryCostFormulaOk' => true];
		$this->assertTrue(NationalExtraStatementRulesProbe::check('itCcArt242610InventoryCostFormula', ['inventoryCostFormulaDisclosed' => true]));
		$this->assertFalse(NationalExtraStatementRulesProbe::check('itCcArt242610InventoryCostFormula', []));

		NationalExtraStatementRulesProbe::$helpers = ['inventoryCostFormulaOk' => false];
		$this->assertFalse(NationalExtraStatementRulesProbe::check('itCcArt242610InventoryCostFormula', ['inventoryCostFormulaDisclosed' => true]));
	}//end testCostFormulaNeedsTheDisclosure()

	/**
	 * OIC 34 and ICAC 2021 hold for a period before their date, or when the entity applied them.
	 *
	 * @return void
	 */
	public function testEffectiveDateRulesAllowEarlyPeriodsOrApplication(): void {
		$this->assertTrue(NationalExtraStatementRulesProbe::check('itOic34Effective2024', ['periodStart' => '2023-12-31']));
		$this->assertFalse(NationalExtraStatementRulesProbe::check('itOic34Effective2024', ['periodStart' => '2024-01-01']));
		$this->assertTrue(NationalExtraStatementRulesProbe::check('itOic34Effective2024', ['periodStart' => '2024-01-01', 'oic34Applied' => true]));

		$this->assertTrue(NationalExtraStatementRulesProbe::check('esPgcNorma14Icac2021', ['periodStart' => '2020-12-31']));
		$this->assertFalse(NationalExtraStatementRulesProbe::check('esPgcNorma14Icac2021', ['periodStart' => '2021-01-01']));
		$this->assertTrue(NationalExtraStatementRulesProbe::check('esPgcNorma14Icac2021', ['periodStart' => '2021-01-01', 'icac2021RevenueApplied' => true]));

		$this->assertSame(['2024-01-01', '2024-01-01', '2024-01-01', '2021-01-01', '2021-01-01', '2021-01-01'], NationalExtraStatementRulesProbe::$arguments['periodStartsBefore']);
	}//end testEffectiveDateRulesAllowEarlyPeriodsOrApplication()

	/**
	 * The normal Spanish accounts pass for an abbreviated model or a complete normal model.
	 *
	 * @return void
	 */
	public function testNormalAccountsPassForAbbreviatedOrCompleteNormal(): void {
		$check = 'esPgcCuentasAnualesNormal';
		$this->assertFalse(NationalExtraStatementRulesProbe::check($check, []));

		NationalExtraStatementRulesProbe::$helpers = ['isAbbreviatedModel' => true];
		$this->assertTrue(NationalExtraStatementRulesProbe::check($check, []));

		NationalExtraStatementRulesProbe::$helpers = ['normalModelComplete' => true];
		$this->assertTrue(NationalExtraStatementRulesProbe::check($check, []));
	}//end testNormalAccountsPassForAbbreviatedOrCompleteNormal()

	/**
	 * The Belgian filing needs the 30-day and the 7-month limits together.
	 *
	 * @return void
	 */
	public function testBelgianFilingNeedsBothLimits(): void {
		$h = &NationalExtraStatementRulesProbe::$helpers;

		$h = ['filedAfterAdoptionWithinDays' => true, 'filedWithinMonths' => true];
		$this->assertTrue(NationalExtraStatementRulesProbe::check('beNbbFiling', []));
		$this->assertSame(30, NationalExtraStatementRulesProbe::$arguments['filedAfterAdoptionWithinDays']);
		$this->assertSame(7, NationalExtraStatementRulesProbe::$arguments['filedWithinMonths']);

		$h = ['filedAfterAdoptionWithinDays' => true, 'filedWithinMonths' => false];
		$this->assertFalse(NationalExtraStatementRulesProbe::check('beNbbFiling', []));

		$h = ['filedAfterAdoptionWithinDays' => false, 'filedWithinMonths' => true];
		$this->assertFalse(NationalExtraStatementRulesProbe::check('beNbbFiling', []));
	}//end testBelgianFilingNeedsBothLimits()
}//end class
