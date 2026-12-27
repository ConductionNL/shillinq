<?php

/**
 * Scenarios of bookings-service-catalog that state the shape of the Service
 * schema: uniqueness of the code per administration and the draft, active,
 * archived lifecycle.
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
 * @spec openspec/specs/bookings-service-catalog/spec.md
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
 * One test per scenario, over the real merged register.
 */
final class ServiceCatalogueScenariosTest extends TestCase
{
    /**
     * The Service schema as imported.
     *
     * @return array<string,mixed>
     */
    private function schema(): array
    {
        RegisterSchema::schema(slug: 'Service');

        return (new ReflectionProperty(RegisterSchema::class, 'register'))->getValue()['components']['schemas']['Service'];
    }//end schema()

    /**
     * Scenarios: Service code is unique per administration; the same code can exist in different administrations.
     *
     * @return void
     */
    public function testTheServiceCodeIsUniquePerAdministrationOnly(): void
    {
        $uniqueness = $this->schema()['x-openregister-uniqueness'];

        $this->assertCount(1, $uniqueness);
        $this->assertSame(['administrationId', 'code'], $uniqueness[0]['fields'], 'the pair is unique, the code alone is not');
    }//end testTheServiceCodeIsUniquePerAdministrationOnly()

    /**
     * Scenario: Service can transition from active to archived and back.
     *
     * @return void
     */
    public function testAServiceMovesFromActiveToArchivedAndBack(): void
    {
        $lifecycle = $this->schema()['x-openregister-lifecycle'];

        $this->assertSame('status', $lifecycle['field']);
        $this->assertSame('draft', $lifecycle['initialState']);
        $this->assertSame(['draft', 'active', 'archived'], array_keys($lifecycle['states']));

        $edges = [];
        foreach ($lifecycle['transitions'] as $name => $transition) {
            $edges[$name] = $transition['from'] . '>' . $transition['to'];
        }

        $this->assertSame('active>archived', $edges['archive']);
        $this->assertSame('archived>active', $edges['restore']);
        $this->assertSame('draft>active', $edges['activate']);
    }//end testAServiceMovesFromActiveToArchivedAndBack()

    /**
     * Scenario: Schema validator accepts a minimal service.
     *
     * @return void
     */
    public function testTheMinimalServiceFitsTheSchema(): void
    {
        $schema   = $this->schema();
        $minimal  = [
            'name'             => 'Haircut',
            'code'             => 'haircut',
            'duration'         => 30,
            'basePrice'        => 25.00,
            'currency'         => 'EUR',
            'serviceCategory'  => 'Hair',
            'status'           => 'active',
            'administrationId' => 'adm-1',
        ];

        $unnamed = array_diff($schema['required'], array_keys($minimal));
        foreach ($unnamed as $field) {
            $this->assertTrue(
                array_key_exists('default', $schema['properties'][$field]) || $field === 'serviceId',
                'a required field the example leaves out must default: ' . $field
            );
        }
        $this->assertSame([], array_diff(array_keys($minimal), array_keys($schema['properties'])), 'every field of the example is declared');
        $this->assertSame('integer', $schema['properties']['duration']['type']);
        $this->assertSame('number', $schema['properties']['basePrice']['type']);
        $this->assertSame(1, preg_match('/' . $schema['properties']['currency']['pattern'] . '/', $minimal['currency']));
        $this->assertContains($minimal['status'], $schema['properties']['status']['enum'] ?? ['draft', 'active', 'archived']);
    }//end testTheMinimalServiceFitsTheSchema()

    /**
     * Scenarios: Fixed-price service; Dynamic-price service signals complexity ahead.
     *
     * @return void
     */
    public function testTheServiceSaysWhetherItsBasePriceIsFinal(): void
    {
        $flag = $this->schema()['properties']['dynamicPricing'];

        $this->assertSame('boolean', $flag['type']);
        $this->assertSame(false, $flag['default'] ?? false, 'a service is fixed-price unless it says otherwise');
        $this->assertStringContainsString('basePrice MUST NOT be used as the final price', $flag['description']);
    }//end testTheServiceSaysWhetherItsBasePriceIsFinal()

    /**
     * Scenarios: Service linked to a resource type; Service with no resource requirement.
     *
     * @return void
     */
    public function testTheResourceTypeReferenceIsOptionalAndNullable(): void
    {
        $schema = $this->schema();

        $this->assertNotContains('resourceTypeRef', $schema['required']);
        $this->assertSame('string', $schema['properties']['resourceTypeRef']['type']);
        $this->assertTrue($schema['properties']['resourceTypeRef']['nullable']);
    }//end testTheResourceTypeReferenceIsOptionalAndNullable()

    /**
     * Scenario: Services grouped by category.
     *
     * @return void
     */
    public function testTheCategoryIsAFlatTextField(): void
    {
        $category = $this->schema()['properties']['serviceCategory'];

        $this->assertSame('string', $category['type']);
        $this->assertArrayNotHasKey('items', $category, 'no hierarchy in this tier');
        $this->assertArrayHasKey('maxLength', $category);
    }//end testTheCategoryIsAFlatTextField()
}//end class
