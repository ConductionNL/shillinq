<?php

/**
 * The MKB exemption and the general tax credit of the IB return register, evaluated.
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
 * The declared `expr` strings of IBOndernemersaftrek and IBHeffingskortingenAlgemeen, run over the scenarios' figures.
 *
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 */
final class IbAangifteCalculationsTest extends TestCase {

	private const FRAGMENT = __DIR__.'/../../../lib/Settings/register.d/30-bookkeeping-ib-aangifte-zzp.json';

	/**
	 * The tax parameters of a year, from the seed objects of the register.
	 *
	 * @param int $year The tax year.
	 *
	 * @return array<string, mixed>
	 */
	private function parameters(int $year): array {
		$fragment = json_decode((string) file_get_contents(self::FRAGMENT), true, flags: JSON_THROW_ON_ERROR);
		foreach ($fragment['objects'] as $object) {
			if (($object['@self']['schema'] ?? '') === 'IBTaxParameterYear' && (int) ($object['fiscalYear'] ?? 0) === $year) {
				return $object;
			}
		}

		self::fail('no IBTaxParameterYear seed for '.$year);
	}//end parameters()

	/**
	 * Evaluate one calculation of a schema for an object of a return of the given tax year.
	 *
	 * @param string               $schema The schema slug.
	 * @param string               $name   The calculation.
	 * @param array<string, mixed> $object The given figures.
	 * @param int                  $year   The tax year of the return.
	 *
	 * @return float
	 */
	private function calculate(string $schema, string $name, array $object, int $year): float {
		$calculations = RegisterSchema::schema($schema)['x-openregister-calculations'];
		$parameters   = $this->parameters(year: $year);

		return $this->expression(expr: $calculations[$name]['expr'], object: $object, calculations: $calculations, parameters: $parameters);
	}//end calculate()

	/**
	 * Evaluate an `expr`: + - * /, max, min, `@self.field` and the parameter lookup of the tax year.
	 *
	 * @param string                           $expr         The expression.
	 * @param array<string, mixed>             $object       The given figures.
	 * @param array<string, array<string, mixed>> $calculations The calculations of the schema.
	 * @param array<string, mixed>             $parameters   The tax parameters of the year.
	 *
	 * @return float
	 */
	private function expression(string $expr, array $object, array $calculations, array $parameters): float {
		$expr = preg_replace_callback(
			'/lookup\(IBTaxParameterYear, fiscalYear == IBAangifte\[@self\.taxReturnId\]\.taxYear\)\.(\w+)/',
			static fn (array $m): string => '('.var_export((float) $parameters[$m[1]], true).')',
			$expr
		);
		$expr = preg_replace_callback(
			'/@self\.(\w+)/',
			function (array $m) use ($object, $calculations, $parameters): string {
				$name  = $m[1];
				$value = (float) ($object[$name] ?? 0.0);
				if (isset($calculations[$name]['expr']) === true) {
					$value = $this->expression(expr: $calculations[$name]['expr'], object: $object, calculations: $calculations, parameters: $parameters);
				}

				return '('.var_export($value, true).')';
			},
			$expr
		);

		$tokens = [];
		preg_match_all('/[a-z]+|[0-9]+(?:\.[0-9]+)?(?:E[+-]?[0-9]+)?|[-+*\/(),]/', $expr, $found);
		$tokens = $found[0];
		$at     = 0;
		$result = $this->sum(tokens: $tokens, at: $at);
		self::assertSame(count($tokens), $at, 'the whole expression is read');

		return $result;
	}//end expression()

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
	 * A number, a negated factor, a parenthesised sum or a max / min call.
	 *
	 * @param array<int, string> $tokens The tokens.
	 * @param int                $at     The position, advanced.
	 *
	 * @return float
	 */
	private function factor(array $tokens, int &$at): float {
		$token = $tokens[$at++];
		if ($token === '-') {
			return -$this->factor(tokens: $tokens, at: $at);
		}

		if ($token === '(') {
			$value = $this->sum(tokens: $tokens, at: $at);
			$at++;

			return $value;
		}

		if ($token === 'max' || $token === 'min') {
			$at++;
			$first = $this->sum(tokens: $tokens, at: $at);
			$at++;
			$second = $this->sum(tokens: $tokens, at: $at);
			$at++;

			if ($token === 'max') {
				return max($first, $second);
			}

			return min($first, $second);
		}

		return (float) $token;
	}//end factor()

