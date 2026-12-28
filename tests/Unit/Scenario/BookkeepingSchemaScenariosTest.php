<?php

/**
 * Scenario tests for the bookkeeping schema validation scenarios.
 *
 * Each test validates the payload a scenario names against the real merged
 * register schema, so a schema change that breaks the scenario fails here.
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
 * @spec openspec/specs/bookkeeping-journal-entries/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Scenario;

use OCA\Shillinq\Tests\Unit\Service\Support\RegisterSchema;
use PHPUnit\Framework\TestCase;

/**
 * Proves the journal, vendor and treasury account schemas accept and refuse what their specs name.
 */
class BookkeepingSchemaScenariosTest extends TestCase
{
    /**
     * The minimal manual journal of the spec.
     *
     * @return array<string,mixed>
     */
    private function journal(): array
    {
        return [
            'journalNumber'    => 'M-2026-0001',
            'entryDate'        => '2026-03-01',
            'description'      => 'Bankkosten',
            'lines'            => [
                ['accountNumber' => '4500', 'side' => 'debit', 'amount' => 25],
                ['accountNumber' => '1000', 'side' => 'credit', 'amount' => 25],
            ],
            'journalType'      => 'manual',
            'approvalState'    => 'not-required',
            'administrationId' => 'adm-1',
            'state'            => 'draft',
        ];
    }

    /**
     * The minimal treasury account of the spec.
     *
     * @return array<string,mixed>
     */
    private function treasuryAccount(): array
    {
        return [
            'accountNumber'            => 'TR-NL-001',
            'iban'                     => 'NL91ABNA0417164300',
            'accountName'              => 'Schatkistrekening 2026',
            'complianceClassification' => 'master-list',
            'masterListStatus'         => 'active',
            'administrationId'         => 'adm-1',
            'lifecycleState'           => 'draft',
        ];
    }

    /**
     * Whether the errors name the given field.
     *
     * @param array<string,mixed> $errors The formatted validation errors
     * @param string              $field  The field name
     *
     * @return bool
     */
    private function names(array $errors, string $field): bool
    {
        return str_contains(haystack: (string) json_encode($errors), needle: $field);
    }

    /**
     * Scenario: schema validator accepts a minimal manual journal.
     *
     * @return void
     */
    public function testMinimalManualJournalIsAccepted(): void
    {
        $this->assertSame(expected: [], actual: RegisterSchema::errors(slug: 'JournalEntry', object: $this->journal()));
    }

    /**
     * Scenario: unknown journalType is rejected.
     *
     * @return void
     */
    public function testUnknownJournalTypeIsRefused(): void
    {
        $errors = RegisterSchema::errors(slug: 'JournalEntry', object: ['journalType' => 'closing'] + $this->journal());

        $this->assertNotSame(expected: [], actual: $errors);
        $this->assertTrue(condition: $this->names(errors: $errors, field: 'journalType'));
    }

    /**
     * Scenario: a recurring journal without a cadence is refused (REQ-JE-005).
     *
     * @return void
     */
    public function testRecurringJournalWithoutCadenceIsRefused(): void
    {
        $recurring = ['journalType' => 'recurring'] + $this->journal();
        $errors    = RegisterSchema::errors(slug: 'JournalEntry', object: $recurring);

        $this->assertNotSame(expected: [], actual: $errors);
        $this->assertTrue(condition: $this->names(errors: $errors, field: 'cadence'));
        $this->assertTrue(condition: $this->names(errors: $errors, field: 'required'));

        $withNull = ['cadence' => null] + $recurring;
        $this->assertNotSame(expected: [], actual: RegisterSchema::errors(slug: 'JournalEntry', object: $withNull));
    }

    /**
     * Scenario: a cadence on a journal that is not recurring is refused.
     *
     * @return void
     */
    public function testCadenceOnANonRecurringJournalIsRefused(): void
    {
        $cadence = ['interval' => 'monthly', 'anchor' => '2026-01-01', 'endsOn' => null, 'count' => null];

        foreach (['manual', 'reversing'] as $type) {
            $journal = ['journalType' => $type, 'cadence' => $cadence] + $this->journal();
            $errors  = RegisterSchema::errors(slug: 'JournalEntry', object: $journal);

            $this->assertNotSame(expected: [], actual: $errors, message: $type . ' with a cadence is refused');
            $this->assertTrue(condition: $this->names(errors: $errors, field: 'cadence'));
        }
    }

    /**
     * Scenario: a recurring journal with a cadence is accepted, with a null end date and count.
     *
     * @return void
     */
    public function testRecurringJournalWithACadenceIsAccepted(): void
    {
        $open = ['interval' => 'monthly', 'anchor' => '2026-01-01', 'endsOn' => null, 'count' => null];
        $this->assertSame(
            expected: [],
            actual: RegisterSchema::errors(slug: 'JournalEntry', object: ['journalType' => 'recurring', 'cadence' => $open] + $this->journal())
        );

        $bounded = ['interval' => 'weekly', 'anchor' => '2026-01-01', 'endsOn' => '2026-12-31', 'count' => 10];
        $this->assertSame(
            expected: [],
            actual: RegisterSchema::errors(slug: 'JournalEntry', object: ['journalType' => 'recurring', 'cadence' => $bounded] + $this->journal())
        );

        $noCount = ['count' => 0] + $bounded;
        $this->assertNotSame(
            expected: [],
            actual: RegisterSchema::errors(slug: 'JournalEntry', object: ['journalType' => 'recurring', 'cadence' => $noCount] + $this->journal())
        );
    }

    /**
     * Scenario: schema validator accepts a minimal vendor.
     *
     * @return void
     */
    public function testMinimalVendorIsAccepted(): void
    {
        $vendor = [
            'vendorNumber'    => 'V-001',
            'name'            => 'Leverancier BV',
            'paymentTermDays' => 30,
            'administrationId' => 'adm-1',
            'lifecycleState'  => 'active',
        ];

        $this->assertSame(expected: [], actual: RegisterSchema::errors(slug: 'Payee', object: $vendor));
    }

    /**
     * Scenario: schema validator accepts a minimal treasury account.
     *
     * @return void
     */
    public function testMinimalTreasuryAccountIsAccepted(): void
    {
        $this->assertSame(expected: [], actual: RegisterSchema::errors(slug: 'TreasuryAccount', object: $this->treasuryAccount()));
    }

    /**
     * Scenario: schema rejects an invalid IBAN.
     *
     * @return void
     */
    public function testIncompleteIbanIsRefused(): void
    {
        $errors = RegisterSchema::errors(slug: 'TreasuryAccount', object: ['iban' => 'NL91ABNA04171643'] + $this->treasuryAccount());

        $this->assertNotSame(expected: [], actual: $errors);
        $this->assertTrue(condition: $this->names(errors: $errors, field: 'iban'));
    }
}
