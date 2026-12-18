<?php

/**
 * SustainabilitySeedRows (rule predicates).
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
 * Seed statement rows (climate, energy and water figures) of SustainabilityChecks. The predicates here call the host class's private static field helpers through self::.
 *
 * @spec openspec/specs/bookkeeping-rule-engine/spec.md
 */
trait SustainabilitySeedRows {
	/**
	 * The one compliant sample statement, assembled section by section in the
	 * order its fields are stored.
	 *
	 * @return array<string, mixed>
	 */
	private static function seedStatement(): array {
		return [
			...self::SEED_REPORTING_CONTEXT,
			...self::seedClimateFigures(),
			...self::seedEnergyFigures(),
			...self::SEED_POLLUTION,
			...self::seedWaterFigures(),
			...self::SEED_NATURE_AND_RESOURCES,
			...self::SEED_WORKFORCE,
			...self::SEED_CONDUCT_AND_CLIMATE_RISK,
			'targets' => self::SEED_TARGETS,
		];

	}//end seedStatement()

	/**
	 * The seeded ESRS E1 climate figures: the GHG scopes, their total and
	 * per-revenue intensity, then the removal and pricing figures.
	 *
	 * @return array<string, mixed>
	 */
	private static function seedClimateFigures(): array {
		$ghg = self::SEED_GHG;
		$ghgTotal = ($ghg['ghgScope1'] + $ghg['ghgScope2LocationBased'] + $ghg['ghgScope3']);

		return [
			...$ghg,
			'ghgTotal' => $ghgTotal,
			'ghgIntensity' => round(($ghgTotal / self::SEED_NET_REVENUE), 8),
			...self::SEED_CLIMATE_INSTRUMENTS,
		];

	}//end seedClimateFigures()

	/**
	 * The seeded energy figures with the renewable share and per-revenue intensity.
	 *
	 * @return array<string, mixed>
	 */
	private static function seedEnergyFigures(): array {
		$energy = self::SEED_ENERGY;

		return [
			...$energy,
			'renewableEnergySharePct' => round((($energy['energyRenewable'] / $energy['energyConsumption']) * 100.0), 6),
			'energyIntensity' => round(($energy['energyConsumption'] / self::SEED_NET_REVENUE), 10),
		];

	}//end seedEnergyFigures()

	/**
	 * The seeded ESRS E3 water figures with the per-revenue intensity.
	 *
	 * @return array<string, mixed>
	 */
	private static function seedWaterFigures(): array {
		$waterConsumption = 25000.0;

		return [
			'waterConsumption' => $waterConsumption,
			'waterConsumptionAtRiskPct' => 15.0,
			'waterIntensity' => round(($waterConsumption / self::SEED_NET_REVENUE), 10),
		];

	}//end seedWaterFigures()

	// ===================== private helpers =====================
}
