<?php

/**
 * Unit tests for the SustainabilityRules2 predicates, run through their host SustainabilityChecks.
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
use OCA\Shillinq\Standards\Support\SustainabilityRules2;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

/**
 * The workforce, biodiversity and pay predicates of SustainabilityRules2 with the host's real field helpers.
 */
final class SustainabilityRules2Test extends TestCase {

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
		self::assertContains(needle: SustainabilityRules2::class, haystack: class_uses(SustainabilityChecks::class));
	}//end testTheHostUsesTheTrait()

	/**
	 * Each predicate passes on a complete object and fails when one field breaks it.
	 *
	 * @return array<string, array{0: string, 1: array<string, mixed>, 2: bool}>
	 */
	public static function cases(): array {
		return [
			'non-employees counted'         => ['esrsS17NonEmployees', ['nonEmployees' => 12], true],
			'non-employees negative'        => ['esrsS17NonEmployees', ['nonEmployees' => -1], false],
			'bargaining share in range'     => ['esrsS18CollectiveBargaining', ['collectiveBargainingCoveragePct' => 100], true],
			'bargaining share above 100'    => ['esrsS18CollectiveBargaining', ['collectiveBargainingCoveragePct' => 100.1], false],
			'land use and sites' => [
				'esrsE45BiodiversityImpactMetrics',
				['landUseChangeHectares' => 0.5, 'sitesNearBiodiversitySensitiveAreas' => 0],
				true,
			],
			'sites missing'                 => ['esrsE45BiodiversityImpactMetrics', ['landUseChangeHectares' => 0.5], false],
			'pay gap may be negative'       => ['esrsS116PayGap', ['genderPayGapPct' => -3.5, 'ceoPayRatio' => 12], true],
			'pay ratio negative'            => ['esrsS116PayGap', ['genderPayGapPct' => 4, 'ceoPayRatio' => -1], false],
			'pay gap not a number'          => ['esrsS116PayGap', ['genderPayGapPct' => 'n.v.t.', 'ceoPayRatio' => 12], false],
			'discrimination counted' => [
				'esrsS117IncidentsDiscrimination',
				['discriminationIncidents' => 0, 'discriminationFines' => 0],
				true,
			],
			'discrimination fines missing'  => ['esrsS117IncidentsDiscrimination', ['discriminationIncidents' => 2], false],
			'water consumption'             => ['esrsE34WaterConsumption', self::water(), true],
			'water at risk above 100'       => ['esrsE34WaterConsumption', ['waterConsumptionAtRiskPct' => 120] + self::water(), false],
			'water intensity off'           => ['esrsE34WaterConsumption', ['waterIntensity' => 2] + self::water(), false],
			'biodiversity target'           => ['esrsE44BiodiversityTargets', ['targets' => [self::target(matter: 'E4')]], true],
			'biodiversity target missing'   => ['esrsE44BiodiversityTargets', ['targets' => [self::target(matter: 'E5')]], false],
			'circular target'               => ['esrsE53CircularTargets', ['targets' => [self::target(matter: 'E5')]], true],
			'circular target missing'       => ['esrsE53CircularTargets', ['targets' => [self::target(matter: 'E4')]], false],
			'resource inflows' => [
				'esrsE54ResourceInflows',
				['materialsTotalWeight' => 10, 'biologicalMaterialsSharePct' => 40, 'secondaryMaterialsSharePct' => 60],
				true,
			],
			'inflow shares over 100' => [
				'esrsE54ResourceInflows',
				['materialsTotalWeight' => 10, 'biologicalMaterialsSharePct' => 50, 'secondaryMaterialsSharePct' => 60],
				false,
			],
			'inflow weight negative' => [
				'esrsE54ResourceInflows',
				['materialsTotalWeight' => -1, 'biologicalMaterialsSharePct' => 40, 'secondaryMaterialsSharePct' => 60],
				false,
			],
			'waste split to 100' => [
				'esrsE55ResourceOutflowsWaste',
				['wasteTotalTonnes' => 5, 'wasteDivertedFromDisposalPct' => 70, 'wasteDirectedToDisposalPct' => 30],
				true,
			],
			'waste split over 100' => [
				'esrsE55ResourceOutflowsWaste',
				['wasteTotalTonnes' => 5, 'wasteDivertedFromDisposalPct' => 70, 'wasteDirectedToDisposalPct' => 40],
				false,
			],
			'headcount by gender'           => ['esrsS16EmployeeHeadcount', self::headcount(), true],
			'headcount by gender short'     => ['esrsS16EmployeeHeadcount', ['employeeHeadcountOther' => 0] + self::headcount(), false],
			'diversity complete'            => ['esrsS19DiversityMetrics', self::diversity(), true],
			'age bands short' => [
				'esrsS19DiversityMetrics',
				['employeeAgeBands' => [['band' => '<30', 'count' => 4], ['band' => '30-50', 'count' => 4]]] + self::diversity(),
				false,
			],
			'female share above 100'        => ['esrsS19DiversityMetrics', ['topManagementFemalePct' => 140] + self::diversity(), false],
			'health and safety' => [
				'esrsS114HealthSafety',
				['healthSafetyCoveragePct' => 90, 'recordableAccidents' => 3, 'workRelatedFatalities' => 1],
				true,
			],
			'fatalities above accidents' => [
				'esrsS114HealthSafety',
				['healthSafetyCoveragePct' => 90, 'recordableAccidents' => 3, 'workRelatedFatalities' => 4],
				false,
			],
			'value chain target'            => ['esrsS25VcWorkersTargets', ['targets' => [self::target(matter: 'S2')]], true],
			'value chain target missing'    => ['esrsS25VcWorkersTargets', ['targets' => [self::target(matter: 'S3')]], false],
			'communities target'            => ['esrsS35CommunitiesTargets', ['targets' => [self::target(matter: 'S3')]], true],
			'communities target missing'    => ['esrsS35CommunitiesTargets', ['targets' => [self::target(matter: 'S2')]], false],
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
	 * Water consumption of 50 with an intensity of 0.5 on a revenue of 100.
	 *
	 * @return array<string, mixed>
	 */
	private static function water(): array {
		return ['waterConsumption' => 50, 'waterConsumptionAtRiskPct' => 20, 'netRevenue' => 100, 'waterIntensity' => 0.5];
	}//end water()

	/**
	 * A headcount of 10 split 5, 4 and 1 by gender.
	 *
	 * @return array<string, mixed>
	 */
	private static function headcount(): array {
		return ['employeeHeadcount' => 10, 'employeeHeadcountMale' => 5, 'employeeHeadcountFemale' => 4, 'employeeHeadcountOther' => 1];
	}//end headcount()

	/**
	 * A headcount of 10 in two age bands, with 40 percent women in top management.
	 *
	 * @return array<string, mixed>
	 */
	private static function diversity(): array {
		return [
			'topManagementFemalePct' => 40,
			'employeeHeadcount'      => 10,
			'employeeAgeBands'       => [['band' => '<30', 'count' => 4], ['band' => '30-50', 'count' => 6]],
		];
	}//end diversity()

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
