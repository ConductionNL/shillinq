<?php

/**
 * Coverage-tail tests for AmlBankingChecks: the Form 8300 payer-statement
 * deadline that cannot be formed.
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

use OCA\Shillinq\Standards\Checks\AmlBankingChecks;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * A transaction dated in year -2 makes the "31 January next year" deadline
 * the unparseable "-1-01-31"; the check then fails closed.
 */
#[CoversClass(\OCA\Shillinq\Standards\Checks\AmlBankingChecks::class)]
#[UsesClass(\OCA\Shillinq\Standards\Checks\CheckFields::class)]
final class AmlBankingChecksCoverageTailTest extends TestCase {

	/**
	 * An unformable payer-statement deadline fails the check.
	 *
	 * @return void
	 */
	public function testAnUnformableDeadlineFailsThePayerStatementCheck(): void {
		$check = AmlBankingChecks::checks()['AmlReport']['us-form8300-payer-statement'];

		$this->assertFalse(
			$check(
				['reportType' => '8300', 'transactionDate' => '-0002-06-01', 'payerStatementDate' => '-0002-07-01'],
				['jurisdiction' => 'US']
			)
		);

	}//end testAnUnformableDeadlineFailsThePayerStatementCheck()

	/**
	 * The Jan 31 deadline keeps its own year at the edges: year 0 gives 0001-01-31
	 * (not 2001-01-31), and a transaction in 9999 has no formable deadline and fails.
	 *
	 * @return void
	 */
	public function testThePayerStatementDeadlineYearIsZeroPaddedAndBounded(): void {
		$check = AmlBankingChecks::checks()['AmlReport']['us-form8300-payer-statement'];

		$this->assertFalse(
			$check(
				['reportType' => '8300', 'transactionDate' => '0000-06-01', 'payerStatementDate' => '0001-03-01'],
				['jurisdiction' => 'US']
			)
		);
		$this->assertTrue(
			$check(
				['reportType' => '8300', 'transactionDate' => '0000-06-01', 'payerStatementDate' => '0001-01-31'],
				['jurisdiction' => 'US']
			)
		);
		$this->assertFalse(
			$check(
				['reportType' => '8300', 'transactionDate' => '9999-06-01', 'payerStatementDate' => '9999-07-01'],
				['jurisdiction' => 'US']
			)
		);

	}//end testThePayerStatementDeadlineYearIsZeroPaddedAndBounded()
}//end class
