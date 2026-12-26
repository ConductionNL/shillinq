<?php

/**
 * Unit tests for the retainer true-up and pool lifecycles in the register fragment.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Settings
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/retainer-billing-management/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Settings;

use PHPUnit\Framework\TestCase;

/**
 * A true-up is approved by a permitted approver before it is invoiced, and a pool only moves forward.
 */
final class RetainerTrueUpLifecycleFragmentTest extends TestCase
{
    /**
     * The schemas of the retainer billing engine fragment.
     *
     * @return array<string,array<string,mixed>> Schemas by name.
     */
    private function schemas(): array
    {
        $path = dirname(path: __DIR__, levels: 3).'/lib/Settings/register.d/retainer-billing-engine.json';
        $json = json_decode(json: (string) file_get_contents(filename: $path), associative: true, flags: JSON_THROW_ON_ERROR);

        return $json['components']['schemas'];
    }

    /**
     * The transitions of one schema's lifecycle, as from, to and permission by transition name.
     *
     * @param string $schema The schema name.
     *
     * @return array<string,array{0:string,1:string,2:?string}> Transitions.
     */
    private function transitions(string $schema): array
    {
        $out = [];
        foreach ($this->schemas()[$schema]['x-openregister-lifecycle']['transitions'] as $name => $transition) {
            $out[$name] = [$transition['from'], $transition['to'], ($transition['permission'] ?? null)];
        }

        return $out;
    }

    /**
     * Approval moves a pending true-up to approved and needs the approver permission.
     *
     * @return void
     */
    public function testApprovingATrueUpNeedsTheApproverPermission(): void
    {
        $transitions = $this->transitions(schema: 'RetainerTrueUp');

        self::assertSame(expected: ['pending-approval', 'approved', 'retainer:approve-true-up'], actual: $transitions['approve']);
        self::assertSame(expected: ['generated', 'pending-approval', null], actual: $transitions['submit']);
        self::assertSame(expected: 'generated', actual: $this->schemas()['RetainerTrueUp']['x-openregister-lifecycle']['initialState']);
    }

    /**
     * An adjustment invoice can only be made from an approved true-up, and settling needs an invoice.
     *
     * @return void
     */
    public function testInvoicingFollowsApprovalAndSettlingFollowsInvoicing(): void
    {
        $transitions = $this->transitions(schema: 'RetainerTrueUp');

        self::assertSame(expected: ['approved', 'invoiced', null], actual: $transitions['invoice']);
        self::assertSame(expected: ['invoiced', 'settled', null], actual: $transitions['settle']);
        self::assertSame(expected: ['approved', 'reversed', 'retainer:approve-true-up'], actual: $transitions['reverse']);
        foreach ($transitions as $name => [$from, $to]) {
            self::assertNotSame(expected: $from, actual: $to, message: $name.' changes state');
        }
    }

    /**
     * The true-up records who approved it, what was drawn and the overage it bills.
     *
     * @return void
     */
    public function testTrueUpCarriesTheApprovalAndOverageFields(): void
    {
        $schema = $this->schemas()['RetainerTrueUp'];

        $fields = ['approvedBy', 'approvalDate', 'invoiceId', 'overageAmount', 'overageRate', 'overageInvoiceAmount', 'manualTriggerReason'];
        foreach ($fields as $field) {
            self::assertArrayHasKey(key: $field, array: $schema['properties'], message: $field);
        }

        foreach (['overageAmount', 'actualDrawdown', 'poolAmount'] as $field) {
            self::assertContains(needle: $field, haystack: $schema['required'], message: $field.' is required');
        }

        self::assertNotContains(needle: 'approvedBy', haystack: $schema['required']);
    }

    /**
     * A pool moves forward only: draft, active, closed, archived.
     *
     * @return void
     */
    public function testPoolLifecycleOnlyMovesForward(): void
    {
        self::assertSame(
            expected: [
                'activate' => ['draft', 'active', null],
                'close'    => ['active', 'closed', null],
                'archive'  => ['closed', 'archived', null],
            ],
            actual: $this->transitions(schema: 'RetainerPool')
        );
    }

    /**
     * A rollover records whether the carryover cap applied and which cap value it applied.
     *
     * @return void
     */
    public function testRolloverRecordsTheCapItApplied(): void
    {
        $properties = $this->schemas()['RetainerRollover']['properties'];

        foreach (['carryoverHours', 'carryoverAmount', 'carryoverCapApplied', 'capValueApplied', 'resetBalance'] as $field) {
            self::assertArrayHasKey(key: $field, array: $properties, message: $field);
        }

        self::assertSame(expected: 'boolean', actual: $properties['carryoverCapApplied']['type']);
    }
}
