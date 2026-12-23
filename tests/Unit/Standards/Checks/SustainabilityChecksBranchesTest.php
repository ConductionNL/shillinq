<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Standards\Checks;

use OCA\Shillinq\Standards\Checks\SustainabilityChecks;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The individual refusal branches of the ESRS / IFRS S2 statement checks:
 * one object per branch, with a passing counterpart where the branch decides.
 *
 * @spec openspec/specs/bookkeeping-rule-engine/spec.md
 */
#[CoversClass(SustainabilityChecks::class)]
final class SustainabilityChecksBranchesTest extends TestCase {

	/**
	 * A well-formed target for a matter.
	 *
	 * @param string               $matter The ESRS matter.
	 * @param array<string, mixed> $extra  Extra fields.
	 *
	 * @return array<string, mixed>
	 */
	private static function target(string $matter, array $extra = []): array {
		return $extra + ['matter' => $matter, 'baseYear' => 2020, 'targetYear' => 2030, 'value' => 50, 'baseline' => 100];

	}//end target()

	/**
	 * Rule id, statement and expected verdict.
	 *
	 * @return array<string, array{0: string, 1: array<string, mixed>, 2: bool}>
	 */
	public static function cases(): array {
		$scope3 = ['ghgScope3' => 10];
		$diversity = ['topManagementFemalePct' => 40, 'employeeHeadcount' => 10];
		$water = ['waterConsumption' => 10, 'waterConsumptionAtRiskPct' => 5];
		return [
			'DR list with a blank entry'          => ['esrs-2-iro-2-dr-coverage', ['datapointsTagged' => true, 'disclosureRequirementsCovered' => ['E1-1', ' ']], false],
			'DR list well-formed'                 => ['esrs-2-iro-2-dr-coverage', ['datapointsTagged' => true, 'disclosureRequirementsCovered' => ['E1-1']], true],
			'industry metric not scalar'          => ['ifrs-s2-industry-metrics', ['industryMetrics' => [['x']]], false],
			'no target for the matter'            => ['esrs-e2-3-pollution-targets', ['targets' => [self::target('E1')]], false],
			'target for the matter'               => ['esrs-e2-3-pollution-targets', ['targets' => [self::target('E1'), self::target('e2')]], true],
			'E1 target without science flag'      => ['esrs-e1-4-ghg-targets', ['targets' => [self::target('E1')]], false],
			'E1 target after another matter'      => ['esrs-e1-4-ghg-targets', ['targets' => [self::target('E2'), self::target('E1', ['scienceBased' => false])]], true],
			'climate target without metric'       => ['ifrs-s2-climate-targets', ['targets' => [self::target('E2'), self::target('E1', ['targetType' => 'absolute'])]], false],
			'climate target with unknown type'    => ['ifrs-s2-climate-targets', ['targets' => [self::target('E1', ['metric' => 'tCO2e', 'targetType' => 'relative'])]], false],
			'climate target typed'                => ['ifrs-s2-climate-targets', ['targets' => [self::target('E1', ['metric' => 'tCO2e', 'targetType' => 'Intensity'])]], true],
			'no climate target at all'            => ['ifrs-s2-climate-targets', ['targets' => [self::target('E2')]], false],
			'energy total zero'                   => ['esrs-e1-5-energy-consumption-mix', ['energyConsumption' => 0, 'energyFossil' => 0, 'energyNuclear' => 0, 'energyRenewable' => 0, 'renewableEnergySharePct' => 0], false],
			'energy parts do not sum'             => ['esrs-e1-5-energy-consumption-mix', ['energyConsumption' => 100, 'energyFossil' => 10, 'energyNuclear' => 0, 'energyRenewable' => 10, 'renewableEnergySharePct' => 10], false],
			'energy share wrong'                  => ['esrs-e1-5-energy-consumption-mix', ['energyConsumption' => 100, 'energyFossil' => 60, 'energyNuclear' => 10, 'energyRenewable' => 30, 'renewableEnergySharePct' => 20], false],
			'energy mix consistent'               => ['esrs-e1-5-energy-consumption-mix', ['energyConsumption' => 100, 'energyFossil' => 60, 'energyNuclear' => 10, 'energyRenewable' => 30, 'renewableEnergySharePct' => 30], true],
			'water intensity missing'             => ['esrs-e3-4-water-consumption', $water + ['netRevenue' => 5], false],
			'water revenue zero'                  => ['esrs-e3-4-water-consumption', $water + ['netRevenue' => 0, 'waterIntensity' => 0], false],
			'water intensity consistent'          => ['esrs-e3-4-water-consumption', $water + ['netRevenue' => 5, 'waterIntensity' => 2], true],
			'scope 3 without categories'          => ['esrs-e1-6-ghg-scope3', $scope3, false],
			'scope 3 category without value'      => ['esrs-e1-6-ghg-scope3', $scope3 + ['scope3Categories' => [['category' => '3-cat-01']]], false],
			'scope 3 unknown category'            => ['esrs-e1-6-ghg-scope3', $scope3 + ['scope3Categories' => [['category' => '3-cat-16', 'value' => 10]]], false],
			'scope 3 negative category'           => ['esrs-e1-6-ghg-scope3', $scope3 + ['scope3Categories' => [['category' => '3-cat-01', 'value' => -1]]], false],
			'scope 3 categories sum'              => ['esrs-e1-6-ghg-scope3', $scope3 + ['scope3Categories' => [['category' => '3-cat-01', 'value' => 4], ['category' => '3-cat-15', 'value' => 6]]], true],
			'IFRS scope 3 empty categories'       => ['ifrs-s2-ghg-scope3', $scope3 + ['scope3Categories' => []], false],
			'IFRS scope 3 category not an array'  => ['ifrs-s2-ghg-scope3', $scope3 + ['scope3Categories' => ['3-cat-01']], false],
			'IFRS scope 3 categories'             => ['ifrs-s2-ghg-scope3', $scope3 + ['scope3Categories' => [['category' => '3-cat-02']]], true],
			'carbon pricing not applied'          => ['esrs-e1-8-internal-carbon-pricing', ['internalCarbonPricingApplied' => false], true],
			'carbon pricing applied without price' => ['esrs-e1-8-internal-carbon-pricing', ['internalCarbonPricingApplied' => true], false],
			'no age bands'                        => ['esrs-s1-9-diversity-metrics', $diversity, false],
			'age band without name'               => ['esrs-s1-9-diversity-metrics', $diversity + ['employeeAgeBands' => [['band' => ' ', 'count' => 10]]], false],
			'age band negative'                   => ['esrs-s1-9-diversity-metrics', $diversity + ['employeeAgeBands' => [['band' => '<30', 'count' => -1]]], false],
			'age band negative offsets sum'       => ['esrs-s1-9-diversity-metrics', $diversity + ['employeeAgeBands' => [['band' => '<30', 'count' => -2], ['band' => '30-50', 'count' => 12]]], false],
			'age band count not numeric'          => ['esrs-s1-9-diversity-metrics', $diversity + ['employeeAgeBands' => [['band' => '<30', 'count' => 'x'], ['band' => '30-50', 'count' => 10]]], false],
			'age bands sum to headcount'          => ['esrs-s1-9-diversity-metrics', $diversity + ['employeeAgeBands' => [['band' => '<30', 'count' => 4], ['band' => '30-50', 'count' => 6]]], true],
			'not a financial-sector entity'       => ['ifrs-s2-financed-emissions', ['financialSectorEntity' => false], true],
			'financial sector without emissions'  => ['ifrs-s2-financed-emissions', ['financialSectorEntity' => true], false],
		];

	}//end cases()

	/**
	 * Each branch gives its verdict.
	 *
	 * @param string               $ruleId   The rule.
	 * @param array<string, mixed> $object   The statement.
	 * @param bool                 $expected The verdict.
	 *
	 * @return void
	 */
	#[DataProvider('cases')]
	public function testBranchVerdict(string $ruleId, array $object, bool $expected): void {
		$check = SustainabilityChecks::checks()['EsrsStatement'][$ruleId];

		$this->assertSame($expected, $check($object, ['jurisdiction' => 'NL']));

	}//end testBranchVerdict()
}//end class
