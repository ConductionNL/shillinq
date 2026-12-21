<?php

/**
 * Scenarios of the form "a record without or with this value is refused", over
 * the real merged register.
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
 * @spec openspec/specs/bookkeeping-schatkistbankieren/spec.md
 * @spec openspec/specs/bookkeeping-general-ledger/spec.md
 * @spec openspec/specs/bookings-confirm-flow/spec.md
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
final class RequiredFieldRefusalScenariosTest extends TestCase
{
    /**
     * Scenario: A position without a business date is refused.
     *
     * @return void
     */
    public function testATreasuryPositionWithoutABusinessDateIsRefused(): void
    {
        $position = ['administrationId' => 'adm-1', 'businessDate' => '2026-03-02'];
        $this->assertSame(expected: [], actual: RegisterSchema::errors(slug: 'SchatkistPosition', object: $position));

        unset($position['businessDate']);
        $errors = RegisterSchema::errors(slug: 'SchatkistPosition', object: $position);
        $this->assertNotSame(expected: [], actual: $errors);
        $this->assertStringContainsString(needle: 'businessDate', haystack: (string)json_encode($errors));
    }//end testATreasuryPositionWithoutABusinessDateIsRefused()

    /**
     * Scenario: Token validation rejects missing appointmentId (the schema also asks for a tokenId).
     *
     * @return void
     */
    public function testAConfirmationTokenNeedsItsRequiredFields(): void
    {
        $token = ['tokenId' => 'ct-001', 'appointmentId' => 'apt-001', 'tokenString' => 'tok-abc', 'expiresAt' => '2026-06-01T10:00:00Z', 'status' => 'active'];
        $this->assertSame(expected: [], actual: RegisterSchema::errors(slug: 'ConfirmationToken', object: $token), message: 'a token with its required fields passes');

        $required = RegisterSchema::schema(slug: 'ConfirmationToken')['required'];
        foreach (['tokenId', 'appointmentId', 'tokenString', 'expiresAt'] as $field) {
            $this->assertContains(needle: $field, haystack: $required, message: $field . ' is required');
        }

        $without = $token;
        unset($without['appointmentId']);
        $errors = RegisterSchema::errors(slug: 'ConfirmationToken', object: $without);
        $this->assertNotSame(expected: [], actual: $errors);
        $this->assertStringContainsString(needle: 'appointmentId', haystack: (string)json_encode($errors));
    }//end testAConfirmationTokenNeedsItsRequiredFields()

    /**
     * Scenario: Depreciation method enum is validated.
     *
     * @return void
     */
    public function testAnUnknownDepreciationMethodIsRefused(): void
    {
        $asset = [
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
        $this->assertSame(expected: [], actual: RegisterSchema::errors(slug: 'FixedAsset', object: $asset));

        foreach (['degressive', 'units-of-production', 'none'] as $method) {
            $this->assertSame(expected: [], actual: RegisterSchema::errors(slug: 'FixedAsset', object: ['depreciationMethod' => $method] + $asset), message: $method . ' is a method');
        }

        $errors = RegisterSchema::errors(slug: 'FixedAsset', object: ['depreciationMethod' => 'accelerated'] + $asset);
        $this->assertNotSame(expected: [], actual: $errors);
        $this->assertStringContainsString(needle: 'depreciationMethod', haystack: (string)json_encode($errors));
    }//end testAnUnknownDepreciationMethodIsRefused()

    /**
     * Scenario: Negative amounts are rejected.
     *
     * @return void
     */
    public function testAGeneralLedgerLineWithANegativeAmountIsRefused(): void
    {
        $line = [
            'transactionId' => '5d1f3a52-0c1e-4f0e-9a37-1b6f1d2e7c10',
            'lineNumber'    => 1,
            'accountNumber' => '1000',
            'side'          => 'debit',
            'amount'        => 100,
            'currency'      => 'EUR',
        ];
        $this->assertSame(expected: [], actual: RegisterSchema::errors(slug: 'GLLine', object: $line));

        $errors = RegisterSchema::errors(slug: 'GLLine', object: ['amount' => -100] + $line);
        $this->assertNotSame(expected: [], actual: $errors);
        $this->assertStringContainsString(needle: 'amount', haystack: (string)json_encode($errors));
    }//end testAGeneralLedgerLineWithANegativeAmountIsRefused()
}//end class
