<?php

/**
 * Unit tests for the SustainabilityRules1 predicates, run through their host SustainabilityChecks.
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

use OCA\Shillinq\Standards\Checks\SustainabilityChecks;
use OCA\Shillinq\Standards\Support\SustainabilityRules1;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

/**
 * The ESRS predicates of SustainabilityRules1 with the host's real field helpers.
 */
final class SustainabilityRules1Test extends TestCase {

	/**
	 * Call one predicate of the trait as SustainabilityChecks has it.
	 *
	 * @param string               $predicate The predicate name.
	 * @param array<string, mixed> $object    The object to check.
	 *
	 * @return bool
	 */
	private static function check(string $predicate, array $object): bool {
		$method = new ReflectionMethod(SustainabilityChecks::class, $predicate);
		$method->setAccessible(true);

		return (bool) $method->invoke(null, $object);
	}//end check()

	/**
	 * The predicates the trait declares are the ones the host uses.
	 *
	 * @return void
	 */
	public function testTheHostUsesTheTrait(): void {
		self::assertContains(needle: SustainabilityRules1::class, haystack: class_uses(SustainabilityChecks::class));
	}//end testTheHostUsesTheTrait()

	/**
	 * Each predicate passes on a complete object and fails when one field breaks it.
	 *
	 * @return array<string, array{0: string, 1: array<string, mixed>, 2: bool}>
	 */
	public static function cases(): array {
		return [
			'scope 1 complete'              => ['esrsE16GhgScope1', ['ghgScope1' => 120.5, 'ghgScope1EtsCoveredPct' => 40], true],
			'scope 1 negative'              => ['esrsE16GhgScope1', ['ghgScope1' => -1, 'ghgScope1EtsCoveredPct' => 40], false],
			'scope 1 share above 100'       => ['esrsE16GhgScope1', ['ghgScope1' => 10, 'ghgScope1EtsCoveredPct' => 101], false],
			'scope 1 share missing'         => ['esrsE16GhgScope1', ['ghgScope1' => 10], false],
			'scope 2 both bases'            => ['esrsE16GhgScope2', ['ghgScope2LocationBased' => 0, 'ghgScope2MarketBased' => '15.2'], true],
			'scope 2 market missing'        => ['esrsE16GhgScope2', ['ghgScope2LocationBased' => 3], false],
			'scope 2 not a number'          => ['esrsE16GhgScope2', ['ghgScope2LocationBased' => 'veel', 'ghgScope2MarketBased' => 1], false],
			'removals and credits'          => ['esrsE17RemovalsCredits', ['ghgRemovals' => 0, 'carbonCreditsCancelled' => 12], true],
			'credits negative'              => ['esrsE17RemovalsCredits', ['ghgRemovals' => 0, 'carbonCreditsCancelled' => -12], false],
			'no internal price, not used'   => ['esrsE18InternalCarbonPricing', ['internalCarbonPricingApplied' => false], true],
			'internal price used and set' => [
				'esrsE18InternalCarbonPricing',
				['internalCarbonPricingApplied' => true, 'internalCarbonPrice' => 85],
				true,
			],
			'internal price used, zero' => [
				'esrsE18InternalCarbonPricing',
				['internalCarbonPricingApplied' => true, 'internalCarbonPrice' => 0],
				false,
			],
			'internal price flag missing'   => ['esrsE18InternalCarbonPricing', ['internalCarbonPrice' => 85], false],
			'pollutants to air water soil' => [
				'esrsE24PollutionAirWaterSoil',
				['pollutantsToAir' => 1, 'pollutantsToWater' => 2, 'pollutantsToSoil' => 0],
				true,
			],
			'pollutants to soil missing'    => ['esrsE24PollutionAirWaterSoil', ['pollutantsToAir' => 1, 'pollutantsToWater' => 2], false],
			'substances of concern'         => ['esrsE25SubstancesOfConcern', ['substancesOfConcern' => 4, 'substancesOfVeryHighConcern' => 0], true],
			'very high concern negative' => [
				'esrsE25SubstancesOfConcern',
				['substancesOfConcern' => 4, 'substancesOfVeryHighConcern' => -0.5],
				false,
			],
			'datapoints tagged and covered' => [
				'esrs2Iro2DrCoverage',
				['datapointsTagged' => true, 'disclosureRequirementsCovered' => ['E1-6']],
				true,
			],
			'datapoints not tagged' => [
				'esrs2Iro2DrCoverage',
				['datapointsTagged' => false, 'disclosureRequirementsCovered' => ['E1-6']],
				false,
			],
			'no requirement covered'        => ['esrs2Iro2DrCoverage', ['datapointsTagged' => true, 'disclosureRequirementsCovered' => []], false],
			'targets well formed'           => ['esrs2MdrTTargets', ['targets' => [self::target(matter: 'E1')]], true],
			'no targets'                    => ['esrs2MdrTTargets', ['targets' => []], false],
			'target year before base year' => [
				'esrs2MdrTTargets',
				['targets' => [self::target(matter: 'E1', extra: ['targetYear' => 2019])]],
				false,
			],
			'GHG target science based' => [
				'esrsE14GhgTargets',
				['targets' => [self::target(matter: 'E1', extra: ['scienceBased' => true])]],
				true,
			],
			'GHG target without flag'       => ['esrsE14GhgTargets', ['targets' => [self::target(matter: 'E1')]], false],
			'science based, not E1' => [
				'esrsE14GhgTargets',
				['targets' => [self::target(matter: 'E2', extra: ['scienceBased' => true])]],
				false,
			],
			'energy mix adds up'            => ['esrsE15EnergyConsumptionMix', self::energyMix(), true],
			'renewable share wrong'         => ['esrsE15EnergyConsumptionMix', ['renewableEnergySharePct' => 50] + self::energyMix(), false],
			'energy sources over total'     => ['esrsE15EnergyConsumptionMix', ['energyFossil' => 70] + self::energyMix(), false],
			'intensity not required'        => ['esrsE15EnergyIntensity', ['highClimateImpactSector' => false], true],
			'energy intensity matches' => [
				'esrsE15EnergyIntensity',
				['highClimateImpactSector' => true, 'energyConsumption' => 200, 'netRevenue' => 100, 'energyIntensity' => 2],
				true,
			],
			'energy intensity off' => [
				'esrsE15EnergyIntensity',
				['highClimateImpactSector' => true, 'energyConsumption' => 200, 'netRevenue' => 100, 'energyIntensity' => 3],
				false,
			],
			'scope 3 categories sum'        => ['esrsE16GhgScope3', self::scope3(), true],
			'scope 3 categories short'      => ['esrsE16GhgScope3', ['ghgScope3' => 40] + self::scope3(), false],
			'scope 3 unknown category' => [
				'esrsE16GhgScope3',
				['scope3Categories' => [['category' => '3-cat-16', 'value' => 30]]] + self::scope3(),
				false,
			],
			'total is the sum'              => ['esrsE16GhgTotal', self::ghgTotal(), true],
			'total not the sum'             => ['esrsE16GhgTotal', ['ghgTotal' => 70, 'ghgIntensity' => 0.7] + self::ghgTotal(), false],
			'GHG intensity off'             => ['esrsE16GhgTotal', ['ghgIntensity' => 1] + self::ghgTotal(), false],
			'pollution target'              => ['esrsE23PollutionTargets', ['targets' => [self::target(matter: 'E2')]], true],
			'pollution target missing'      => ['esrsE23PollutionTargets', ['targets' => [self::target(matter: 'E1')]], false],
			'water target'                  => ['esrsE33WaterTargets', ['targets' => [self::target(matter: 'E3')]], true],
			'water target missing'          => ['esrsE33WaterTargets', ['targets' => [self::target(matter: 'E2')]], false],
		];
	}//end cases()

