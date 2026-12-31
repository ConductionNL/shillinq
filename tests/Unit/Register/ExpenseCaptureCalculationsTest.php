<?php

/**
 * Unit tests for the rules declared on the Receipt, PerDiem and ExpenseClaimEntry schemas.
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
 * The expressions are evaluated here with the operators they use (if, eq, ne,
 * prop, lit, multiply, diffDays), the way OpenRegister's CalculationEvaluator
 * reads them. A referenced master row (`@ref.rate.dailyRate`) is passed in the
 * object under that key.
 *
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 */
final class ExpenseCaptureCalculationsTest extends TestCase {

	/**
	 * Evaluate a JSON-AST node against an object.
	 *
	 * @param mixed                $node   The node.
	 * @param array<string, mixed> $object The object.
	 *
	 * @return mixed
	 */
	private function evaluate(mixed $node, array $object): mixed {
		$operator = array_key_first($node);
		$args     = $node[$operator];

		if ($operator === 'if') {
			if ($this->evaluate($args[0], $object) === true) {
				return $this->evaluate($args[1], $object);
			}

			return $this->evaluate($args[2], $object);
		}

		return match ($operator) {
			'lit'      => $args,
			'prop'     => ($object[$args] ?? null),
			'eq'       => ($this->evaluate($args[0], $object) === $this->evaluate($args[1], $object)),
			'ne'       => ($this->evaluate($args[0], $object) !== $this->evaluate($args[1], $object)),
			'*'        => ($this->evaluate($args[0], $object) * $this->evaluate($args[1], $object)),
			'diffDays' => (int) round((strtotime($this->evaluate($args[0], $object)) - strtotime($this->evaluate($args[1], $object))) / 86400),
			default    => $this->fail('Operator not expected: ' . $operator),
		};
	}//end evaluate()

	/**
	 * Evaluate one declared calculation.
	 *
	 * @param string               $slug   The schema.
	 * @param string               $name   The calculation.
	 * @param array<string, mixed> $object The object.
	 *
	 * @return mixed
	 */
	private function calculate(string $slug, string $name, array $object): mixed {
		$calc = RegisterSchema::schema($slug)['x-openregister-calculations'][$name];
		$this->assertTrue($calc['materialise']);

		return $this->evaluate($calc['expression'], $object);
	}//end calculate()

	/**
	 * A per-diem object that satisfies the schema.
	 *
	 * @param array<string, mixed> $fields Fields over the defaults.
	 *
	 * @return array<string, mixed>
	 */
	private static function perDiem(array $fields=[]): array {
		return $fields + [
			'perDiemNumber'   => 'PDM-2026-0001',
			'travelStartDate' => '2026-06-01',
			'travelEndDate'   => '2026-06-03',
			'nightCount'      => 2,
			'country'         => 'NL',
			'administrationId' => 'adm-consultancy-nl',
		];
	}//end perDiem()

	/**
	 * Two nights at the 125.00 master rate give an allowance of 250.00.
	 *
	 * @spec openspec/specs/expense-capture-core/spec.md#scenario-per-diem-auto-calculates-allowance
	 *
	 * @return void
	 */
	public function testThePerDiemAllowanceIsTheNightsTimesTheMasterRate(): void {
		$object = self::perDiem() + ['@ref.rate.dailyRate' => 125.0];

		$this->assertEqualsWithDelta(250.0, $this->calculate('PerDiem', 'allowanceAmount', $object), 0.001);
		$this->assertEqualsWithDelta(375.0, $this->calculate('PerDiem', 'allowanceAmount', ['nightCount' => 3] + $object), 0.001);
	}//end testThePerDiemAllowanceIsTheNightsTimesTheMasterRate()

	/**
	 * A night count that does not match the dates gives a warning and still validates.
	 *
	 * @spec openspec/specs/expense-capture-core/spec.md#scenario-night-count-mismatch-is-warned-but-not-rejected
	 *
	 * @return void
	 */
	public function testANightCountThatDoesNotMatchTheDatesIsWarnedAboutNotRejected(): void {
		$calc = RegisterSchema::schema('PerDiem')['x-openregister-calculations']['nightCountWarning'];
		$this->assertSame('warning', $calc['severity']);

		$off = self::perDiem(['nightCount' => 3]);
		$this->assertSame('Night count does not match travel dates — please verify', $this->calculate('PerDiem', 'nightCountWarning', $off));
		$this->assertSame([], RegisterSchema::errors('PerDiem', $off));

		$this->assertNull($this->calculate('PerDiem', 'nightCountWarning', self::perDiem()));
	}//end testANightCountThatDoesNotMatchTheDatesIsWarnedAboutNotRejected()

