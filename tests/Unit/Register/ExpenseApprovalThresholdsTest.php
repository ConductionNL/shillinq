<?php

/**
 * Unit tests for the approval bands declared on the ExpenseClaimEntry schema.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Register
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/expense-capture-core/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Register;

use OCA\Shillinq\Tests\Unit\Service\Support\RegisterSchema;
use PHPUnit\Framework\TestCase;

/**
 * The bands are read from the merged register and applied to a claim total the
 * way a threshold list reads: the first band whose condition holds routes the
 * claim. A condition is one or two comparisons of `totalAmount` joined by AND.
 *
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 */
final class ExpenseApprovalThresholdsTest extends TestCase {

	/**
	 * The declared bands of ExpenseClaimEntry.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function bands(): array {
		$schema = RegisterSchema::schema(slug: 'ExpenseClaimEntry');

		return $schema['x-openregister-approval']['thresholds'];
	}//end bands()

	/**
	 * Whether a condition such as `totalAmount > 500 AND totalAmount <= 5000` holds for a total.
	 *
	 * @param string $condition The declared condition.
	 * @param float  $total     The claim total.
	 *
	 * @return bool
	 */
	private function holds(string $condition, float $total): bool {
		foreach (explode(' AND ', $condition) as $comparison) {
			$matched = preg_match('/^totalAmount (<=|>=|<|>) (\d+(?:\.\d+)?)$/', trim($comparison), $parts);
			$this->assertSame(1, $matched, 'Unreadable condition: ' . $comparison);

			$limit  = (float) $parts[2];
			$result = match ($parts[1]) {
				'<='    => $total <= $limit,
				'>='    => $total >= $limit,
				'<'     => $total < $limit,
				default => $total > $limit,
			};
			if ($result === false) {
				return false;
			}
		}

		return true;
	}//end holds()

	/**
	 * The band that routes a claim of this total.
	 *
	 * @param float $total The claim total.
	 *
	 * @return array<string, mixed>
	 */
	private function routeOf(float $total): array {
		$matching = array_values(array_filter(
			$this->bands(),
			fn (array $band): bool => $this->holds(condition: $band['condition'], total: $total)
		));

		$this->assertCount(1, $matching, 'Exactly one band must route a total of ' . $total);

		return $matching[0];
	}//end routeOf()

	/**
	 * Scenario: Below-threshold claim auto-approves.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/expense-capture-core/spec.md#scenario-below-threshold-claim-auto-approves
	 */
	public function testAClaimOfThreeHundredFiftyEuroAutoApproves(): void {
		$band = $this->routeOf(total: 350.0);

		$this->assertSame('auto-approve', $band['action']);
		$this->assertStringContainsString('approvalState: not-required', $band['description']);
		$this->assertArrayNotHasKey('role', $band);
	}//end testAClaimOfThreeHundredFiftyEuroAutoApproves()

	/**
	 * The edge of the auto-approve band: 500 still auto-approves, one cent more does not.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/expense-capture-core/spec.md#scenario-below-threshold-claim-auto-approves
	 */
	public function testTheAutoApproveBandEndsAtFiveHundredEuro(): void {
		$this->assertSame('auto-approve', $this->routeOf(total: 500.0)['action']);
		$this->assertSame('route-to-approver', $this->routeOf(total: 500.01)['action']);
	}//end testTheAutoApproveBandEndsAtFiveHundredEuro()

	/**
	 * Scenario: Above-threshold claim requires approver.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/expense-capture-core/spec.md#scenario-above-threshold-claim-requires-approver
	 */
	public function testAClaimOfFifteenHundredEuroGoesToAManager(): void {
		$band = $this->routeOf(total: 1500.0);

		$this->assertSame('route-to-approver', $band['action']);
		$this->assertSame('manager', $band['role']);
		$this->assertArrayNotHasKey('dualControl', $band);
	}//end testAClaimOfFifteenHundredEuroGoesToAManager()

	/**
	 * Scenario: Escalation chain routes to CFO for high claims.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/expense-capture-core/spec.md#scenario-escalation-chain-routes-to-cfo-for-high-claims
	 */
	public function testAClaimOfSixThousandEuroGoesToTheCfoWithDualControl(): void {
		$band = $this->routeOf(total: 6000.0);

		$this->assertSame('route-to-approver', $band['action']);
		$this->assertSame('cfo', $band['role']);
		$this->assertTrue($band['dualControl']);

		$this->assertSame('manager', $this->routeOf(total: 5000.0)['role']);
	}//end testAClaimOfSixThousandEuroGoesToTheCfoWithDualControl()
}//end class
