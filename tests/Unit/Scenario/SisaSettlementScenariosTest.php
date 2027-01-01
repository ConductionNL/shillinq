<?php

/**
 * Scenario test for the on-time settlement aggregation of the SiSa reporting spec.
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
 * @spec openspec/specs/bookkeeping-sisa-reporting/spec.md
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
 * Proves what the SisaReport on-time settlement aggregation counts and how it turns the counts into a percentage.
 */
final class SisaSettlementScenariosTest extends TestCase {

	/**
	 * Scenario: Settlement percentage is calculated from obligations.
	 *
	 * @spec openspec/specs/bookkeeping-sisa-reporting/spec.md#scenario-settlement-percentage-is-calculated-from-obligations
	 *
	 * @return void
	 */
	public function testTheOnTimeShareOfTheYearsObligationsIsThePercentage(): void {
		$aggregation = RegisterSchema::schema(slug: 'SisaReport')['x-openregister-aggregations']['onTimeSettlement'];

		$this->assertSame(expected: 'Obligation', actual: $aggregation['sourceSchema']);
		$this->assertSame(expected: '@self.fiscalYear', actual: $aggregation['filter']['fiscalYear']);
		$this->assertSame(expected: ['field' => 'id', 'operation' => 'count'], actual: $aggregation['operations']['totalObligations']);
		$this->assertSame(
			expected: ['field' => 'id', 'operation' => 'count', 'condition' => 'settledDate <= dueDate'],
			actual: $aggregation['operations']['onTimeObligations']
		);
		$this->assertSame(expected: 'onTimeSettlementPercent', actual: $aggregation['output']);
		$this->assertSame(expected: 'onTimeObligations / totalObligations * 100', actual: $aggregation['outputFormula']);

		// The scenario's year: 95 of 100 on time reads as 95 / 100 * 100, which is 95.
		$counts  = ['onTimeObligations' => 95, 'totalObligations' => 100];
		$formula = strtr($aggregation['outputFormula'], $counts);
		$this->assertSame(expected: '95 / 100 * 100', actual: $formula);
	}//end testTheOnTimeShareOfTheYearsObligationsIsThePercentage()
}//end class