	/**
	 * A receipt in another currency validates and converts at the effective rate; a euro receipt is unchanged.
	 *
	 * @spec openspec/specs/expense-capture-core/spec.md#scenario-schema-validator-accepts-a-foreign-currency-receipt
	 *
	 * @return void
	 */
	public function testAForeignCurrencyReceiptValidatesAndConvertsAtTheRate(): void {
		$receipt = [
			'receiptNumber'        => 'REC-2026-0001',
			'photoUri'             => 's3://shillinq-receipts/adm/2026/06/rec-0001.jpg',
			'amount'               => 45.0,
			'currency'             => 'USD',
			'exchangeRate'         => 0.92,
			'amountInBaseCurrency' => 41.4,
			'receiptDate'          => '2026-06-01',
			'category'             => 'travel',
			'administrationId'     => 'adm-consultancy-nl',
		];

		$this->assertSame([], RegisterSchema::errors('Receipt', $receipt));
		$this->assertEqualsWithDelta(41.4, $this->calculate('Receipt', 'multiCurrencyConversion', $receipt + ['@ref.fxRate.rate' => 0.92]), 0.001);
		$this->assertEqualsWithDelta(45.0, $this->calculate('Receipt', 'multiCurrencyConversion', ['currency' => 'EUR', 'amount' => 45.0]), 0.001);
	}//end testAForeignCurrencyReceiptValidatesAndConvertsAtTheRate()

	/**
	 * A receipt with a negative amount is refused on the amount; the same receipt with a positive one is accepted.
	 *
	 * @spec openspec/specs/expense-capture-core/spec.md#scenario-schema-rejects-negative-amount
	 *
	 * @return void
	 */
	public function testAReceiptWithANegativeAmountIsRefused(): void {
		$receipt = [
			'receiptNumber'        => 'REC-2026-0002',
			'photoUri'             => 's3://shillinq-receipts/adm/2026/06/rec-0002.jpg',
			'amount'               => 25.0,
			'currency'             => 'EUR',
			'amountInBaseCurrency' => 25.0,
			'receiptDate'          => '2026-06-01',
			'category'             => 'travel',
			'administrationId'     => 'adm-consultancy-nl',
		];

		$this->assertSame([], RegisterSchema::errors('Receipt', $receipt));

		$errors = RegisterSchema::errors('Receipt', ['amount' => -25.0, 'amountInBaseCurrency' => -25.0] + $receipt);
		$this->assertSame(['/amount'], array_keys($errors));
	}//end testAReceiptWithANegativeAmountIsRefused()

	/**
	 * A receipt without a photo is refused on the photo, with the photo it is accepted.
	 *
	 * @spec openspec/specs/expense-capture-core/spec.md#scenario-photo-uri-is-required-before-claim-submission
	 *
	 * @return void
	 */
	public function testAReceiptWithoutAPhotoIsRefused(): void {
		$receipt = [
			'receiptNumber'        => 'REC-2026-0003',
			'photoUri'             => 's3://shillinq-receipts/adm/2026/06/rec-0003.jpg',
			'amount'               => 25.0,
			'currency'             => 'EUR',
			'amountInBaseCurrency' => 25.0,
			'receiptDate'          => '2026-06-01',
			'category'             => 'travel',
			'administrationId'     => 'adm-consultancy-nl',
		];

		$this->assertSame([], RegisterSchema::errors('Receipt', $receipt));
		$this->assertSame(['/photoUri'], array_keys(RegisterSchema::errors('Receipt', ['photoUri' => null] + $receipt)));

		unset($receipt['photoUri']);
		$this->assertSame(['/'], array_keys(RegisterSchema::errors('Receipt', $receipt)));
	}//end testAReceiptWithoutAPhotoIsRefused()

