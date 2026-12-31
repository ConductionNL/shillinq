<?php

/**
 * Branch tests for the IFRS / US GAAP standards checks.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The registry test pins each rule against the seed data only; these cases
 * drive the decision branches the seed objects never reach.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Standards\Checks
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Standards\Checks;

use OCA\Shillinq\Standards\Checks\IfrsUsGaapChecks;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * One verdict per decision branch of the IFRS / US GAAP checks.
 */
#[CoversClass(\OCA\Shillinq\Standards\Checks\IfrsUsGaapChecks::class)]
#[CoversClass(\OCA\Shillinq\Standards\Checks\IfrsUsGaapConditions::class)]
#[CoversClass(\OCA\Shillinq\Standards\Checks\IfrsInstrumentLeaseConditions::class)]
#[CoversClass(\OCA\Shillinq\Standards\Checks\UsGaapRules::class)]
#[CoversClass(\OCA\Shillinq\Standards\Checks\StatementFields::class)]
#[CoversClass(\OCA\Shillinq\Standards\Checks\TailCheckValues::class)]
#[UsesClass(\OCA\Shillinq\Standards\Checks\CheckFields::class)]
final class IfrsUsGaapChecksBranchesTest extends TestCase {

	/**
	 * Rule id, object, expected verdict.
	 *
	 * @return array<string, array{0: string, 1: array<string, mixed>, 2: bool}>
	 */
	public static function cases(): array {
		$lease = ['openingLiability' => 1000, 'discountRate' => 0.05];
		$ci = ['netIncome' => 100, 'otherComprehensiveIncome' => 20, 'totalComprehensiveIncome' => 120, 'presentationFormat' => 'single'];

		return [
			'LIFO is not an allowed cost formula' => ['ias2-25-fifo-or-weighted-average', ['inventoryCostFormula' => 'LIFO'], false],
			'incomplete IFRS set' => ['ias1-10-complete-set', ['ifrsComponents' => ['financialPosition']], false],
			'cash flow missing investing' => ['ias7-10-classify-three-activities', ['cashFlowStatement' => ['operating' => 1, 'financing' => 2]], false],
			'fx spot without recorded amount' => ['ias21-21-initial-spot-rate', ['fxInitialMeasurement' => ['foreignAmount' => 100, 'spotRate' => 1.1]], false],
			'tax refund classified as asset' => ['ias12-12-current-tax-liability', ['currentTaxPosition' => ['unpaidCurrentTax' => -50, 'classification' => 'Asset']], true],
			'tax refund classified as liability' => ['ias12-12-current-tax-liability', ['currentTaxPosition' => ['unpaidCurrentTax' => -50, 'classification' => 'liability']], false],
			'nil tax either class' => ['ias12-12-current-tax-liability', ['currentTaxPosition' => ['unpaidCurrentTax' => 0, 'classification' => 'asset']], true],
			'45 dpd in stage 2' => ['ifrs9-5511-sicr-30dpd-rebuttable', ['creditRiskExposure' => ['daysPastDue' => 45, 'sicrStage' => 2]], true],
			'45 dpd still stage 1' => ['ifrs9-5511-sicr-30dpd-rebuttable', ['creditRiskExposure' => ['daysPastDue' => 45, 'sicrStage' => 1]], false],
			'120 dpd in default' => ['ifrs9-default-90dpd-rebuttable', ['creditRiskExposure' => ['daysPastDue' => 120, 'inDefault' => true]], true],
			'120 dpd not in default' => ['ifrs9-default-90dpd-rebuttable', ['creditRiskExposure' => ['daysPastDue' => 120, 'inDefault' => 'false']], false],
			'10 pct without equity method' => ['ias28-significant-influence-20pct', ['investeeVotingPowerPct' => 10, 'equityMethodApplied' => false], true],
			'10 pct with equity method' => ['ias28-significant-influence-20pct', ['investeeVotingPowerPct' => 10, 'equityMethodApplied' => true], false],
			'lease interest without first period' => ['ifrs16-37-liability-constant-rate-interest', ['leaseRecognition' => $lease], false],
			'short-term exemption not elected' => ['asc842-short-term-exemption', ['shortTermLease' => ['termMonths' => 24, 'purchaseOptionLikely' => true, 'exemptionElected' => false]], true],
			'balance sheet missing a class' => ['asc210-classified-balance-sheet', ['classifiedBalanceSheet' => ['currentAssets' => 1, 'noncurrentAssets' => 2, 'currentLiabilities' => 3]], false],
			'comprehensive income missing total' => ['asc220-comprehensive-income', ['comprehensiveIncome' => ['netIncome' => 1, 'otherComprehensiveIncome' => 2]], false],
			'comprehensive income does not add up' => ['asc220-comprehensive-income', ['comprehensiveIncome' => array_merge($ci, ['totalComprehensiveIncome' => 999])], false],
			'comprehensive income adds up' => ['asc220-comprehensive-income', ['comprehensiveIncome' => $ci], true],
			'unparseable ASC 848 date' => ['asc848-sunset-date-2024', ['asc848ModificationDate' => 'not a date'], false],
		];

	}//end cases()

	/**
	 * Each branch gives its verdict.
	 *
	 * @param string               $ruleId   The rule.
	 * @param array<string, mixed> $object   The checked object.
	 * @param bool                 $expected The verdict.
	 *
	 * @return void
	 */
	#[DataProvider('cases')]
	public function testBranchVerdict(string $ruleId, array $object, bool $expected): void {
		$check = IfrsUsGaapChecks::checks()['FinancialStatement'][$ruleId];

		self::assertSame($expected, $check($object, ['jurisdiction' => 'NL']));

	}//end testBranchVerdict()
}//end class