	/**
	 * A well-formed target for one ESRS matter.
	 *
	 * @param string               $matter The ESRS matter, such as E1 or S2.
	 * @param array<string, mixed> $extra  Fields to add or override.
	 *
	 * @return array<string, mixed>
	 */
	private static function target(string $matter, array $extra=[]): array {
		return $extra + ['matter' => $matter, 'baseYear' => 2020, 'targetYear' => 2030, 'value' => 50, 'baseline' => 100];
	}//end target()

	/**
	 * A complete energy mix: 60 fossil, 10 nuclear and 30 renewable out of 100.
	 *
	 * @return array<string, mixed>
	 */
	private static function energyMix(): array {
		return ['energyConsumption' => 100, 'energyFossil' => 60, 'energyNuclear' => 10, 'energyRenewable' => 30, 'renewableEnergySharePct' => 30];
	}//end energyMix()

	/**
	 * Scope 3 of 30 split over two valid categories.
	 *
	 * @return array<string, mixed>
	 */
	private static function scope3(): array {
		return ['ghgScope3' => 30, 'scope3Categories' => [['category' => '3-cat-01', 'value' => 20], ['category' => '3-cat-15', 'value' => 10]]];
	}//end scope3()

	/**
	 * Scopes 10, 20 and 30, a total of 60 and an intensity of 0.6 on a revenue of 100.
	 *
	 * @return array<string, mixed>
	 */
	private static function ghgTotal(): array {
		return ['ghgScope1' => 10, 'ghgScope2LocationBased' => 20, 'ghgScope3' => 30, 'ghgTotal' => 60, 'netRevenue' => 100, 'ghgIntensity' => 0.6];
	}//end ghgTotal()

	/**
	 * One predicate against one object.
	 *
	 * @param string               $predicate The predicate.
	 * @param array<string, mixed> $object    The object.
	 * @param bool                 $expected  Whether it passes.
	 *
	 * @return void
	 */
	#[DataProvider('cases')]
	public function testPredicate(string $predicate, array $object, bool $expected): void {
		self::assertSame(expected: $expected, actual: self::check(predicate: $predicate, object: $object));
	}//end testPredicate()
}//end class
