<?php

/**
 * Scenarios of the fixed-assets spec that the FixedAsset schema decides.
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
 * One test per scenario.
 */
final class FixedAssetsSchemaScenariosTest extends TestCase
{
    /**
     * Scenario: Schema validator accepts a minimal asset.
     *
     * The spec names its fields with the first draft's names; the schema asks for
     * the same facts under the names it ships (acquisitionDate for purchaseDate).
     *
     * @return void
     */
    public function testTheSchemaAcceptsAMinimalAsset(): void
    {
        $minimal = [
            'assetNumber'                      => 'ASSET-2026-0001',
            'name'                             => 'Company Car',
            'assetCategory'                    => 'vehicles',
            'acquisitionDate'                  => '2026-01-15',
            'acquisitionCost'                  => 25000,
            'currency'                         => 'EUR',
            'usefulLifeMonths'                 => 60,
            'residualValue'                    => 0,
            'depreciationMethod'               => 'linear',
            'assetAccountNumber'               => '0400',
            'accumulatedDepAccountNumber'      => '0410',
            'depreciationExpenseAccountNumber' => '4500',
            'lifecycleState'                   => 'active',
            'administrationId'                 => 'adm-1',
        ];
        $this->assertSame(expected: [], actual: RegisterSchema::errors(slug: 'FixedAsset', object: $minimal));

        $required = RegisterSchema::schema(slug: 'FixedAsset')['required'];
        $this->assertSame(expected: array_keys($minimal), actual: $required, message: 'the minimal asset is exactly the required set');

        unset($minimal['acquisitionCost']);
        $errors = RegisterSchema::errors(slug: 'FixedAsset', object: $minimal);
        $this->assertStringContainsString(needle: 'acquisitionCost', haystack: (string)json_encode($errors));
    }//end testTheSchemaAcceptsAMinimalAsset()
}//end class
