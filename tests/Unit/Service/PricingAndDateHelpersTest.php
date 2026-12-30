<?php

/**
 * PricingAndDateHelpersTest — unit cost pricing, report date ranges, move dates, counter sales and tax-relevant accounts.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/bookkeeping-market-government-separation/spec.md#req-wmo-002
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Service;

use OCA\Shillinq\Service\Payout\CounterSaleSettlement;
use OCA\Shillinq\Service\Relation\RelationReportQuery;
use OCA\Shillinq\Service\StockMoveReplay;
use OCA\Shillinq\Service\TaxReportCalculator;
use OCA\Shillinq\Service\UnitCostPricing;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * Covers UnitCostPricing::coversCostPrice, RelationReportQuery::inRange, StockMoveReplay::postedAtOf,
 * CounterSaleSettlement::isDraftSale and TaxReportCalculator::isTaxRelevant.
 */
final class PricingAndDateHelpersTest extends TestCase {

	public function testTheAppliedRateCoversTheCostPriceWhenItIsAtLeastTheCostPrice(): void {
		$this->assertTrue((new UnitCostPricing(['soldUnits' => 10, 'appliedRate' => 55.0], 50.0))->coversCostPrice());
		$this->assertTrue((new UnitCostPricing(['soldUnits' => 10, 'appliedRate' => 50.0], 50.0))->coversCostPrice(), 'break-even covers the cost price');
		$this->assertFalse((new UnitCostPricing(['soldUnits' => 10, 'appliedRate' => 49.99], 50.0))->coversCostPrice());
	}

	public function testWithoutARateOrACostPriceNothingIsCovered(): void {
		$this->assertFalse((new UnitCostPricing(['soldUnits' => 10], 50.0))->coversCostPrice());
		$this->assertFalse((new UnitCostPricing(['soldUnits' => 10, 'appliedRate' => 60.0], null))->coversCostPrice());
	}

	public function testTheMarginIsRateLessCostAndItsPercentageIsOfTheCostPrice(): void {
		$fields = (new UnitCostPricing(['soldUnits' => 4, 'unitLabel' => 'hour', 'appliedRate' => 60.0], 50.0))->fields();

		$this->assertSame(10.0, $fields['margin']);
		$this->assertSame(20.0, $fields['marginPercentage']);
		$this->assertSame(4.0, $fields['soldUnits']);
		$this->assertSame('hour', $fields['unitLabel']);
	}

	public function testNoSoldUnitsIsNullAndAZeroCostPriceMakesThePercentageOfTheMargin(): void {
		$none = (new UnitCostPricing(['soldUnits' => 0, 'appliedRate' => 10.0], 0.0))->fields();

		$this->assertNull($none['soldUnits']);
		$this->assertSame(10.0, $none['margin']);
		$this->assertSame(1000.0, $none['marginPercentage'], 'a zero cost price divides by one, not by zero');
	}

	public function testADateIsInRangeOnItsFirstAndLastDayAndByItsDatePartOnly(): void {
		$query       = new RelationReportQuery('adm-1', []);
		$query->from = '2026-01-01';
		$query->to   = '2026-01-31';

		$this->assertTrue($query->inRange('2026-01-01'));
		$this->assertTrue($query->inRange('2026-01-31T23:59:59Z'));
		$this->assertFalse($query->inRange('2025-12-31'));
		$this->assertFalse($query->inRange('2026-02-01'));
		$this->assertFalse($query->inRange(''));
		$this->assertFalse($query->inRange(null));
	}

	public function testAMoveIsDatedByItsPostingThenItsDraftDate(): void {
		$replay = (new ReflectionClass(StockMoveReplay::class))->newInstanceWithoutConstructor();

		$this->assertSame('2026-03-01', $replay->postedAtOf(['postedAt' => '2026-03-01', 'draftedAt' => '2026-02-27']));
		$this->assertSame('2026-02-27', $replay->postedAtOf(['draftedAt' => '2026-02-27']));
		$this->assertSame('', $replay->postedAtOf([]));
	}

	public function testOnlyADraftCounterSaleIsOneToSettle(): void {
		$this->assertTrue(CounterSaleSettlement::isDraftSale(['counterSale' => true, 'lifecycleState' => 'draft']));
		$this->assertFalse(CounterSaleSettlement::isDraftSale(['counterSale' => true, 'lifecycleState' => 'issued']));
		$this->assertFalse(CounterSaleSettlement::isDraftSale(['counterSale' => false, 'lifecycleState' => 'draft']));
		$this->assertFalse(CounterSaleSettlement::isDraftSale(['counterSale' => 'true', 'lifecycleState' => 'draft']));
		$this->assertFalse(CounterSaleSettlement::isDraftSale([]));
	}

	public function testOnlyRevenueAndExpenseAccountsAreTaxRelevant(): void {
		$calculator = (new ReflectionClass(TaxReportCalculator::class))->newInstanceWithoutConstructor();

		$this->assertTrue($calculator->isTaxRelevant('revenue'));
		$this->assertTrue($calculator->isTaxRelevant('expenses'));
		$this->assertFalse($calculator->isTaxRelevant('assets'));
		$this->assertFalse($calculator->isTaxRelevant('liabilities'));
		$this->assertFalse($calculator->isTaxRelevant(''));
	}
}
