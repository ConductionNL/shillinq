<?php

/**
 * A portal order's lines are priced from the catalogue, never from the request.
 *
 * @category Tests
 * @package  OCA\Shillinq\Tests\Unit\Portal
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/portal-sales-order/specs/portal-sales-order/spec.md#requirement-a-client-administrators-portal-order-is-stored-as-a-requested-sales-order-req-pso-001
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Portal;

use OCA\Shillinq\Portal\PortalOrderPricing;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\Shillinq\Portal\PortalOrderPricing::class)]
final class PortalOrderPricingTest extends TestCase {

	private const STORAGE = 'b6f1c2d0-0000-4000-8000-000000000001';

	private const LICENCE = 'b6f1c2d0-0000-4000-8000-000000000002';

	/**
	 * The catalogue the tests price from.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private static function catalogue(): array {
		return [
			['id' => self::STORAGE, 'name' => 'Opslag per TB', 'monthlyCents' => 4000, 'yearlyCents' => 44000],
			['id' => self::LICENCE, 'name' => 'Licentie', 'monthlyCents' => 750],
		];
	}//end catalogue()

	/**
	 * Two extra TB are one line of 2 at € 40, and a monthly sum of € 80.
	 *
	 * @return void
	 */
	public function testMoreStorageIsOneLinePricedFromTheCatalogue(): void {
		$priced = (new PortalOrderPricing())->price(requestLines: [['product' => self::STORAGE, 'quantity' => 2]], catalogue: self::catalogue());

		$this->assertSame(expected: 8000, actual: $priced['monthlyCents']);
		$this->assertCount(expectedCount: 1, haystack: $priced['lines']);
		$this->assertSame(
			expected: ['lineNumber' => 1, 'productReference' => self::STORAGE, 'description' => 'Opslag per TB', 'orderedQuantity' => 2],
			actual: array_diff_key($priced['lines'][0], ['unitPrice' => true])
		);
		$this->assertEqualsWithDelta(expected: 40.0, actual: $priced['lines'][0]['unitPrice'], delta: 0.0001);
	}//end testMoreStorageIsOneLinePricedFromTheCatalogue()

	/**
	 * A unit price in the request is ignored.
	 *
	 * @return void
	 */
	public function testAPriceInTheRequestIsIgnored(): void {
		$priced = (new PortalOrderPricing())->price(
			requestLines: [['product' => self::STORAGE, 'quantity' => 1, 'unitPrice' => 1, 'monthlyCents' => 100]],
			catalogue: self::catalogue()
		);

		$this->assertEqualsWithDelta(expected: 40.0, actual: $priced['lines'][0]['unitPrice'], delta: 0.0001);
		$this->assertSame(expected: 4000, actual: $priced['monthlyCents']);
	}//end testAPriceInTheRequestIsIgnored()

	/**
	 * A yearly term takes the yearly price; the monthly sum stays monthly.
	 *
	 * @return void
	 */
	public function testAYearlyTermTakesTheYearlyPrice(): void {
		$priced = (new PortalOrderPricing())->price(
			requestLines: [['product' => self::STORAGE, 'quantity' => 1]],
			catalogue: self::catalogue(),
			term: PortalOrderPricing::TERM_YEARLY
		);

		$this->assertEqualsWithDelta(expected: 440.0, actual: $priced['lines'][0]['unitPrice'], delta: 0.0001);
		$this->assertSame(expected: 4000, actual: $priced['monthlyCents']);
	}//end testAYearlyTermTakesTheYearlyPrice()

	/**
	 * Several lines are numbered in order and summed.
	 *
	 * @return void
	 */
	public function testLinesAreNumberedAndSummed(): void {
		$priced = (new PortalOrderPricing())->price(
			requestLines: [['product' => self::STORAGE, 'quantity' => 2], ['product' => self::LICENCE, 'quantity' => 4]],
			catalogue: self::catalogue()
		);

		$this->assertSame(expected: [1, 2], actual: array_column(array: $priced['lines'], column_key: 'lineNumber'));
		$this->assertSame(expected: 8000 + 3000, actual: $priced['monthlyCents']);
	}//end testLinesAreNumberedAndSummed()

	/**
	 * Orders that are refused as a whole.
	 *
	 * @return array<string, array{0: array<int, mixed>, 1: string}>
	 */
	public static function refusedOrders(): array {
		return [
			'unknown product'               => [[['product' => 'not-sold', 'quantity' => 1]], 'monthly'],
			'one good and one unknown line' => [[['product' => self::STORAGE, 'quantity' => 1], ['product' => 'not-sold', 'quantity' => 1]], 'monthly'],
			'zero quantity'                 => [[['product' => self::STORAGE, 'quantity' => 0]], 'monthly'],
			'text quantity'                 => [[['product' => self::STORAGE, 'quantity' => '2']], 'monthly'],
			'no lines'                      => [[], 'monthly'],
			'line is not an object'         => [['storage'], 'monthly'],
			'yearly without a yearly price' => [[['product' => self::LICENCE, 'quantity' => 1]], 'yearly'],
			'unknown term'                  => [[['product' => self::STORAGE, 'quantity' => 1]], 'weekly'],
		];
	}//end refusedOrders()

	/**
	 * A refused line refuses the whole order.
	 *
	 * @param array<int, mixed> $lines The requested lines.
	 * @param string            $term  The term.
	 *
	 * @return void
	 */
	#[DataProvider('refusedOrders')]
	public function testARefusedLineRefusesTheOrder(array $lines, string $term): void {
		$this->assertNull(actual: (new PortalOrderPricing())->price(requestLines: $lines, catalogue: self::catalogue(), term: $term));
	}//end testARefusedLineRefusesTheOrder()
}//end class
