<?php

/**
 * The KvK lookup declared on the customer and supplier schemas and its connection entry.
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
 * @spec openspec/specs/contact-kvk-lookup/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Scenario;

use OCA\Shillinq\Tests\Unit\Service\Support\RegisterSchema;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;

/**
 * Proves the declarations a form reads to offer the KvK lookup.
 */
class KvkLookupDeclarationScenariosTest extends TestCase
{
    /**
     * The `x-openregister-property-source` of a schema's KvK number, as imported.
     *
     * @param string $slug The schema slug.
     *
     * @return array<string,mixed>
     */
    private function lookupOf(string $slug): array
    {
        RegisterSchema::schema(slug: 'Account');
        $schemas = (new ReflectionProperty(RegisterSchema::class, 'register'))->getValue()['components']['schemas'];

        return $schemas[$slug]['properties']['kvkNumber']['x-openregister-property-source'];
    }

    /**
     * Scenarios: The published schema carries the lookup; The same holds for a supplier.
     *
     * @return void
     */
    public function testCustomerAndSupplierKvkNumbersNameTheKvkProvider(): void
    {
        foreach (['CustomerMaster', 'Payee'] as $slug) {
            $lookup = $this->lookupOf(slug: $slug);

            $this->assertSame(expected: 'kvk', actual: $lookup['provider'], message: $slug);
            $this->assertSame(expected: 'default', actual: $lookup['mode'], message: $slug);
        }
    }

    /**
     * Scenario: Adding a supplier from the KvK (the fill map the form applies).
     *
     * @return void
     */
    public function testTheFillMapsCarryTheDetailsTheSpecNames(): void
    {
        $customer = $this->lookupOf(slug: 'CustomerMaster')['config']['fill'];
        $supplier = $this->lookupOf(slug: 'Payee')['config']['fill'];

        $this->assertSame(expected: ['legalName', 'tradeName'], actual: array_keys($customer));
        $this->assertSame(
            expected: ['name', 'tradingName', 'address.street', 'address.postcode', 'address.city', 'address.country'],
            actual: array_keys($supplier)
        );
        $this->assertSame(expected: 'naam', actual: $supplier['name']);
    }

    /**
     * Scenario: An admin sees the connection to set up.
     *
     * @return void
     */
    public function testTheKvkConnectionIsListedWithItsSourceTemplateAndASetupMessage(): void
    {
        $connections = json_decode(
            (string) file_get_contents(dirname(__DIR__, 3) . '/lib/Settings/connections.json'),
            true,
            512,
            JSON_THROW_ON_ERROR
        )['connections'];
        $kvk         = array_values(array_filter($connections, static fn (array $c): bool => $c['key'] === 'kvk'))[0];

        $this->assertSame(expected: 'KvK Handelsregister', actual: $kvk['title']);
        $this->assertSame(expected: 'kvk', actual: $kvk['sourceTemplate']);
        $this->assertStringContainsString(needle: 'Link the KvK source', haystack: $kvk['unconfiguredMessage']);
        $this->assertNotSame(expected: false, actual: $kvk['available'] ?? true);
    }
}
