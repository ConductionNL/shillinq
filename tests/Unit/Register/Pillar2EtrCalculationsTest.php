<?php

/**
 * The jurisdiction ETR and top-up calculations of the CbCR and Pillar 2 register, evaluated.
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
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Register;

use OCA\Shillinq\Tests\Unit\Service\Support\RegisterSchema;
use PHPUnit\Framework\TestCase;

/**
 * The declared `expr` strings of Pillar2JurisdictionComputation, run over the scenarios' figures.
 *
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 */
final class Pillar2EtrCalculationsTest extends TestCase {

	/**
	 * The calculations, by name.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private function calculations(): array {
		return RegisterSchema::schema('Pillar2JurisdictionComputation')['x-openregister-calculations'];
	}//end calculations()

	/**
	 * One calculated or given value of a computation, resolving calculations on demand.
	 *
	 * @param string               $name   The field.
	 * @param array<string, mixed> $object The given figures.
	 *
	 * @return float
	 */
	private function value(string $name, array $object): float {
		$calc = $this->calculations();
		if (isset($calc[$name]) === true) {
			return $this->expression(expr: $calc[$name]['expr'], object: $object);
		}

		return (float) ($object[$name] ?? 0.0);
	}//end value()

	/**
	 * Evaluate an `expr` of the register: + - * /, MIN, MAX, SUM and `@self.field`.
	 *
	 * @param string               $expr   The expression.
	 * @param array<string, mixed> $object The given figures.
	 *
	 * @return float
	 */
	private function expression(string $expr, array $object): float {
		$expr = preg_replace_callback(
			'/SUM\(@self\.(\w+)\[\]\.(\w+)\)/',
			static fn (array $m): string => (string) array_sum(array_column($object[$m[1]] ?? [], $m[2])),
			$expr
		);
		$expr = preg_replace_callback(
			'/@self\.(\w+)/',
			fn (array $m): string => '('.var_export($this->value($m[1], $object), true).')',
			$expr
		);

		return $this->arithmetic(expr: $expr);
	}//end expression()

	/**
	 * Evaluate numbers, + - * /, parentheses and MIN/MAX of two.
	 *
	 * @param string $expr The expression with numbers only.
	 *
	 * @return float
	 */
	private function arithmetic(string $expr): float {
		preg_match_all('/[A-Z]+|-?[0-9]+(?:\.[0-9]+)?(?:E[+-]?[0-9]+)?|[-+*\/(),]/', $expr, $found);
		$tokens = $found[0];
		$at     = 0;
		$result = $this->sum(tokens: $tokens, at: $at);
		self::assertSame(count($tokens), $at, 'the whole expression is read');

		return $result;
	}//end arithmetic()

	/**
	 * A sum of products.
	 *
	 * @param array<int, string> $tokens The tokens.
	 * @param int                $at     The position, advanced.
	 *
	 * @return float
	 */
	private function sum(array $tokens, int &$at): float {
		$total = $this->product(tokens: $tokens, at: $at);
		while (in_array(($tokens[$at] ?? ''), ['+', '-'], true) === true) {
			$sign = $tokens[$at++];
			$next = $this->product(tokens: $tokens, at: $at);
			if ($sign === '-') {
				$next = -$next;
			}

			$total += $next;
		}

		return $total;
	}//end sum()

	/**
	 * A product of factors.
	 *
	 * @param array<int, string> $tokens The tokens.
	 * @param int                $at     The position, advanced.
	 *
	 * @return float
	 */
	private function product(array $tokens, int &$at): float {
		$total = $this->factor(tokens: $tokens, at: $at);
		while (in_array(($tokens[$at] ?? ''), ['*', '/'], true) === true) {
			$sign = $tokens[$at++];
			$next = $this->factor(tokens: $tokens, at: $at);
			if ($sign === '*') {
				$total *= $next;
				continue;
			}

			$total /= $next;
		}

		return $total;
	}//end product()

	/**
	 * A number, a parenthesised sum or MIN/MAX of two sums.
	 *
	 * @param array<int, string> $tokens The tokens.
	 * @param int                $at     The position, advanced.
	 *
	 * @return float
	 */
	private function factor(array $tokens, int &$at): float {
		$token = $tokens[$at++];
		if ($token === '(') {
			$inner = $this->sum(tokens: $tokens, at: $at);
			$at++;
			return $inner;
		}

		if ($token === 'MIN' || $token === 'MAX') {
			$at++;
			$first = $this->sum(tokens: $tokens, at: $at);
			$at++;
			$second = $this->sum(tokens: $tokens, at: $at);
			$at++;
			if ($token === 'MIN') {
				return min($first, $second);
			}

			return max($first, $second);
		}

		self::assertIsNumeric($token, 'a number or a known function');

		return (float) $token;
	}//end factor()

	/**
	 * NL with GloBE income 11.5M and covered taxes 2.53M has an ETR of 22% and no top-up rate.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/bookkeeping-cbcr-pillar2/spec.md#scenario-nl-jurisdictie-etr-22-in-fy2026
	 */
	public function testTheNlEtrIs22PercentAndNothingIsToppedUp(): void {
		$nl = ['commercialProfitBeforeTax' => 11500000.0, 'globeIncomeAdjustments' => [], 'adjustedCoveredTaxes' => 2530000.0, 'minimumRate' => 0.15];

		$this->assertEqualsWithDelta(0.22, $this->value('etrJurisdiction', $nl), 0.0000001);
		$this->assertSame(0.0, $this->value('topUpTaxRate', $nl));
	}//end testTheNlEtrIs22PercentAndNothingIsToppedUp()