	/**
	 * The general tax credit of a 2026 return with this box 1 income.
	 *
	 * @param float $income The box 1 income.
	 *
	 * @return float
	 */
	private function credit(float $income): float {
		$object = ['taxReturnId' => 'r1', 'box1Income' => $income];

		return $this->calculate(schema: 'IBHeffingskortingenAlgemeen', name: 'generalTaxCredit', object: $object, year: 2026);
	}//end credit()

	/**
	 * A profit of EUR 41.947 under the 2026 rate gives the exemption and the taxable profit.
	 *
	 * @return void
	 */
	public function testMkbExemptionIsTheRateTimesTheProfit(): void {
		$object = ['taxReturnId' => 'r1', 'profitAfterDeduction' => 41947.0];

		$exemption = $this->calculate(schema: 'IBOndernemersaftrek', name: 'mkbProfitExemption', object: $object, year: 2026);
		$taxable   = $this->calculate(schema: 'IBOndernemersaftrek', name: 'taxableProfit', object: $object, year: 2026);

		self::assertEqualsWithDelta(5327.27, $exemption, 0.005);
		self::assertEqualsWithDelta(41947.0 - $exemption, $taxable, 0.0001);
	}//end testMkbExemptionIsTheRateTimesTheProfit()

	/**
	 * A loss gets no exemption and stays as it is for carry-over.
	 *
	 * @return void
	 */
	public function testMkbExemptionIsSkippedForALoss(): void {
		$object = ['taxReturnId' => 'r1', 'profitAfterDeduction' => -3200.0];

		self::assertSame(0.0, $this->calculate(schema: 'IBOndernemersaftrek', name: 'mkbProfitExemption', object: $object, year: 2026));
		self::assertSame(-3200.0, $this->calculate(schema: 'IBOndernemersaftrek', name: 'taxableProfit', object: $object, year: 2026));
	}//end testMkbExemptionIsSkippedForALoss()

	/**
	 * The credit at EUR 56.000 follows the phase-out with the parameters of the year.
	 *
	 * @return void
	 */
	public function testGeneralTaxCreditPhasesOut(): void {
		$p        = $this->parameters(year: 2026);
		$expected = max((float) $p['ahkMax'] - (float) $p['ahkPhaseoutRate'] * (56000.0 - (float) $p['ahkPhaseoutThreshold']), 0.0);

		$credit = $this->credit(income: 56000.0);

		self::assertEqualsWithDelta($expected, $credit, 0.0001);
		self::assertGreaterThan(0.0, $credit);
		self::assertLessThan((float) $p['ahkMax'], $credit);
	}//end testGeneralTaxCreditPhasesOut()

	/**
	 * The box 3 basis of the scenario: EUR 69.000 of assets under the 2026 tax-free equity.
	 *
	 * @return void
	 */
	public function testBox3BasisIsTheAssetsAboveTheTaxFreeEquity(): void {
		$object = ['taxReturnId' => 'r1', 'bankEnSavingsBalances' => 28000.0, 'otherAssets' => 41000.0, 'debts' => 0.0];

		$yield = $this->calculate(schema: 'IBBox3Vermogen', name: 'totalYieldBasis', object: $object, year: 2026);
		$basis = $this->calculate(schema: 'IBBox3Vermogen', name: 'taxableBasis', object: $object, year: 2026);

		self::assertSame(69000.0, $yield);
		self::assertEqualsWithDelta(69000.0 - (float) $this->parameters(year: 2026)['box3TaxExemptEquity'], $basis, 0.0001);
	}//end testBox3BasisIsTheAssetsAboveTheTaxFreeEquity()

	/**
	 * Assets under the tax-free equity, or cancelled out by debts, give a basis of zero.
	 *
	 * @return void
	 */
	public function testBox3BasisIsNeverNegative(): void {
		$object = ['taxReturnId' => 'r1', 'bankEnSavingsBalances' => 10000.0, 'otherAssets' => 0.0, 'debts' => 15000.0];

		self::assertSame(0.0, $this->calculate(schema: 'IBBox3Vermogen', name: 'taxableBasis', object: $object, year: 2026));
	}//end testBox3BasisIsNeverNegative()

	/**
	 * Below the threshold the credit is the maximum and far above it the credit is zero.
	 *
	 * @return void
	 */
	public function testGeneralTaxCreditIsBoundedByTheMaximumAndZero(): void {
		$p = $this->parameters(year: 2026);

		$low  = $this->credit(income: 10000.0);
		$high = $this->credit(income: 200000.0);

		self::assertEqualsWithDelta((float) $p['ahkMax'], $low, 0.0001);
		self::assertSame(0.0, $high);
	}//end testGeneralTaxCreditIsBoundedByTheMaximumAndZero()
}//end class
