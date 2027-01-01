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

	/**
	 * Scenario: Vpb-balans matches the Vpb-pligtige postings.
	 *
	 * The net result is the revenue less the expenses of the linked accounts, in cents, and the
	 * aggregation declares the balance invariant Activa - Passiva - Resultaat = 0 per cost center,
	 * with a warning when it does not hold.
	 *
	 * @spec openspec/specs/bookkeeping-vpb-corporate-tax/spec.md#scenario-vpb-balans-matches-the-vpb-pligtige-postings
	 *
	 * @return void
	 */
	public function testTheNetResultIsRevenueLessExpensesAndTheBalanceMustClose(): void {
		$aggregation = RegisterSchema::schema(slug: 'VpbBalansLink')['x-openregister-aggregations']['vpbBalansFiltered'];
		$operations  = $aggregation['operations'];

		$result = $operations['resultaatTotal'];
		$this->assertSame(expected: ['sum', 'resultaatTotal', 'cents'], actual: [$result['operation'], $result['target'], $result['unit']]);
		$this->assertStringContainsString(needle: "accountType = 'revenue' then GLLine.credit - GLLine.debit", haystack: $result['expression']);
		$this->assertStringContainsString(needle: "accountType = 'expense' then -(GLLine.debit - GLLine.credit)", haystack: $result['expression']);

		$assets      = "accountType = 'asset' then GLLine.debit - GLLine.credit";
		$liabilities = "accountType = 'liability' or Account.accountType = 'equity' then GLLine.credit - GLLine.debit";
		$this->assertStringContainsString(needle: $assets, haystack: $operations['activaTotal']['expression']);
		$this->assertStringContainsString(needle: $liabilities, haystack: $operations['passivaTotal']['expression']);

		$this->assertSame(expected: 'activaTotal - passivaTotal - resultaatTotal == 0', actual: $operations['balansSluit']['expression']);
		$this->assertSame(expected: 'balansSluit == false', actual: $aggregation['warnings']['unbalancedOndernemingsactiviteit']['condition']);
		$this->assertSame(expected: ['in' => 'FiscalPeriod.fiscalYearPeriods'], actual: $aggregation['filter']['periodId']);
	}//end testTheNetResultIsRevenueLessExpensesAndTheBalanceMustClose()
}//end class
