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
		self::assertContains(SustainabilityRules1::class, class_uses(SustainabilityChecks::class));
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
			'internal price used and set'   => ['esrsE18InternalCarbonPricing', ['internalCarbonPricingApplied' => true, 'internalCarbonPrice' => 85], true],
			'internal price used, zero'     => ['esrsE18InternalCarbonPricing', ['internalCarbonPricingApplied' => true, 'internalCarbonPrice' => 0], false],
			'internal price flag missing'   => ['esrsE18InternalCarbonPricing', ['internalCarbonPrice' => 85], false],
			'pollutants to air water soil'  => ['esrsE24PollutionAirWaterSoil', ['pollutantsToAir' => 1, 'pollutantsToWater' => 2, 'pollutantsToSoil' => 0], true],
			'pollutants to soil missing'    => ['esrsE24PollutionAirWaterSoil', ['pollutantsToAir' => 1, 'pollutantsToWater' => 2], false],
			'substances of concern'         => ['esrsE25SubstancesOfConcern', ['substancesOfConcern' => 4, 'substancesOfVeryHighConcern' => 0], true],
			'very high concern negative'    => ['esrsE25SubstancesOfConcern', ['substancesOfConcern' => 4, 'substancesOfVeryHighConcern' => -0.5], false],
			'datapoints tagged and covered' => ['esrs2Iro2DrCoverage', ['datapointsTagged' => true, 'disclosureRequirementsCovered' => ['E1-6']], true],
			'datapoints not tagged'         => ['esrs2Iro2DrCoverage', ['datapointsTagged' => false, 'disclosureRequirementsCovered' => ['E1-6']], false],
			'no requirement covered'        => ['esrs2Iro2DrCoverage', ['datapointsTagged' => true, 'disclosureRequirementsCovered' => []], false],
		];
	}//end cases()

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
		self::assertSame($expected, self::check(predicate: $predicate, object: $object));
	}//end testPredicate()
}//end class
