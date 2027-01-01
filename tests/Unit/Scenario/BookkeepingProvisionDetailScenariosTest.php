<?php

/**
 * Scenario tests for the provision detail schemas of the bookkeeping-voorzieningen-claims spec.
 *
 * Each test reads the schemas the app ships and asserts that they can hold what
 * one spec scenario says is recorded. The best-estimate sums in those scenarios
 * are worked out by the person or the actuary, not by app code, so they are not
 * asserted here.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Scenario
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/bookkeeping-voorzieningen-claims/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Scenario;

use OCA\Shillinq\Tests\Unit\Service\Support\RegisterSchema;
use PHPUnit\Framework\TestCase;

/**
 * One test per provision detail scenario the register schemas decide.
 */
final class BookkeepingProvisionDetailScenariosTest extends TestCase {

	/**
	 * Assert a schema declares each named property with its type and requires it.
	 *
	 * @param string               $slug  The schema slug.
	 * @param array<string,string> $types Property name => expected type.
	 *
	 * @return void
	 */
	private function assertRequiredTypedProperties(string $slug, array $types): void {
		$schema = RegisterSchema::schema(slug: $slug);

		foreach ($types as $property => $type) {
			self::assertArrayHasKey($property, $schema['properties'], "{$slug} declares {$property}");
			self::assertSame($type, $schema['properties'][$property]['type'], "{$slug}.{$property} type");
			self::assertContains($property, $schema['required'], "{$slug} requires {$property}");
		}
	}//end assertRequiredTypedProperties()

	/**
	 * Scenario: Jubileumvoorziening 25/40 jaar per CAO Metaal & Techniek.
	 *
	 * The jubilee detail carries the CAO reference, the eligible employee count,
	 * the average service years and the turnover-corrected probability, each
	 * required, and the provision it belongs to carries the best estimate.
	 *
	 * @return void
	 */
	public function testAJubileeProvisionRecordsTheCaoReferenceAndTheHeadcountInputs(): void {
		$this->assertRequiredTypedProperties(
			slug: 'JubileumvoorzieningDetail',
			types: [
				'caoReference' => 'string',
				'eligibleEmployees' => 'integer',
				'averageServiceYears' => 'number',
				'probabilityOfReachingMilestone' => 'number',
			]
		);

		self::assertSame('number', RegisterSchema::schema(slug: 'Provision')['properties']['bestEstimate']['type']);
	}//end testAJubileeProvisionRecordsTheCaoReferenceAndTheHeadcountInputs()

	/**
	 * Scenario: Garantievoorziening op basis van 1,5% historische claimrate.
	 *
	 * The warranty detail carries the revenue base of the period and the
	 * historical claim rate, each required, and the provision carries the best
	 * estimate with a low and a high bound of the range.
	 *
	 * @return void
	 */
	public function testAWarrantyProvisionRecordsTheRevenueBaseAndTheClaimRate(): void {
		$this->assertRequiredTypedProperties(
			slug: 'GarantievoorzieningDetail',
			types: [
				'revenueBaseInPeriod' => 'number',
				'historicalClaimRate' => 'number',
			]
		);

		$provision = RegisterSchema::schema(slug: 'Provision')['properties'];
		foreach (['bestEstimate', 'rangeLow', 'rangeHigh'] as $property) {
			self::assertSame('number', $provision[$property]['type'], "Provision.{$property} type");
		}
	}//end testAWarrantyProvisionRecordsTheRevenueBaseAndTheClaimRate()
}//end class
