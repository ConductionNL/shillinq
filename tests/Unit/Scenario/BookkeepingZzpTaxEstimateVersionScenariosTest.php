<?php

/**
 * Scenario test for how a TaxEstimate keeps the configuration version it was computed with.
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
 * @spec openspec/specs/bookkeeping-zzp-tax-regime/spec.md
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
 * Proves the register keeps an estimate tied to the configuration version that produced it.
 */
final class BookkeepingZzpTaxEstimateVersionScenariosTest extends TestCase {

	/**
	 * A complete estimate computed under the given configuration version.
	 *
	 * @param string $version The configuration version id the estimate used
	 * @param string $status  The estimate's status
	 *
	 * @return array<string,mixed>
	 */
	private function estimate(string $version, string $status): array {
		return [
			'administrationId'         => '11111111-1111-4111-8111-111111111111',
			'fiscalYear'               => 2026,
			'snapshotDate'             => '2026-06-30',
			'configurationVersionId'   => $version,
			'ytdTaxableIncome'         => 40000,
			'ytdTaxableExpenses'       => 10000,
			'ytdNetIncome'             => 30000,
			'estimatedAnnualIncome'    => 80000,
			'estimatedAnnualExpenses'  => 20000,
			'estimatedAnnualNetIncome' => 60000,
			'estimatedTaxableIncome'   => 55000,
			'estimatedIncomeTax'       => 13750,
			'estimatedNetLiability'    => 13750,
			'currency'                 => 'EUR',
			'status'                   => $status,
		];
	}//end estimate()

	/**
	 * Scenario: Estimate captures configuration version used.
	 *
	 * An estimate names the configuration version it used, and cannot be stored
	 * without it. A newer estimate under version v2 supersedes the older one
	 * instead of replacing it, so the v1 estimate stays and the two can be compared.
	 *
	 * @spec openspec/specs/bookkeeping-zzp-tax-regime/spec.md#scenario-estimate-captures-configuration-version-used
	 *
	 * @return void
	 */
	public function testAnEstimateKeepsTheConfigurationVersionItWasComputedWith(): void {
		$this->assertSame(expected: [], actual: RegisterSchema::errors(slug: 'TaxEstimate', object: $this->estimate(version: 'zzp-2026-v1', status: 'superseded')));
		$this->assertSame(expected: [], actual: RegisterSchema::errors(slug: 'TaxEstimate', object: $this->estimate(version: 'zzp-2026-v2', status: 'current')));

		$withoutVersion = $this->estimate(version: 'zzp-2026-v1', status: 'current');
		unset($withoutVersion['configurationVersionId']);
		$this->assertNotSame(expected: [], actual: RegisterSchema::errors(slug: 'TaxEstimate', object: $withoutVersion));

		$schema = RegisterSchema::schema(slug: 'TaxEstimate');
		$this->assertSame(['current', 'superseded'], $schema['properties']['status']['enum']);
		$this->assertContains('configurationVersionId', $schema['required']);
	}//end testAnEstimateKeepsTheConfigurationVersionItWasComputedWith()
}//end class
