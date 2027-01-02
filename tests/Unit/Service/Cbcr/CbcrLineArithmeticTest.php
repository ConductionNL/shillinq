<?php

/**
 * Unit tests for the CbcrLineArithmetic trait.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Service\Cbcr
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

namespace OCA\Shillinq\Tests\Unit\Service\Cbcr;

use OCA\Shillinq\Service\Cbcr\CbcrFiguresService;
use OCA\Shillinq\Service\Cbcr\CbcrLineArithmetic;
use PHPUnit\Framework\TestCase;

/**
 * A host for the trait: the constants it expects, and public doors onto its private statics.
 */
final class LineArithmeticProbe {
	use CbcrLineArithmetic;

	private const FIGURES       = CbcrFiguresService::FIGURES;
	private const PILLAR2_INPUTS = CbcrFiguresService::PILLAR2_INPUTS;
	private const STATELESS     = CbcrFiguresService::STATELESS;

	/**
	 * Call one of the trait's statics by name.
	 *
	 * @param string $method The method.
	 * @param mixed  ...$args Its arguments.
	 *
	 * @return mixed
	 */
	public static function call(string $method, mixed ...$args): mixed {
		return self::$method(...$args);
	}//end call()
}//end class

/**
 * The pure line and figure arithmetic of the country-by-country report.
 */
final class CbcrLineArithmeticTest extends TestCase {
	public function testStampedLineCountsRegardlessOfTransactionState(): void {
		$this->assertTrue(LineArithmeticProbe::call('counts', ['countsInResult' => true], ['state' => 'draft']));
		$this->assertFalse(LineArithmeticProbe::call('counts', ['countsInResult' => false], ['state' => 'posted']));
	}

	public function testUnstampedLineCountsOnlyWhenItsTransactionIsPosted(): void {
		$this->assertTrue(LineArithmeticProbe::call('counts', [], ['state' => 'posted']));
		$this->assertTrue(LineArithmeticProbe::call('counts', ['countsInResult' => null], ['state' => 'posted']));
		$this->assertFalse(LineArithmeticProbe::call('counts', [], ['state' => 'draft']));
		$this->assertFalse(LineArithmeticProbe::call('counts', [], null));
	}

	public function testSignedPrefersTheStampedSignedAmount(): void {
		$this->assertSame(-5.5, LineArithmeticProbe::call('signed', ['signedAmount' => '-5.5', 'amount' => 99, 'side' => 'credit']));
	}

	public function testSignedNegatesDebitsAndKeepsCredits(): void {
		$this->assertSame(-10.0, LineArithmeticProbe::call('signed', ['amount' => 10, 'side' => 'debit']));
		$this->assertSame(10.0, LineArithmeticProbe::call('signed', ['amount' => 10, 'side' => 'credit']));
		$this->assertSame(0.0, LineArithmeticProbe::call('signed', []));
	}

	public function testIsResultLineReadsTheLinesClassBeforeTheAccountType(): void {
		$this->assertTrue(LineArithmeticProbe::call('isResultLine', ['accountClass' => 'pnl'], ['accountType' => 'asset']));
		$this->assertFalse(LineArithmeticProbe::call('isResultLine', ['accountClass' => 'balance'], ['accountType' => 'revenue']));
	}

	public function testIsResultLineFallsBackToTheAccountType(): void {
		$this->assertTrue(LineArithmeticProbe::call('isResultLine', [], ['accountType' => 'revenue']));
		$this->assertTrue(LineArithmeticProbe::call('isResultLine', [], ['accountType' => 'expense']));
		$this->assertFalse(LineArithmeticProbe::call('isResultLine', [], ['accountType' => 'liability']));
	}

	public function testCategoryOfTrimsAndReturnsNullWhenEmpty(): void {
		$this->assertSame('dividends', LineArithmeticProbe::call('categoryOf', ['cbcrCategory' => ' dividends ']));
		$this->assertNull(LineArithmeticProbe::call('categoryOf', ['cbcrCategory' => '  ']));
		$this->assertNull(LineArithmeticProbe::call('categoryOf', []));
	}

