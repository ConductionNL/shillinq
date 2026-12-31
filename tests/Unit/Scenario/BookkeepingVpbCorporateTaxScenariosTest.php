<?php

/**
 * Scenarios of bookkeeping-vpb-corporate-tax that the register declares.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Scenario
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version GIT: <git-id>
 * @link https://conduction.nl
 * @spec openspec/specs/bookkeeping-vpb-corporate-tax/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Scenario;

use OCA\Shillinq\Tests\Unit\Service\Support\RegisterSchema;
use PHPUnit\Framework\TestCase;

/**
 * The Vpb flag, the link overlay and the balans aggregation as the register declares them.
 */
final class BookkeepingVpbCorporateTaxScenariosTest extends TestCase {

	/**
	 * Scenario: A Vpb-pligtig account contributes to the Vpb-balans (the flag it is read from).
	 *
	 * @return void
	 */
	public function testTheAccountFlagIsABooleanThatDefaultsToNotLiable(): void {
		$flag = RegisterSchema::schema(slug: 'Account')['properties']['vpbPligtig'];

		$this->assertSame(expected: 'boolean', actual: $flag['type']);
		$this->assertFalse(condition: $flag['default']);
	}//end testTheAccountFlagIsABooleanThatDefaultsToNotLiable()

	/**
	 * Scenario: An ondernemingsactiviteit is linked to Vpb-pligtige accounts.
	 *
	 * @return void
	 */
	public function testALinkWithACostCenterAndFiveAccountNumbersIsAccepted(): void {
		$link = [
			'costCenterId' => 'cc-marketactivity',
			'accountNumbers' => ['8001', '8002', '8003', '8004', '8005'],
			'vpbLiableFrom' => '2026-01-01',
			'administrationId' => 'adm-1',
		];

		$this->assertSame(expected: [], actual: RegisterSchema::errors(slug: 'VpbBalansLink', object: $link));

		$noAccounts = RegisterSchema::errors(slug: 'VpbBalansLink', object: array_merge($link, ['accountNumbers' => []]));
		$this->assertArrayHasKey(key: '/accountNumbers', array: $noAccounts);

		$noCostCenter = $link;
		unset($noCostCenter['costCenterId']);
		$this->assertNotSame(expected: [], actual: RegisterSchema::errors(slug: 'VpbBalansLink', object: $noCostCenter));
	}//end testALinkWithACostCenterAndFiveAccountNumbersIsAccepted()

	/**
	 * Scenario: Vpb-balans matches the Vpb-pligtige postings (the aggregation it is computed by).
	 *
	 * @return void
	 */
	public function testTheBalansIsAGlLineAggregationGroupedPerCostCenterThatChecksItsBalance(): void {
		$aggregation = RegisterSchema::schema(slug: 'VpbBalansLink')['x-openregister-aggregations']['vpbBalansFiltered'];

		$this->assertSame(expected: 'GLLine', actual: $aggregation['source']);
		$this->assertSame(expected: ['VpbBalansLink.costCenterId'], actual: $aggregation['groupBy']);
		$this->assertSame(expected: ['in' => 'VpbBalansLink.accountNumbers'], actual: $aggregation['filter']['accountNumber']);
		$this->assertSame(expected: 'activaTotal - passivaTotal - resultaatTotal == 0', actual: $aggregation['operations']['balansSluit']['expression']);
		$this->assertSame(expected: 'balansSluit == false', actual: $aggregation['warnings']['unbalancedOndernemingsactiviteit']['condition']);
	}//end testTheBalansIsAGlLineAggregationGroupedPerCostCenterThatChecksItsBalance()
}//end class
