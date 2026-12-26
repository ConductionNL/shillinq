<?php

/**
 * Unit tests for the SustainabilityRules3 predicates, run through their host SustainabilityChecks.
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
use OCA\Shillinq\Standards\Support\SustainabilityRules3;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

/**
 * The governance and IFRS S2 predicates of SustainabilityRules3 with the host's real field helpers.
 */
final class SustainabilityRules3Test extends TestCase {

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
		self::assertContains(needle: SustainabilityRules3::class, haystack: class_uses(SustainabilityChecks::class));
	}//end testTheHostUsesTheTrait()

	/**
	 * Each predicate passes on a complete object and fails when one field breaks it.
	 *
	 * @return array<string, array{0: string, 1: array<string, mixed>, 2: bool}>
	 */
	public static function cases(): array {
		return [
			'payment practices complete' => [
				'esrsG16PaymentPractices',
				['averageDaysToPay' => 28, 'standardPaymentTermDays' => 30, 'latePaymentProceedings' => 0],
				true,
			],
			'payment proceedings missing'   => ['esrsG16PaymentPractices', ['averageDaysToPay' => 28, 'standardPaymentTermDays' => 30], false],
			'IFRS scope 1'                  => ['ifrsS2GhgScope1', ['ghgScope1' => '0'], true],
			'IFRS scope 1 negative'         => ['ifrsS2GhgScope1', ['ghgScope1' => -2], false],
			'IFRS scope 2 location based'   => ['ifrsS2GhgScope2', ['ghgScope2LocationBased' => 7], true],
			'IFRS scope 2 missing'          => ['ifrsS2GhgScope2', [], false],
			'capital deployed'              => ['ifrsS2CapitalDeployment', ['climateCapitalDeployed' => 250000], true],
			'capital deployed negative'     => ['ifrsS2CapitalDeployment', ['climateCapitalDeployed' => -1], false],
			'no internal price, not used'   => ['ifrsS2InternalCarbonPrice', ['internalCarbonPricingApplied' => 'false'], true],
			'internal price used, missing'  => ['ifrsS2InternalCarbonPrice', ['internalCarbonPricingApplied' => true], false],
			'remuneration share'            => ['ifrsS2RemunerationLink', ['remunerationLinkedToClimatePct' => 15], true],
			'remuneration share negative'   => ['ifrsS2RemunerationLink', ['remunerationLinkedToClimatePct' => -15], false],
			'industry metrics listed'       => ['ifrsS2IndustryMetrics', ['industryMetrics' => ['EM-RE-130a.1']], true],
			'no industry metrics'           => ['ifrsS2IndustryMetrics', ['industryMetrics' => []], false],
			'consumers target'              => ['esrsS45ConsumersTargets', ['targets' => [self::target(matter: 'S4')]], true],
			'consumers target missing'      => ['esrsS45ConsumersTargets', ['targets' => [self::target(matter: 'S3')]], false],
			'corruption counted' => [
				'esrsG14CorruptionIncidents',
				['corruptionIncidents' => 3, 'corruptionConvictions' => 1, 'corruptionFines' => 0],
				true,
			],
			'convictions above incidents' => [
				'esrsG14CorruptionIncidents',
				['corruptionIncidents' => 3, 'corruptionConvictions' => 4, 'corruptionFines' => 0],
				false,
			],
			'climate target typed' => [
				'ifrsS2ClimateTargets',
				['targets' => [self::target(matter: 'E1', extra: ['metric' => 'tCO2e', 'targetType' => 'absolute'])]],
				true,
			],
			'climate target type unknown' => [
				'ifrsS2ClimateTargets',
				['targets' => [self::target(matter: 'E1', extra: ['metric' => 'tCO2e', 'targetType' => 'relative'])]],
				false,
			],
			'no climate target' => [
				'ifrsS2ClimateTargets',
				['targets' => [self::target(matter: 'E2', extra: ['metric' => 'tCO2e', 'targetType' => 'absolute'])]],
				false,
			],
			'not a financial entity'        => ['ifrsS2FinancedEmissions', ['financialSectorEntity' => false], true],
			'financed emissions given'      => ['ifrsS2FinancedEmissions', ['financialSectorEntity' => true, 'financedEmissions' => 100], true],
			'financed emissions missing'    => ['ifrsS2FinancedEmissions', ['financialSectorEntity' => true], false],
			'IFRS scope 3 categorised'      => ['ifrsS2GhgScope3', ['ghgScope3' => 30, 'scope3Categories' => [['category' => '3-cat-01']]], true],
			'IFRS scope 3 no categories'    => ['ifrsS2GhgScope3', ['ghgScope3' => 30, 'scope3Categories' => []], false],
			'transition risk'               => ['ifrsS2TransitionRiskExposure', ['transitionRiskAmount' => 100, 'transitionRiskPct' => 10], true],
			'transition risk above 100'     => ['ifrsS2TransitionRiskExposure', ['transitionRiskAmount' => 100, 'transitionRiskPct' => 110], false],
			'physical risk'                 => ['ifrsS2PhysicalRiskExposure', ['physicalRiskAmount' => 100, 'physicalRiskPct' => 10], true],
			'physical risk negative'        => ['ifrsS2PhysicalRiskExposure', ['physicalRiskAmount' => -100, 'physicalRiskPct' => 10], false],
			'climate opportunity' => [
				'ifrsS2OpportunitiesExposure',
				['climateOpportunityAmount' => 100, 'climateOpportunityPct' => 10],
				true,
			],
			'climate opportunity share missing'=> ['ifrsS2OpportunitiesExposure', ['climateOpportunityAmount' => 100], false],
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
