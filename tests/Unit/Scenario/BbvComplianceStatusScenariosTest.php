<?php

/**
 * Scenario tests for the BBV compliance status of bookkeeping-waterschappen-bbv-variant.
 *
 * The tests read the aggregation expressions the register ships on the programme schema
 * and apply their thresholds to a programme's budget and spend.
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
 * @spec openspec/specs/bookkeeping-waterschappen-bbv-variant/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Scenario;

use PHPUnit\Framework\TestCase;

/**
 * A programme at exactly 90% of its budget is at risk, and each threshold sits where the spec puts it.
 */
final class BbvComplianceStatusScenariosTest extends TestCase {

	/**
	 * The status expression, as the thresholds it holds.
	 */
	private const STATUS = "/^hasMappings == false \? 'unconfigured' : \(utilization <= (\d\.\d+) \? 'on-track' : \(utilization <= (\d\.\d+) \? 'at-risk' : 'non-compliant'\)\)$/";

	/**
	 * Read the programme's shipped expressions.
	 *
	 * @return array{utilization: string, status: string} The expressions.
	 */
	private function expressions(): array {
		$path        = dirname(__DIR__, 3).'/lib/Settings/register.d/bookkeeping-waterschappen-bbv-variant-02-aggregation-compliance.json';
		$fragment    = json_decode((string) file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);
		$aggregation = $fragment['components']['schemas']['BBVProgramme']['x-openregister-aggregations'];

		return [
			'utilization' => $aggregation['utilization']['computedFields']['utilization']['expression'],
			'status'      => $aggregation['complianceStatus']['computedFields']['complianceStatus']['expression'],
		];
	}//end expressions()

	/**
	 * The status of a programme, by the thresholds in the shipped expression.
	 *
	 * @param int $budget The total budget.
	 * @param int $spend  The year to date spend.
	 *
	 * @return string The status.
	 */
	private function statusOf(int $budget, int $spend): string {
		$expressions = $this->expressions();
		$this->assertSame('totalBudget > 0 ? (ytdSpend / totalBudget) : 0', $expressions['utilization']);
		$this->assertMatchesRegularExpression(self::STATUS, $expressions['status']);
		preg_match(self::STATUS, $expressions['status'], $limits);

		if ($budget <= 0) {
			return 'unconfigured';
		}

		$utilization = ($spend / $budget);
		if ($utilization <= (float) $limits[1]) {
			return 'on-track';
		}

		return ($utilization <= (float) $limits[2]) ? 'at-risk' : 'non-compliant';
	}//end statusOf()

	/**
	 * Scenario: Exactly 90% is at risk.
	 *
	 * @return void
	 */
	public function testExactlyNinetyPercentIsAtRisk(): void {
		$this->assertSame(expected: 0.9, actual: (90000 / 100000));
		$this->assertSame(expected: 'at-risk', actual: $this->statusOf(budget: 100000, spend: 90000));
	}//end testExactlyNinetyPercentIsAtRisk()

	/**
	 * Scenario: The 90% boundary is pinned (the same boundaries, read from the register).
	 *
	 * @return void
	 */
	public function testTheBoundariesAreOnTrackAtSeventyFiveAtRiskAtNinetyAndNonCompliantAbove(): void {
		$this->assertSame(expected: 'on-track', actual: $this->statusOf(budget: 100000, spend: 75000));
		$this->assertSame(expected: 'at-risk', actual: $this->statusOf(budget: 100000, spend: 75001));
		$this->assertSame(expected: 'at-risk', actual: $this->statusOf(budget: 100000, spend: 90000));
		$this->assertSame(expected: 'non-compliant', actual: $this->statusOf(budget: 100000, spend: 90001));
		$this->assertSame(expected: 'unconfigured', actual: $this->statusOf(budget: 0, spend: 5000));
	}//end testTheBoundariesAreOnTrackAtSeventyFiveAtRiskAtNinetyAndNonCompliantAbove()
}//end class
