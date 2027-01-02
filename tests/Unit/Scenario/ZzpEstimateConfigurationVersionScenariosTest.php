<?php

/**
 * Scenario tests for the estimate configuration version of bookkeeping-zzp-tax-regime.
 *
 * The test reads the schemas the register ships.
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
 * A tax estimate pins the configuration version it was computed with.
 */
final class ZzpEstimateConfigurationVersionScenariosTest extends TestCase {

	/**
	 * Scenario: Estimate captures configuration version used.
	 *
	 * @return void
	 */
	public function testEstimateCapturesTheConfigurationVersionUsed(): void {
		$estimate = RegisterSchema::schema(slug: 'TaxEstimate');
		$configuration = RegisterSchema::schema(slug: 'TaxRegimeConfiguration');

		$this->assertSame(expected: 'string', actual: $estimate['properties']['configurationVersionId']['type']);
		$this->assertContains(needle: 'configurationVersionId', haystack: $estimate['required']);
		$this->assertArrayHasKey(key: 'versionId', array: $configuration['properties']);

		// A stored value, not a calculation: a later configuration version cannot change it.
		$calculations = $estimate['x-openregister-calculations'] ?? [];
		$this->assertArrayNotHasKey(key: 'configurationVersionId', array: $calculations);

		// A new estimate supersedes the old one, which stays as the record of v1.
		$lifecycle = $estimate['x-openregister-lifecycle'];
		$this->assertArrayHasKey(key: 'superseded', array: $lifecycle['states']);
		$this->assertSame(expected: 'current', actual: $lifecycle['transitions']['supersede']['from']);
	}//end testEstimateCapturesTheConfigurationVersionUsed()
}//end class
