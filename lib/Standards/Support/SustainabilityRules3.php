<?php

/**
 * SustainabilityRules3 (rule predicates).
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
 * IFRS S2 climate-related disclosure rules of SustainabilityChecks. The predicates here call the host class's private static field helpers through self::.
 *
 * @spec openspec/specs/bookkeeping-rule-engine/spec.md
 */
trait SustainabilityRules3 {
	/**
	 * S4-5: consumer/end-user targets — at least one S4 target.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function esrsS45ConsumersTargets(array $o): bool {
		return self::hasTargetForMatter($o, 'S4');

	}//end esrsS45ConsumersTargets()

	/**
	 * G1-4: confirmed corruption/bribery incidents, convictions and fines —
	 * all present and >= 0, convictions <= incidents.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function esrsG14CorruptionIncidents(array $o): bool {
		return self::corruptionConsistent($o);

	}//end esrsG14CorruptionIncidents()

	/**
	 * G1-6: payment practices — average days to pay, the standard payment
	 * term (days) and the count of late-payment legal proceedings — all >= 0.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function esrsG16PaymentPractices(array $o): bool {
		return self::nonNegNumber($o, 'averageDaysToPay')
			&& self::nonNegNumber($o, 'standardPaymentTermDays')
			&& self::nonNegNumber($o, 'latePaymentProceedings');

	}//end esrsG16PaymentPractices()

	/**
	 * gross Scope 1 in tCO2e (>= 0) — IFRS S2 reuses the same GHG datapoint.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function ifrsS2GhgScope1(array $o): bool {
		return self::nonNegNumber($o, 'ghgScope1');

	}//end ifrsS2GhgScope1()

	/**
	 * gross Scope 2 location-based in tCO2e (>= 0).
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function ifrsS2GhgScope2(array $o): bool {
		return self::nonNegNumber($o, 'ghgScope2LocationBased');

	}//end ifrsS2GhgScope2()

	/**
	 * gross Scope 3 in tCO2e (>= 0) including the GHG-Protocol categories
	 * included — a non-empty category breakdown.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function ifrsS2GhgScope3(array $o): bool {
		return self::nonNegNumber($o, 'ghgScope3')
			&& self::hasScope3Categories($o);

	}//end ifrsS2GhgScope3()

	/**
	 * financed emissions disclosed only by financial-sector entities — when
	 * financialSectorEntity is true a financedEmissions figure (>= 0) is
	 * present; otherwise the rule is vacuously satisfied.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function ifrsS2FinancedEmissions(array $o): bool {
		return self::conditionalNonNeg($o, 'financialSectorEntity', 'financedEmissions');

	}//end ifrsS2FinancedEmissions()

	/**
	 * assets/activities vulnerable to transition risk — an amount (>= 0) and
	 * a percentage (0-100 %).
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function ifrsS2TransitionRiskExposure(array $o): bool {
		return self::amountPercentConsistent($o, 'transitionRiskAmount', 'transitionRiskPct');

	}//end ifrsS2TransitionRiskExposure()

	/**
	 * assets/activities vulnerable to physical risk — amount + percentage.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function ifrsS2PhysicalRiskExposure(array $o): bool {
		return self::amountPercentConsistent($o, 'physicalRiskAmount', 'physicalRiskPct');

	}//end ifrsS2PhysicalRiskExposure()

	/**
	 * assets/activities aligned with climate opportunities — amount + %.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function ifrsS2OpportunitiesExposure(array $o): bool {
		return self::amountPercentConsistent($o, 'climateOpportunityAmount', 'climateOpportunityPct');

	}//end ifrsS2OpportunitiesExposure()

	/**
	 * capital deployed towards climate risks/opportunities — present, >= 0.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function ifrsS2CapitalDeployment(array $o): bool {
		return self::nonNegNumber($o, 'climateCapitalDeployed');

	}//end ifrsS2CapitalDeployment()

	/**
	 * an entity applying a carbon price discloses a positive price/tCO2e
	 * (conditional consistency, same shape as ESRS E1-8).
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function ifrsS2InternalCarbonPrice(array $o): bool {
		return self::internalCarbonPriceConsistent($o, 'internalCarbonPricingApplied', 'internalCarbonPrice');

	}//end ifrsS2InternalCarbonPrice()

	/**
	 * % of executive remuneration linked to climate considerations (0-100 %).
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function ifrsS2RemunerationLink(array $o): bool {
		return self::percentInRange($o, 'remunerationLinkedToClimatePct');

	}//end ifrsS2RemunerationLink()

	/**
	 * industry-based metrics — a non-empty list of disclosed SASB/industry
	 * metric codes.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function ifrsS2IndustryMetrics(array $o): bool {
		return self::nonEmptyStringList($o, 'industryMetrics');

	}//end ifrsS2IndustryMetrics()

	/**
	 * each climate-related target carries a metric, base period and whether
	 * it is absolute or intensity-based — every climate (E1) target is
	 * well-typed.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function ifrsS2ClimateTargets(array $o): bool {
		return self::climateTargetsTyped($o);

	}//end ifrsS2ClimateTargets()
}