	/**
	 * Bermuda with no covered taxes has ETR 0, a 15% top-up rate, SBIE 200,000 and a top-up of 1,170,000.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/bookkeeping-cbcr-pillar2/spec.md#scenario-laagbelaste-jurisdictie-bermuda-etr-0-triggert-top-up
	 */
	public function testBermudaWithNoTaxIsToppedUpTo15Percent(): void {
		$bermuda = [
			'commercialProfitBeforeTax' => 8000000.0, 'globeIncomeAdjustments' => [], 'adjustedCoveredTaxes' => 0.0, 'minimumRate' => 0.15,
			'payroll' => 1000000.0, 'carveOutRatePayroll' => 0.12, 'tangibleAssetsNbv' => 1000000.0, 'carveOutRateTangible' => 0.08,
		];

		$this->assertSame(0.0, $this->value('etrJurisdiction', $bermuda));
		$this->assertEqualsWithDelta(0.15, $this->value('topUpTaxRate', $bermuda), 0.0000001);
		$this->assertEqualsWithDelta(200000.0, $this->value('substanceBasedIncomeExclusion', $bermuda), 0.001);
		$this->assertEqualsWithDelta(7800000.0, $this->value('excessProfit', $bermuda), 0.001);
		$this->assertEqualsWithDelta(1170000.0, $this->value('topUpTaxAmount', $bermuda), 0.001);
	}//end testBermudaWithNoTaxIsToppedUpTo15Percent()

	/**
	 * A loss-making jurisdiction with covered taxes has no negative or runaway ETR: it stays between 0 and 1.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/bookkeeping-cbcr-pillar2/spec.md#requirement-req-cbc-004-etr-per-jurisdictie-berekenen
	 */
	public function testTheEtrStaysBetweenZeroAndOne(): void {
		$loss = ['commercialProfitBeforeTax' => 1000000.0, 'globeIncomeAdjustments' => [], 'adjustedCoveredTaxes' => 5000000.0, 'minimumRate' => 0.15];
		$this->assertSame(1.0, $this->value('etrJurisdiction', $loss));

		$negative = ['commercialProfitBeforeTax' => 2000000.0, 'globeIncomeAdjustments' => [], 'adjustedCoveredTaxes' => -100000.0, 'minimumRate' => 0.15];
		$this->assertSame(0.0, $this->value('etrJurisdiction', $negative));
	}//end testTheEtrStaysBetweenZeroAndOne()

	/**
	 * FY2026 carve-outs of 9.6% payroll and 7.6% tangible assets give 230,400 and 364,800, an SBIE of 595,200.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/bookkeeping-cbcr-pillar2/spec.md#scenario-sbie-fy2026-op-overgangspercentages
	 */
	public function testTheSbieFollowsTheFy2026TransitionPercentages(): void {
		$figures = [
			'commercialProfitBeforeTax' => 3000000.0, 'globeIncomeAdjustments' => [], 'adjustedCoveredTaxes' => 0.0, 'minimumRate' => 0.15,
			'payroll' => 2400000.0, 'carveOutRatePayroll' => 0.096, 'tangibleAssetsNbv' => 4800000.0, 'carveOutRateTangible' => 0.076,
		];

		$this->assertEqualsWithDelta(230400.0, $this->value('payrollCarveOut', $figures), 0.001);
		$this->assertEqualsWithDelta(364800.0, $this->value('tangibleAssetCarveOut', $figures), 0.001);
		$this->assertEqualsWithDelta(595200.0, $this->value('substanceBasedIncomeExclusion', $figures), 0.001);
		$this->assertEqualsWithDelta(2404800.0, $this->value('excessProfit', $figures), 0.001, 'the exclusion comes off the GloBE income');
	}//end testTheSbieFollowsTheFy2026TransitionPercentages()

	/**
	 * The corrections of the NL scenario (-800K, +200K, +150K) turn a 12M profit into a GloBE income of 11.55M.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/bookkeeping-cbcr-pillar2/spec.md#scenario-globe-income-nl-voor-fy2026
	 */
	public function testTheGlobeIncomeIsTheProfitPlusItsCorrections(): void {
		$nl = [
			'commercialProfitBeforeTax' => 12000000.0, 'adjustedCoveredTaxes' => 0.0, 'minimumRate' => 0.15,
			'globeIncomeAdjustments' => [
				['type' => 'excluded-dividends', 'amount' => -800000.0],
				['type' => 'stock-based-compensation', 'amount' => 200000.0],
				['type' => 'goodwill-impairment-reversal', 'amount' => 150000.0],
			],
		];

		$this->assertEqualsWithDelta(-450000.0, $this->value('globeIncomeAdjustmentTotal', $nl), 0.001);
		$this->assertEqualsWithDelta(11550000.0, $this->value('globeIncome', $nl), 0.001);
	}//end testTheGlobeIncomeIsTheProfitPlusItsCorrections()
}//end class
