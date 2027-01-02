<?php

/**
 * Scenario of bookkeeping-accounts-payable-core: the received-invoice schema
 * accepts a one-line invoice and refuses one without lines.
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
 * @spec openspec/specs/bookkeeping-accounts-payable-core/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Scenario;

use OCA\Shillinq\Tests\Unit\Service\Support\RegisterSchema;
use PHPUnit\Framework\TestCase;

/**
 * One test per scenario, over the real merged register.
 */
final class AccountsPayableInvoiceSchemaScenariosTest extends TestCase
{
    /**
     * A received invoice with one line against an expense account.
     *
     * @return array<string,mixed>
     */
    private function oneLineInvoice(): array
    {
        return [
            'invoiceNumber'    => 'ENECO-2026-04-0001',
            'vendorId'         => 'payee-eneco',
            'invoiceDate'      => '2026-04-15',
            'dueDate'          => '2026-05-15',
            'currency'         => 'EUR',
            'totalAmount'      => 1250.0,
            'lines'            => [
                ['description' => 'Electricity April', 'accountNumber' => '4210', 'amount' => 1033.06],
            ],
            'state'            => 'received',
            'administrationId' => 'adm-1',
        ];
    }

    /**
     * Scenario: Schema validator accepts a 1-line invoice (validation half; the due date is a given of the schema, see the spec note).
     *
     * @return void
     */
    public function testAOneLineReceivedInvoiceValidatesAndOneWithoutLinesDoesNot(): void
    {
        $this->assertSame(expected: [], actual: RegisterSchema::errors(slug: 'APTransaction', object: $this->oneLineInvoice()));

        $errors = RegisterSchema::errors(slug: 'APTransaction', object: ['lines' => []] + $this->oneLineInvoice());
        $this->assertStringContainsString(needle: 'lines', haystack: (string) json_encode($errors));

        $noAccount = $this->oneLineInvoice();
        unset($noAccount['lines'][0]['accountNumber']);
        $this->assertStringContainsString(needle: 'accountNumber', haystack: (string) json_encode(RegisterSchema::errors(slug: 'APTransaction', object: $noAccount)));
    }
}
