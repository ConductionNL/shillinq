<?php

/**
 * Scenario tests for the TaxRegimeConfiguration scenarios of the ZZP tax regime spec.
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
 * Proves what the TaxRegimeConfiguration schema accepts for the category mapping an administrator edits.
 */
final class BookkeepingZzpTaxRegimeConfigurationScenariosTest extends TestCase {

	/**
	 * A ZZP configuration whose single account 4150 overrides the range around it.
	 *
	 * @return array<string,mixed>
	 */
	private function configuration(): array {
		return [
			'administrationId'     => '11111111-1111-4111-8111-111111111111',
			'fiscalYear'           => 2026,
			'regimeType'           => 'zzp-sole-trader',
			'name'                 => 'ZZP 2026',
			'incomeTaxRate'        => 0.25,
			'filingDeadline'       => '2027-05-01',
			'categoryMappingRules' => ['4100-4149' => 'self-employment-income', '4150' => 'real-estate-income'],
			'versionId'            => 'zzp-2026-v1',
			'effectiveFrom'        => '2026-01-01',
			'status'               => 'active',
		];
	}//end configuration()

	/**
	 * Scenarios: Administrator customizes category mapping, Administrator overrides a single account.
	 *
	 * @spec openspec/specs/bookkeeping-zzp-tax-regime/spec.md#scenario-administrator-customizes-category-mapping
	 * @spec openspec/specs/bookkeeping-zzp-tax-regime/spec.md#scenario-administrator-overrides-a-single-account
	 *
	 * @return void
	 */
	public function testAConfigurationAcceptsARangeAndASingleAccountOverride(): void {
		$this->assertSame(expected: [], actual: RegisterSchema::errors(slug: 'TaxRegimeConfiguration', object: $this->configuration()));

		$remapped = ['categoryMappingRules' => ['4100-4149' => 'self-employment-income', '4150' => 'consulting-income']] + $this->configuration();
		$this->assertSame(expected: [], actual: RegisterSchema::errors(slug: 'TaxRegimeConfiguration', object: $remapped));

		$withoutRules = $this->configuration();
		unset($withoutRules['categoryMappingRules']);
		$this->assertNotSame(expected: [], actual: RegisterSchema::errors(slug: 'TaxRegimeConfiguration', object: $withoutRules));
	}//end testAConfigurationAcceptsARangeAndASingleAccountOverride()

	/**
	 * The rate is a decimal between 0 and 1, so the spec's "25%" is entered as 0.25.
	 *
	 * @spec openspec/specs/bookkeeping-zzp-tax-regime/spec.md
	 *
	 * @return void
	 */
	public function testTheIncomeTaxRateIsADecimalNotAPercentage(): void {
		$percentage = ['incomeTaxRate' => 25.0] + $this->configuration();
		$decimal = ['incomeTaxRate' => 0.26] + $this->configuration();

		$this->assertNotSame(expected: [], actual: RegisterSchema::errors(slug: 'TaxRegimeConfiguration', object: $percentage));
		$this->assertSame(expected: [], actual: RegisterSchema::errors(slug: 'TaxRegimeConfiguration', object: $decimal));
	}//end testTheIncomeTaxRateIsADecimalNotAPercentage()

	/**
	 * Scenario: Default mapping follows RGS standard (drift pinned).
	 *
	 * The schema carries only an example mapping, and it maps 4100-4199 to real-estate income,
	 * where the scenario maps 4000-4199 to income categories; nothing seeds a default.
	 *
	 * @spec openspec/specs/bookkeeping-zzp-tax-regime/spec.md#scenario-default-mapping-follows-rgs-standard
	 * @spec openspec/specs/bookkeeping-zzp-tax-regime/spec.md#scenario-default-zzp-configuration-initializes-on-install
	 *
	 * @return void
	 */
	public function testTheSchemaCarriesOnlyAnExampleMappingNotARgsDefault(): void {
		$rules = RegisterSchema::schema(slug: 'TaxRegimeConfiguration')['properties']['categoryMappingRules'];

		$this->assertArrayNotHasKey(key: 'default', array: $rules);
		$example = [
			'4000-4099' => 'self-employment-income',
			'4100-4199' => 'real-estate-income',
			'6000-6199' => 'deductible-business-expenses',
			'6200-6299' => 'deductible-professional-fees',
		];
		$this->assertSame(expected: $example, actual: $rules['example']);
	}//end testTheSchemaCarriesOnlyAnExampleMappingNotARgsDefault()
}
