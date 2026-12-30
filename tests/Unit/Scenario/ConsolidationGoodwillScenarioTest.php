<?php

/**
 * Goodwill on a commercial acquisition: the declared calculation and the amortisation method.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Scenario
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://shillinq.nl
 *
 * @spec openspec/specs/bookkeeping-consolidation-commercial/spec.md#scenario-goodwill-on-a-rj-acquisition
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Scenario;

use OCA\Shillinq\Tests\Unit\Service\Support\RegisterSchema;
use PHPUnit\Framework\TestCase;

final class ConsolidationGoodwillScenarioTest extends TestCase {

	/**
	 * A Goodwill record for an acquisition of Target BV, with the figures of the scenario.
	 *
	 * @param float $price The purchase price.
	 *
	 * @return array<string,mixed> The record.
	 */
	private function acquisition(float $price): array {
		return [
			'consolidationGroupId'       => 'grp-holding',
			'subsidiaryEntityId'         => 'ent-target',
			'acquisitionDate'            => '2025-07-01',
			'purchasePrice'              => $price,
			'fairValueNetAssetsAcquired' => 1000000,
			'amortizationMethod'         => 'RJ-linear-10yr',
		];
	}//end acquisition()

	/**
	 * Evaluate the declared subtraction `@self.a - @self.b` over a record.
	 *
	 * @param string              $expression The declared expression.
	 * @param array<string,mixed> $record     The record.
	 *
	 * @return float The result.
	 */
	private function evaluate(string $expression, array $record): float {
		$this->assertMatchesRegularExpression(pattern: '/^@self\.\w+ - @self\.\w+$/', string: $expression);
		[$left, $right] = explode(separator: ' - ', string: $expression);

		return (float) $record[substr(string: $left, offset: 6)] - (float) $record[substr(string: $right, offset: 6)];
	}//end evaluate()

	/**
	 * The record validates, and the declared calculation gives goodwill of 500,000 for a 1.5 million price.
	 *
	 * @return void
	 */
	public function testAnRjAcquisitionRecordValidatesAndYieldsFiveHundredThousandOfGoodwill(): void {
		$record = $this->acquisition(price: 1500000);
		$calculation = RegisterSchema::schema(slug: 'Goodwill')['x-openregister-calculations']['goodwillAmount'];

		$this->assertSame(expected: [], actual: RegisterSchema::errors(slug: 'Goodwill', object: $record));
		$this->assertSame(expected: 500000.0, actual: $this->evaluate(expression: $calculation['expr'], record: $record));
	}//end testAnRjAcquisitionRecordValidatesAndYieldsFiveHundredThousandOfGoodwill()

	/**
	 * The ten-year linear amortisation is a declared method, and an unknown one is refused.
	 *
	 * @return void
	 */
	public function testTheTenYearLinearMethodIsDeclaredAndAnUnknownOneIsRefused(): void {
		$properties = RegisterSchema::schema(slug: 'Goodwill')['properties'];
		$this->assertContains(needle: 'RJ-linear-10yr', haystack: $properties['amortizationMethod']['enum']);

		$unknown = ['amortizationMethod' => 'RJ-linear-3yr'] + $this->acquisition(price: 1500000);
		$this->assertNotSame(expected: [], actual: RegisterSchema::errors(slug: 'Goodwill', object: $unknown));
	}//end testTheTenYearLinearMethodIsDeclaredAndAnUnknownOneIsRefused()

	/**
	 * A price below the fair value gives a negative amount, which is the badwill figure of the next scenario.
	 *
	 * @return void
	 */
	public function testAPriceBelowFairValueGivesANegativeAmount(): void {
		$record = $this->acquisition(price: 800000);
		$calculation = RegisterSchema::schema(slug: 'Goodwill')['x-openregister-calculations']['goodwillAmount'];

		$this->assertSame(expected: -200000.0, actual: $this->evaluate(expression: $calculation['expr'], record: $record));
	}//end testAPriceBelowFairValueGivesANegativeAmount()

}//end class
