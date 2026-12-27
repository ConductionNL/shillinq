<?php

/**
 * Seeded reference clusters of the declarative object references pilot.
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
 * @spec openspec/specs/declarative-object-references/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Scenario;

use PHPUnit\Framework\TestCase;

/**
 * The /used and /uses endpoints of OpenRegister resolve a reference by comparing
 * the referencing value with the id of another object. These tests prove the
 * seed data holds those edges, so both directions resolve on a fresh import.
 */
class ReferenceSeedClusterScenariosTest extends TestCase
{
    private const NIL_UUID = '00000000-0000-0000-0000-000000000000';

    /**
     * The seed objects of one schema.
     *
     * @param string $schema The schema slug.
     *
     * @return array<int,array<string,mixed>>
     */
    private function seeds(string $schema): array
    {
        $register = json_decode(
            (string) file_get_contents(dirname(__DIR__, 3) . '/lib/Settings/shillinq_register.json'),
            true,
            512,
            JSON_THROW_ON_ERROR
        );

        return array_values(array_filter(
            $register['objects'],
            static fn (array $object): bool => ($object['@self']['schema'] ?? null) === $schema
        ));
    }

    /**
     * The ids of the seed objects of one schema.
     *
     * @param string $schema The schema slug.
     *
     * @return array<int,string>
     */
    private function seedIds(string $schema): array
    {
        return array_map(static fn (array $object): string => $object['@self']['id'], $this->seeds(schema: $schema));
    }

    /**
     * Scenario: /used on a seeded GLTransaction resolves its GLLines.
     *
     * @return void
     */
    public function testEverySeededTransactionIsReferencedByGlLines(): void
    {
        $referenced = array_column($this->seeds(schema: 'GLLine'), 'transactionId');

        $this->assertNotEmpty($this->seedIds(schema: 'GLTransaction'));
        foreach ($this->seedIds(schema: 'GLTransaction') as $id) {
            $this->assertContains(needle: $id, haystack: $referenced, message: 'No seeded GLLine points at transaction ' . $id);
        }
    }

    /**
     * Scenario: /uses on a seeded GLLine resolves its Account.
     *
     * @return void
     */
    public function testSeededGlLineAccountReferencesResolveToSeededAccounts(): void
    {
        $accountIds = $this->seedIds(schema: 'Account');
        $withRef    = array_filter($this->seeds(schema: 'GLLine'), static fn (array $line): bool => isset($line['accountRef']));

        $this->assertNotEmpty($withRef);
        foreach ($withRef as $line) {
            $this->assertContains(needle: $line['accountRef'], haystack: $accountIds, message: 'Dangling accountRef on ' . $line['@self']['slug']);
            $this->assertNotEmpty($line['accountNumber']);
        }
    }

    /**
     * Scenario: /used on a seeded CustomerMaster resolves its ARInvoices.
     *
     * @return void
     */
    public function testEverySeededCustomerIsReferencedByAnInvoice(): void
    {
        $referenced = array_column($this->seeds(schema: 'ARInvoice'), 'customerId');

        foreach ($this->seedIds(schema: 'CustomerMaster') as $id) {
            $this->assertContains(needle: $id, haystack: $referenced);
        }
    }

    /**
     * Scenario: /uses on a seeded ARInvoice resolves both its CustomerMaster and GLTransaction.
     *
     * @return void
     */
    public function testSeededInvoiceReferencesItsCustomerAndTransaction(): void
    {
        $invoices = $this->seeds(schema: 'ARInvoice');

        $this->assertNotEmpty($invoices);
        foreach ($invoices as $invoice) {
            $this->assertContains(needle: $invoice['customerId'], haystack: $this->seedIds(schema: 'CustomerMaster'));
            $this->assertContains(needle: $invoice['glTransactionId'], haystack: $this->seedIds(schema: 'GLTransaction'));
        }
    }

    /**
     * Scenario: Seed data uses the nil UUID for placeholders, never realistic UUIDs.
     *
     * @return void
     */
    public function testPlaceholderUuidsInTheSeedsAreTheNilUuid(): void
    {
        $checked = 0;
        foreach ($this->seeds(schema: 'SalesOrder') as $order) {
            foreach (['enterpriseId', 'administrationId'] as $key) {
                $this->assertSame(expected: self::NIL_UUID, actual: $order[$key], message: $key . ' of ' . $order['@self']['slug']);
                $checked++;
            }
        }

        $this->assertGreaterThan(expected: 0, actual: $checked);
    }
}
