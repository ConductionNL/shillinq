<?php

/**
 * Scenario of bookkeeping-bado-controleprotocol that states what adopting a Controleprotocol announces: the event,
 * what triggers it and what it carries for the subscribers.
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
 * @spec openspec/specs/bookkeeping-bado-controleprotocol/spec.md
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
final class BadoProtocolAdoptionEventScenarioTest extends TestCase
{
    /**
     * Scenario: Protocol adoption triggers downstream locking. The adopt transition announces `audit.protocol.adopted`
     * with the organisation, the audit year and the effective dates the subscribers need.
     *
     * @spec openspec/specs/bookkeeping-bado-controleprotocol/spec.md#scenario-protocol-adoption-triggers-downstream-locking
     *
     * @return void
     */
    public function testAdoptingAProtocolAnnouncesItWithTheAuditYear(): void
    {
        RegisterSchema::schema(slug: 'Controleprotocol');
        $schema = (new ReflectionProperty(RegisterSchema::class, 'register'))->getValue()['components']['schemas']['Controleprotocol'];

        $adopt = $schema['x-openregister-lifecycle']['transitions']['adopt'];
        $this->assertSame('in-review', $adopt['from']);
        $this->assertSame('adopted', $adopt['to']);

        $event = $schema['x-openregister-events']['audit.protocol.adopted'];
        $this->assertSame('lifecycle.adopt', $event['trigger']);
        $this->assertSame(
            [
                'organisation_id' => '@self.organisationId',
                'audit_year' => '@self.auditYear',
                'effective_from' => '@self.effectiveFrom',
                'effective_to' => '@self.effectiveTo',
            ],
            $event['payload']
        );
    }//end testAdoptingAProtocolAnnouncesItWithTheAuditYear()
}//end class
