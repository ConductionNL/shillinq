<?php

/**
 * Unit tests for VatBbvLedgerTailChecks' annual-accounts completeness rule.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Standards\Checks
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Standards\Checks;

use OCA\Shillinq\Standards\Checks\VatBbvLedgerTailChecks;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * bbv-art24-jaarstukken: with both parts declared, the annual accounts must
 * themselves be a record, and every one of their four components present.
 */
#[CoversClass(\OCA\Shillinq\Standards\Checks\VatBbvLedgerTailChecks::class)]
#[UsesClass(\OCA\Shillinq\Standards\Checks\TailCheckValues::class)]
final class VatBbvLedgerTailChecksJaarstukkenTailTest extends TestCase {

	/**
	 * Run the rule on one statement.
	 *
	 * @param array<string, mixed> $statement The statement.
	 *
	 * @return bool
	 */
	private static function passes(array $statement): bool {
		return (VatBbvLedgerTailChecks::checks()['BbvStatement']['bbv-art24-jaarstukken'])($statement, ['jurisdiction' => 'NL']);
	}//end passes()

	/**
	 * Both parts declared but the annual accounts are not a record: refused.
	 *
	 * @return void
	 */
	public function testAnnualAccountsThatAreNotARecordFail(): void {
		$base = ['documentType' => 'Jaarstukken', 'parts' => ['jaarverslag', 'annualAccounts']];

		$this->assertFalse(self::passes($base + ['annualAccounts' => 'see attachment']));
		$this->assertFalse(self::passes($base));
	}//end testAnnualAccountsThatAreNotARecordFail()

	/**
	 * Each of the four components is required: dropping any one is refused.
	 *
	 * @return void
	 */
	public function testEveryAnnualAccountsComponentIsRequired(): void {
		$complete = ['overviewRevenueExpenses' => true, 'balance' => true, 'lawfulnessAccountability' => true, 'auditorsStatement' => true];
		$base = ['documentType' => 'jaarstukken', 'parts' => ['jaarverslag', 'annualAccounts']];

		$this->assertTrue(self::passes($base + ['annualAccounts' => $complete]));
		foreach (array_keys($complete) as $key) {
			$partial = $complete;
			unset($partial[$key]);
			$this->assertFalse(self::passes($base + ['annualAccounts' => $partial]), $key . ' missing must fail');
		}
	}//end testEveryAnnualAccountsComponentIsRequired()
}//end class
