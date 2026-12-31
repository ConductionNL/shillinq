<?php

/**
 * Scenario tests for the Vpb overlay scenarios of the Vpb corporate tax spec.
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
 * @spec openspec/specs/bookkeeping-vpb-corporate-tax/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Scenario;

use OCA\Shillinq\Tests\Unit\Service\Support\RegisterSchema;
use PHPUnit\Framework\TestCase;

/**
 * Proves what the Account flag and the VpbBalansLink schema accept, and what the Vpb-balans aggregation reads.
 */
final class BookkeepingVpbCorporateTaxScenariosTest extends TestCase {

	/**
	 * A link of one ondernemingsactiviteit to five Vpb-pligtige accounts.
	 *
	 * @return array<string,mixed>
	 */
	private function link(): array {
		return [
			'administrationId' => '11111111-1111-4111-8111-111111111111',
			'costCenterId'     => 'cc-acme-bv-marketactivity',
			'accountNumbers'   => ['8001', '8002', '8003', '8004', '8005'],
			'vpbLiableFrom'    => '2026-01-01',
		];
	}//end link()

	/**
	 * Scenario: An ondernemingsactiviteit is linked to Vpb-pligtige accounts.
	 *
	 * @spec openspec/specs/bookkeeping-vpb-corporate-tax/spec.md#scenario-an-ondernemingsactiviteit-is-linked-to-vpb-pligtige-accounts
	 *
	 * @return void
	 */
	public function testALinkOfACostCenterToFiveAccountsIsAccepted(): void {
		$this->assertSame(expected: [], actual: RegisterSchema::errors(slug: 'VpbBalansLink', object: $this->link()));

		$withoutAccounts = ['accountNumbers' => []] + $this->link();
		$this->assertNotSame(expected: [], actual: RegisterSchema::errors(slug: 'VpbBalansLink', object: $withoutAccounts));

		$withoutCostCenter = $this->link();
		unset($withoutCostCenter['costCenterId']);
		$this->assertNotSame(expected: [], actual: RegisterSchema::errors(slug: 'VpbBalansLink', object: $withoutCostCenter));
	}//end testALinkOfACostCenterToFiveAccountsIsAccepted()

	/**
	 * Scenario: A Vpb-pligtig account contributes to the Vpb-balans.
	 *
	 * @spec openspec/specs/bookkeeping-vpb-corporate-tax/spec.md#scenario-a-vpb-pligtig-account-contributes-to-the-vpb-balans
	 *
	 * @return void
	 */
	public function testTheFlagIsAccountMetadataAndTheAggregationReadsTheLinkedAccounts(): void {
		$flag = RegisterSchema::schema(slug: 'Account')['properties']['vpbPligtig'];
		$this->assertSame(expected: 'boolean', actual: $flag['type']);
		$this->assertFalse(condition: $flag['default']);

		$aggregation = RegisterSchema::schema(slug: 'VpbBalansLink')['x-openregister-aggregations']['vpbBalansFiltered'];
		$this->assertSame(expected: 'GLLine', actual: $aggregation['source']);
		$this->assertSame(expected: ['in' => 'VpbBalansLink.accountNumbers'], actual: $aggregation['filter']['accountNumber']);
		$this->assertSame(expected: ['VpbBalansLink.costCenterId'], actual: $aggregation['groupBy']);
	}//end testTheFlagIsAccountMetadataAndTheAggregationReadsTheLinkedAccounts()
}//end class
