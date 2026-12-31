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
 * Proves what the Account flag declares and what the Vpb-balans aggregation reads.
 */
final class BookkeepingVpbCorporateTaxScenariosTest extends TestCase {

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
