<?php

/**
 * SustainabilityRules2 (rule predicates).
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
 * ESRS E5, S1 to S4 and G1 sustainability rules (circular economy, workforce, communities, consumers, conduct) of SustainabilityChecks. The predicates here call the host class's private static field helpers through self::.
 *
 * @spec openspec/specs/bookkeeping-rule-engine/spec.md
 */
trait SustainabilityRules2 {
	/**
	 * E3-4: total water consumption in m3, the share in water-risk areas
	 * (0-100 %), and water intensity = consumption / net revenue.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function esrsE34WaterConsumption(array $o): bool {
		return self::nonNegNumber($o, 'waterConsumption')
			&& self::percentInRange($o, 'waterConsumptionAtRiskPct')
			&& self::intensityConsistent($o, 'waterConsumption', 'waterIntensity');

	}//end esrsE34WaterConsumption()

	/**
	 * E4-4: measurable biodiversity targets — at least one E4 target.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function esrsE44BiodiversityTargets(array $o): bool {
		return self::hasTargetForMatter($o, 'E4');

	}//end esrsE44BiodiversityTargets()

	/**
	 * E4-5: biodiversity impact metrics — land-use change (ha) and the count
	 * of sites near biodiversity-sensitive areas — both present and >= 0.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function esrsE45BiodiversityImpactMetrics(array $o): bool {
		return self::nonNegNumber($o, 'landUseChangeHectares')
			&& self::nonNegNumber($o, 'sitesNearBiodiversitySensitiveAreas');

	}//end esrsE45BiodiversityImpactMetrics()

	/**
	 * E5-3: measurable circular-economy targets — at least one E5 target.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function esrsE53CircularTargets(array $o): bool {
		return self::hasTargetForMatter($o, 'E5');

	}//end esrsE53CircularTargets()

	/**
	 * E5-4: resource inflows — total weight of materials used and the share
	 * of biological + secondary (recycled) materials (each share 0-100 %,
	 * and the two shares do not jointly exceed 100 %).
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function esrsE54ResourceInflows(array $o): bool {
		return self::resourceInflowsConsistent($o);

	}//end esrsE54ResourceInflows()

	/**
	 * E5-5: resource outflows — total waste in tonnes split into the share
	 * diverted from disposal and the share directed to disposal, which sum
	 * to 100 %.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function esrsE55ResourceOutflowsWaste(array $o): bool {
		return self::wasteSplitConsistent($o);

	}//end esrsE55ResourceOutflowsWaste()

	/**
	 * S1-6: total employees by head count broken down by gender — the gender
	 * breakdown sums to the headcount.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function esrsS16EmployeeHeadcount(array $o): bool {
		return self::headcountGenderConsistent($o);

	}//end esrsS16EmployeeHeadcount()

	/**
	 * S1-7: total non-employees in own workforce — present and >= 0.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function esrsS17NonEmployees(array $o): bool {
		return self::nonNegNumber($o, 'nonEmployees');

	}//end esrsS17NonEmployees()

	/**
	 * S1-8: % of employees covered by collective bargaining (0-100 %).
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function esrsS18CollectiveBargaining(array $o): bool {
		return self::percentInRange($o, 'collectiveBargainingCoveragePct');

	}//end esrsS18CollectiveBargaining()

	/**
	 * S1-9: gender distribution at top management (a share that sums with its
	 * complement to the management head count is not modelled flat; here the
	 * female-share at top management is a 0-100 % datapoint) and the
	 * distribution of employees by age band summing to the headcount.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function esrsS19DiversityMetrics(array $o): bool {
		return self::percentInRange($o, 'topManagementFemalePct')
			&& self::ageBandsConsistent($o);

	}//end esrsS19DiversityMetrics()

	/**
	 * S1-14: health-and-safety — % of workforce covered by the H&S system
	 * (0-100 %) and the recordable-accidents count and fatalities count
	 * (both >= 0, fatalities <= accidents).
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function esrsS114HealthSafety(array $o): bool {
		return self::healthSafetyConsistent($o);

	}//end esrsS114HealthSafety()

	/**
	 * S1-16: gender pay gap (a %, may be negative) and the CEO-to-median
	 * total-remuneration ratio (>= 0).
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function esrsS116PayGap(array $o): bool {
		return self::isNumber($o, 'genderPayGapPct')
			&& self::nonNegNumber($o, 'ceoPayRatio');

	}//end esrsS116PayGap()

	/**
	 * S1-17: number of discrimination incidents and the related fines amount
	 * (both present and >= 0).
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function esrsS117IncidentsDiscrimination(array $o): bool {
		return self::nonNegNumber($o, 'discriminationIncidents')
			&& self::nonNegNumber($o, 'discriminationFines');

	}//end esrsS117IncidentsDiscrimination()

	/**
	 * S2-5: time-bound, outcome-oriented value-chain-worker targets — at
	 * least one S2 target.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function esrsS25VcWorkersTargets(array $o): bool {
		return self::hasTargetForMatter($o, 'S2');

	}//end esrsS25VcWorkersTargets()

	/**
	 * S3-5: affected-community targets — at least one S3 target.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function esrsS35CommunitiesTargets(array $o): bool {
		return self::hasTargetForMatter($o, 'S3');

	}//end esrsS35CommunitiesTargets()
}
