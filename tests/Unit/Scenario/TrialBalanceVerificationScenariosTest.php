<?php

/**
 * Scenario tests for the trial balance of bookkeeping-financial-statements.
 *
 * The test reads the lifecycle and aggregation the register ships on the TrialBalance schema.
 *
 * @category Test
 * @link https://conduction.nl
 *
 * @spec openspec/specs/bookkeeping-financial-statements/spec.md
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
 * The trial balance sums the debits and credits of the ledger and flags whether they are equal.
 */
final class TrialBalanceVerificationScenariosTest extends TestCase {

	/**
	 * Scenario: Trial balance verifies debits = credits.
	 *
	 * @return void
	 */
	public function testTheTrialBalanceSumsDebitsAndCreditsAndChecksTheyAreEqual(): void {
		$schema = RegisterSchema::schema(slug: 'TrialBalance');
		$totals = $schema['x-openregister-aggregations']['trialBalanceTotals'];

		$this->assertSame(expected: 'GLLine', actual: $totals['from']);
		$this->assertFalse(condition: $totals['filter']['eliminationFlag'], message: 'eliminated lines stay out');

		$sums = [];
		foreach ($totals['metrics'] as $metric) {
			if ($metric['metric'] === 'sum') {
				$this->assertSame(expected: 'amount', actual: $metric['field']);
				$sums[$metric['as']] = $metric['condition']['side'];
			}
		}

		$this->assertSame(expected: ['totalDebits' => 'debit', 'totalCredits' => 'credit'], actual: $sums);
		$this->assertContains(needle: ['metric' => 'check', 'as' => 'isBalanced'], haystack: $totals['metrics']);
		$this->assertSame(expected: 'boolean', actual: $schema['properties']['isBalanced']['type']);
	}//end testTheTrialBalanceSumsDebitsAndCreditsAndChecksTheyAreEqual()
}//end class
