<?php

/**
 * Proves the FixedAsset schema accepts a minimal asset and refuses one without its required fields.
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
 * @spec openspec/specs/bookkeeping-fixed-assets-depreciation/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Scenario;

use OCA\Shillinq\Tests\Unit\Service\Support\RegisterSchema;
use PHPUnit\Framework\TestCase;

/**
 * Schema scenarios of the fixed-assets spec.
 */
class FixedAssetSchemaScenariosTest extends TestCase {

	/**
	 * A FixedAsset with the required fields only.
	 *
	 * @return array<string,mixed>
	 */
	private function asset(): array {
		return [
			'assetNumber'                      => 'ASSET-2026-0001',
			'name'                             => 'Company Car',
			'assetCategory'                    => 'machinery',
			'acquisitionDate'                  => '2026-01-15',
			'acquisitionCost'                  => 25000,
			'currency'                         => 'EUR',
			'usefulLifeMonths'                 => 60,
			'residualValue'                    => 0,
			'depreciationMethod'               => 'linear',
			'assetAccountNumber'               => '0220',
			'accumulatedDepAccountNumber'      => '0225',
			'depreciationExpenseAccountNumber' => '4500',
			'lifecycleState'                   => 'active',
			'administrationId'                 => 'adm-1',
		];
	}//end asset()

	/**
	 * Scenario: Schema validator accepts a minimal asset.
	 *
	 * @spec openspec/specs/bookkeeping-fixed-assets-depreciation/spec.md#scenario-schema-validator-accepts-a-minimal-asset
	 *
	 * @return void
	 */
	public function testAMinimalFixedAssetIsAccepted(): void {
		self::assertSame([], RegisterSchema::errors(slug: 'FixedAsset', object: $this->asset()));
	}//end testAMinimalFixedAssetIsAccepted()

	/**
	 * Each required field is refused when missing, and an unknown method or lifecycle state is refused.
	 *
	 * @spec openspec/specs/bookkeeping-fixed-assets-depreciation/spec.md#scenario-schema-validator-accepts-a-minimal-asset
	 *
	 * @return void
	 */
	public function testAFixedAssetWithoutARequiredFieldOrWithAnUnknownValueIsRefused(): void {
		// Currency and lifecycleState carry a schema default, so leaving them out is not an error.
		foreach (array_diff(array_keys($this->asset()), ['currency', 'lifecycleState']) as $field) {
			$object = $this->asset();
			unset($object[$field]);
			self::assertNotSame([], RegisterSchema::errors(slug: 'FixedAsset', object: $object), "an asset without {$field} is refused");
		}

		$unknownMethod = array_merge($this->asset(), ['depreciationMethod' => 'whenever']);
		self::assertNotSame([], RegisterSchema::errors(slug: 'FixedAsset', object: $unknownMethod));

		$unknownState = array_merge($this->asset(), ['lifecycleState' => 'lost']);
		self::assertNotSame([], RegisterSchema::errors(slug: 'FixedAsset', object: $unknownState));
	}//end testAFixedAssetWithoutARequiredFieldOrWithAnUnknownValueIsRefused()
}//end class
