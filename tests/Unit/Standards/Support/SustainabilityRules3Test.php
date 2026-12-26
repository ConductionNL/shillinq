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
		self::assertContains(SustainabilityRules3::class, class_uses(SustainabilityChecks::class));
	}//end testTheHostUsesTheTrait()

	/**
	 * Each predicate passes on a complete object and fails when one field breaks it.
	 *
	 * @return array<string, array{0: string, 1: array<string, mixed>, 2: bool}>
	 */
	public static function cases(): array {
		return [
			'payment practices complete'    => ['esrsG16PaymentPractices', ['averageDaysToPay' => 28, 'standardPaymentTermDays' => 30, 'latePaymentProceedings' => 0], true],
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