	/**
	 * A receipt of 108.00 USD, on a day when EUR 1.00 buys USD 1.08, is worth 100.00 EUR.
	 *
	 * The calculation multiplies by the rate of the day's FxRate row, so that row
	 * holds the EUR value of one USD (1 / 1.08).
	 *
	 * @spec openspec/specs/expense-capture-core/spec.md#scenario-receipt-in-usd-auto-converts-to-eur
	 *
	 * @return void
	 */
	public function testAUsdReceiptConvertsToTheEuroValueOfTheDay(): void {
		$receipt = [
			'currency'    => 'USD',
			'amount'      => 108.0,
			'receiptDate' => '2026-06-01',
		];

		$this->assertEqualsWithDelta(100.0, $this->calculate('Receipt', 'multiCurrencyConversion', $receipt + ['@ref.fxRate.rate' => (1 / 1.08)]), 0.001);
		$this->assertEqualsWithDelta(108.0, $this->calculate('Receipt', 'multiCurrencyConversion', ['currency' => 'EUR'] + $receipt), 0.001);
	}//end testAUsdReceiptConvertsToTheEuroValueOfTheDay()

	/**
	 * A journey of zero or negative distance is refused on the distance, and the total is distance times the applied rate.
	 *
	 * @spec openspec/specs/expense-capture-core/spec.md#scenario-zero-or-negative-distance-is-rejected
	 * @spec openspec/specs/expense-capture-core/spec.md#scenario-mileage-auto-calculates-total
	 *
	 * @return void
	 */
	public function testAMileageEntryNeedsADistanceAndTotalsDistanceTimesRate(): void {
		$entry = [
			'mileageNumber'    => 'MIL-2026-0001',
			'journeyDate'      => '2026-06-01',
			'fromLocation'     => 'Utrecht',
			'toLocation'       => 'Amsterdam',
			'distance'         => 150,
			'vehicleType'      => 'car',
			'ratePerKm'        => 0.21,
			'administrationId' => 'adm-consultancy-nl',
		];

		$this->assertSame([], RegisterSchema::errors('MileageEntry', $entry));
		$this->assertSame(['/distance'], array_keys(RegisterSchema::errors('MileageEntry', ['distance' => 0] + $entry)));
		$this->assertSame(['/distance'], array_keys(RegisterSchema::errors('MileageEntry', ['distance' => -5] + $entry)));

		$this->assertEqualsWithDelta(31.5, $this->calculate('MileageEntry', 'totalAmount', $entry + ['@ref.rate.ratePerKm' => 0.21]), 0.001);
	}//end testAMileageEntryNeedsADistanceAndTotalsDistanceTimesRate()
	public function testAnUnknownCountryCodeIsRejectedAndAValidOneStillPasses(): void {
		$unknown = RegisterSchema::errors('PerDiem', self::perDiem(['country' => 'XX']));
		$this->assertNotSame([], $unknown, 'A per-diem for country XX fails validation.');
		$this->assertStringContainsString('country', json_encode($unknown));

		foreach (['NL', 'DE', 'US', 'ZW'] as $code) {
			$this->assertSame([], RegisterSchema::errors('PerDiem', self::perDiem(['country' => $code])), $code . ' is a valid code.');
		}

		$this->assertNotSame([], RegisterSchema::errors('PerDiem', self::perDiem(['country' => 'nl'])), 'The code is upper case.');
	}//end testAnUnknownCountryCodeIsRejectedAndAValidOneStillPasses()

	public function testAClaimTotalIsTheSumOfItsReceiptsMileageAndPerDiem(): void {
		$aggregation = RegisterSchema::schema('ExpenseClaimEntry')['x-openregister-aggregations']['claimTotalAmount'];
		$this->assertSame('sum', $aggregation['operation']);
		$this->assertSame('totalAmount', $aggregation['targetField']);

		$rows = [
			'Receipt'      => [['claimId' => 'c1', 'amountInBaseCurrency' => 50.0], ['claimId' => 'c2', 'amountInBaseCurrency' => 999.0]],
			'MileageEntry' => [['claimId' => 'c1', 'totalAmount' => 31.5]],
			'PerDiem'      => [['claimId' => 'c1', 'allowanceAmount' => 250.0]],
		];

		$total = 0.0;
		foreach ($aggregation['sources'] as $source) {
			foreach ($rows[$source['schema']] as $row) {
				if ($row[$source['joinField']] === 'c1') {
					$total += $row[$source['amountField']];
				}
			}
		}

		$this->assertEqualsWithDelta(331.5, $total, 0.001);
		$this->assertSame(['Receipt', 'MileageEntry', 'PerDiem'], array_column($aggregation['sources'], 'schema'));
	}//end testAClaimTotalIsTheSumOfItsReceiptsMileageAndPerDiem()
}//end class
