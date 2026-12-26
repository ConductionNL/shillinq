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
		self::assertContains(SustainabilityRules2::class, class_uses(SustainabilityChecks::class));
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
			'land use and sites'            => ['esrsE45BiodiversityImpactMetrics', ['landUseChangeHectares' => 0.5, 'sitesNearBiodiversitySensitiveAreas' => 0], true],
			'sites missing'                 => ['esrsE45BiodiversityImpactMetrics', ['landUseChangeHectares' => 0.5], false],
			'pay gap may be negative'       => ['esrsS116PayGap', ['genderPayGapPct' => -3.5, 'ceoPayRatio' => 12], true],
			'pay ratio negative'            => ['esrsS116PayGap', ['genderPayGapPct' => 4, 'ceoPayRatio' => -1], false],
			'pay gap not a number'          => ['esrsS116PayGap', ['genderPayGapPct' => 'n.v.t.', 'ceoPayRatio' => 12], false],
			'discrimination counted'        => ['esrsS117IncidentsDiscrimination', ['discriminationIncidents' => 0, 'discriminationFines' => 0], true],
			'discrimination fines missing'  => ['esrsS117IncidentsDiscrimination', ['discriminationIncidents' => 2], false],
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
