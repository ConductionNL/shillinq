<?php

/**
 * SustainabilityRules1 (rule predicates).
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Standards
 * @package  OCA\Shillinq\Standards\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/bookkeeping-rule-engine/spec.md
 *
 * phpcs:disable CustomSniffs.Functions.NamedParameters, Generic.Files.LineLength, Squiz.Commenting.InlineComment, Squiz.PHP.DisallowInlineIf
 */

declare(strict_types=1);

namespace OCA\Shillinq\Standards\Support;


/**
 * ESRS 2, E1 and E2 to E4 sustainability rules (targets, GHG, energy, pollution, water, biodiversity) of SustainabilityChecks. The predicates here call the host class's private static field helpers through self::.
 *
 * @spec openspec/specs/bookkeeping-rule-engine/spec.md
 */
trait SustainabilityRules1 {
	/**
	 * IRO-2: the statement lists which disclosure requirements it covers
	 * and tags the reported datapoints — datapointsTagged true and a
	 * non-empty list of covered DR codes.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function esrs2Iro2DrCoverage(array $o): bool {
		return self::isTrue($o, 'datapointsTagged')
			&& self::nonEmptyStringList($o, 'disclosureRequirementsCovered');

	}//end esrs2Iro2DrCoverage()

	/**
	 * MDR-T: for each material matter a measurable, outcome-oriented target
	 * with a baseline, the period it relates to and progress — every
	 * targets[] row is structurally complete.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function esrs2MdrTTargets(array $o): bool {
		return self::targetsWellFormed($o);

	}//end esrs2MdrTTargets()

	/**
	 * E1-4: GHG reduction targets in absolute value with base year, target
	 * year and a science-based flag — at least one E1 target carrying all of
	 * baseYear, targetYear and a boolean scienceBased.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function esrsE14GhgTargets(array $o): bool {
		return self::hasGhgReductionTarget($o);

	}//end esrsE14GhgTargets()

	/**
	 * E1-5: total energy consumption in MWh disaggregated into fossil,
	 * nuclear and renewable, and the renewable share = renewable / total.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function esrsE15EnergyConsumptionMix(array $o): bool {
		return self::energyMixConsistent($o);

	}//end esrsE15EnergyConsumptionMix()

	/**
	 * E1-5: energy intensity = total energy consumption per net revenue
	 * (MWh per EUR), equal to energyConsumption / netRevenue.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function esrsE15EnergyIntensity(array $o): bool {
		return self::energyIntensityConsistent($o);

	}//end esrsE15EnergyIntensity()

	/**
	 * E1-6: gross Scope 1 in tCO2e (>= 0) and the % covered by an emission
	 * trading scheme within 0-100.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function esrsE16GhgScope1(array $o): bool {
		return self::nonNegNumber($o, 'ghgScope1')
			&& self::percentInRange($o, 'ghgScope1EtsCoveredPct');

	}//end esrsE16GhgScope1()

	/**
	 * E1-6: gross Scope 2 in tCO2e reported both location-based and
	 * market-based (both present, both >= 0).
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function esrsE16GhgScope2(array $o): bool {
		return self::nonNegNumber($o, 'ghgScope2LocationBased')
			&& self::nonNegNumber($o, 'ghgScope2MarketBased');

	}//end esrsE16GhgScope2()

	/**
	 * E1-6: gross Scope 3 in tCO2e broken down by significant GHG-Protocol
	 * value-chain categories — total >= 0 and the per-category breakdown
	 * sums (within tolerance) to it.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function esrsE16GhgScope3(array $o): bool {
		return self::nonNegNumber($o, 'ghgScope3')
			&& self::scope3CategoriesSum($o);

	}//end esrsE16GhgScope3()

	/**
	 * E1-6: total GHG = Scope 1 + Scope 2 (location-based) + Scope 3, and the
	 * intensity per net revenue = total / netRevenue.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function esrsE16GhgTotal(array $o): bool {
		return self::ghgTotalIsSum($o)
			&& self::ghgIntensityConsistent($o);

	}//end esrsE16GhgTotal()

	/**
	 * E1-7: GHG removals/storage and carbon credits cancelled, in tCO2e
	 * (both present and >= 0).
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function esrsE17RemovalsCredits(array $o): bool {
		return self::nonNegNumber($o, 'ghgRemovals')
			&& self::nonNegNumber($o, 'carbonCreditsCancelled');

	}//end esrsE17RemovalsCredits()

	/**
	 * E1-8: whether internal carbon pricing is applied; if so a positive
	 * price per tCO2e is disclosed (conditional consistency).
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function esrsE18InternalCarbonPricing(array $o): bool {
		return self::internalCarbonPriceConsistent($o, 'internalCarbonPricingApplied', 'internalCarbonPrice');

	}//end esrsE18InternalCarbonPricing()

	/**
	 * E2-3: measurable pollution-prevention targets — at least one E2 target.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function esrsE23PollutionTargets(array $o): bool {
		return self::hasTargetForMatter($o, 'E2');

	}//end esrsE23PollutionTargets()

	/**
	 * E2-4: amounts of pollutants emitted to air, water and soil in units of
	 * mass — all three present and >= 0.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function esrsE24PollutionAirWaterSoil(array $o): bool {
		return self::nonNegNumber($o, 'pollutantsToAir')
			&& self::nonNegNumber($o, 'pollutantsToWater')
			&& self::nonNegNumber($o, 'pollutantsToSoil');

	}//end esrsE24PollutionAirWaterSoil()

	/**
	 * E2-5: quantities of substances of concern and of very high concern —
	 * both present and >= 0.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function esrsE25SubstancesOfConcern(array $o): bool {
		return self::nonNegNumber($o, 'substancesOfConcern')
			&& self::nonNegNumber($o, 'substancesOfVeryHighConcern');

	}//end esrsE25SubstancesOfConcern()

	/**
	 * E3-3: measurable water targets — at least one E3 target.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function esrsE33WaterTargets(array $o): bool {
		return self::hasTargetForMatter($o, 'E3');

	}//end esrsE33WaterTargets()
}
