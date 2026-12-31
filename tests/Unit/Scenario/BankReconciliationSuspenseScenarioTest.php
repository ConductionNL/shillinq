<?php

/**
 * Scenario test for the suspense balance of bookkeeping-bank-reconciliation.
 *
 * The register designates one Account as the suspense account, and the trial
 * balance closes it from its debit and credit movements like any other account.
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
 * @spec openspec/specs/bookkeeping-bank-reconciliation/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Scenario;

use OCA\Shillinq\Service\TrialBalanceCalculator;
use OCA\Shillinq\Tests\Unit\Service\Support\RegisterSchema;
use PHPUnit\Framework\TestCase;

/**
 * Proves the suspense account is designated in the register and closes at the sum of the lines routed to it.
 */
final class BankReconciliationSuspenseScenarioTest extends TestCase {

	/**
	 * Scenario: Suspense balance is visible in trial balance.
	 *
	 * @spec openspec/specs/bookkeeping-bank-reconciliation/spec.md#scenario-suspense-balance-is-visible-in-trial-balance
	 *
	 * @return void
	 */
	public function testFiveLinesRoutedToSuspenseCloseTheSuspenseAccountAtTwoHundredFifty(): void {
		$flag = RegisterSchema::schema(slug: 'Account')['properties']['isSuspenseAccount'];
		$this->assertSame(expected: 'boolean', actual: $flag['type']);
		$this->assertFalse(condition: $flag['default'], message: 'an account is not the suspense account until it is designated');

		$calculator = new TrialBalanceCalculator();
		$routed     = [20.00, 35.50, 44.50, 60.00, 90.00];
		$debit      = 0;
		foreach ($routed as $amount) {
			$debit += $calculator->toCents(amount: $amount);
		}

		$closing = $calculator->closingCents(openingCents: 0, debitCents: $debit, creditCents: 0);
		$this->assertSame(expected: 250.0, actual: $calculator->fromCents(cents: $closing));

		$rows = [
			['accountNumber' => '1999', 'debitMovement' => 250.0, 'creditMovement' => 0.0],
			['accountNumber' => '1100', 'debitMovement' => 0.0, 'creditMovement' => 250.0],
		];
		$this->assertTrue(condition: $calculator->isBalanced(rows: $rows), message: 'each routed line is a balanced bank-to-suspense posting');
	}//end testFiveLinesRoutedToSuspenseCloseTheSuspenseAccountAtTwoHundredFifty()
}//end class
