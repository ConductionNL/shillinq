<?php

/**
 * Scenario test for the ENSIA audit trail of the TenderNed integration spec.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Scenario
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/bookkeeping-tenderned-integratie/spec.md
 *
 * SPDX-FileCopyrightText: 2027 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Scenario;

use OCA\Shillinq\Tests\Unit\Service\Support\RegisterSchema;
use PHPUnit\Framework\TestCase;

/**
 * Proves that every record of the award-to-payment chain is written to OpenRegister's audit trail
 * and carries the keys an auditor follows from the tender to the obligation and its deliveries.
 */
final class TenderNedAuditTrailScenariosTest extends TestCase {

	/**
	 * Scenario: Record an immutable audit entry on state transition.
	 *
	 * @spec openspec/specs/bookkeeping-tenderned-integratie/spec.md#scenario-record-an-immutable-audit-entry-on-state-transition
	 *
	 * @return void
	 */
	public function testTheChainFromTenderToDeliveryIsAuditedAndLinked(): void {
		foreach (['TenderNedProcurement', 'Commitment', 'OrderFulfilment'] as $slug) {
			$schema = RegisterSchema::schema(slug: $slug);
			$this->assertTrue(condition: $schema['x-openregister-audit-trail']['enabled'], message: $slug.' is written to the audit trail');
			$this->assertSame(expected: 'status', actual: $schema['x-openregister-lifecycle']['field'], message: $slug.' moves through a status lifecycle');
		}

		$procurement = RegisterSchema::schema(slug: 'TenderNedProcurement')['properties'];
		$this->assertArrayHasKey(key: 'tenderId', array: $procurement);
		$this->assertArrayHasKey(key: 'commitmentId', array: $procurement);

		$commitment = RegisterSchema::schema(slug: 'Commitment')['properties'];
		$this->assertArrayHasKey(key: 'sourceReference', array: $commitment);
		$this->assertArrayHasKey(key: 'costCentre', array: $commitment);

		$this->assertArrayHasKey(key: 'commitmentId', array: RegisterSchema::schema(slug: 'OrderFulfilment')['properties']);
	}//end testTheChainFromTenderToDeliveryIsAuditedAndLinked()
}//end class