	public function testWhenGivesTheAmountOnlyIfItApplies(): void {
		$this->assertSame(3.5, LineArithmeticProbe::call('when', true, 3.5));
		$this->assertSame(0.0, LineArithmeticProbe::call('when', false, 3.5));
	}

	public function testTopKeepsTheTenLargestAndBreaksTiesByReference(): void {
		$rows = [];
		for ($i = 1; $i <= 12; $i++) {
			$rows['c' . $i] = ['ref' => 'c' . $i, 'amount' => (float)$i, 'related' => false];
		}

		$rows['c13'] = ['ref' => 'a-tie', 'amount' => 12.0, 'related' => true];

		$top = LineArithmeticProbe::call('top', $rows);

		$this->assertCount(10, $top);
		$this->assertSame(['a-tie', 'c12', 'c11'], array_column(array_slice($top, 0, 3), 'ref'));
		$this->assertTrue($top[0]['related']);
		$this->assertSame('c4', $top[9]['ref']);
	}

	public function testTopRoundsAmountsToCents(): void {
		$top = LineArithmeticProbe::call('top', ['x' => ['ref' => 'x', 'amount' => 1.005 + 1.0, 'related' => false]]);

		$this->assertSame(2.01, $top[0]['amount']);
	}

	public function testSumAddsFiguresRoundsAndUnionsActivities(): void {
		$members = [
			['entity' => ['entityName' => 'B BV', 'bizActivities' => ['CBC505', 'CBC501']], 'figures' => ['profitBeforeTax' => 10.004, 'numberOfEmployees' => 2.4, 'employeeMethod' => 'humaniq']],
			['entity' => ['entityName' => 'A BV', 'bizActivities' => ['CBC501']], 'figures' => ['profitBeforeTax' => 5.0, 'numberOfEmployees' => 2.4, 'deferredTaxExpense' => 1.234, 'employeeMethod' => 'entered']],
		];

		$sum = LineArithmeticProbe::call('sum', $members);

		$this->assertSame(15.0, $sum['profitBeforeTax']);
		$this->assertSame(5, $sum['numberOfEmployees']);
		$this->assertSame(1.23, $sum['deferredTaxExpense']);
		$this->assertSame(0.0, $sum['statedCapital']);
		$this->assertSame(['CBC501', 'CBC505'], $sum['mainBusinessActivities']);
		$this->assertSame('Entered: A BV; Headcount at year end from humaniq: B BV', $sum['employeeMethodologyNote']);
	}

	public function testMethodologyNoteSortsMethodsAndLabelsUnknownOnesAsEntered(): void {
		$this->assertSame('Entered: X, Y; Entered: Z', LineArithmeticProbe::call('methodologyNote', ['entered' => ['X', 'Y'], 'other' => ['Z']]));
		$this->assertSame('', LineArithmeticProbe::call('methodologyNote', []));
	}

	public function testJurisdictionOfUsesResidencyThenJurisdictionThenStateless(): void {
		$this->assertSame('NL', LineArithmeticProbe::call('jurisdictionOf', ['taxResidency' => 'nl', 'jurisdiction' => 'DE']));
		$this->assertSame('DE', LineArithmeticProbe::call('jurisdictionOf', ['jurisdiction' => 'de']));
		$this->assertSame('X5', LineArithmeticProbe::call('jurisdictionOf', ['jurisdiction' => 'Netherlands']));
	}

	public function testYearBoundsPreferTheAssessmentAndFallBackToTheCalendarYear(): void {
		$this->assertSame(['2025-04-01', '2026-03-31'], LineArithmeticProbe::call('yearBounds', ['fiscalYearStart' => '2025-04-01T00:00:00', 'fiscalYearEnd' => '2026-03-31'], 2025));
		$this->assertSame(['2025-01-01', '2025-12-31'], LineArithmeticProbe::call('yearBounds', ['fiscalYearStart' => 'soon', 'fiscalYearEnd' => '2026-03-31'], 2025));
		$this->assertSame(['2024-01-01', '2024-12-31'], LineArithmeticProbe::call('yearBounds', null, 2024));
	}
}//end class
