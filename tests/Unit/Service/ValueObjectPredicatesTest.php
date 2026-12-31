<?php

/**
 * Unit tests for the small predicates on four value objects.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/inventory-valuation-fifo-avg/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Service;

use DateTimeImmutable;
use OCA\Shillinq\Service\DeliveryIssueLine;
use OCA\Shillinq\Service\FeeCalculation;
use OCA\Shillinq\Service\FifoIssueAllocation;
use OCA\Shillinq\Service\InterestAccrualRequest;
use PHPUnit\Framework\TestCase;

/**
 * Tests for FifoIssueAllocation::isShort, DeliveryIssueLine::isShippable,
 * InterestAccrualRequest::isConsumer and FeeCalculation::isRefund.
 */
class ValueObjectPredicatesTest extends TestCase {

	/**
	 * An allocation is short only when the lots hold less than the outbound quantity.
	 *
	 * @return void
	 */
	public function testAnAllocationIsShortWhenTheLotsHoldLess(): void {
		$short = new FifoIssueAllocation(outboundQty: 10.0);
		$short->allocate([['quantity' => 4, 'unitCost' => 2.0, 'postedAt' => '2026-01-01'], ['quantity' => 5, 'unitCost' => 3.0, 'postedAt' => '2026-02-01']]);
		$this->assertTrue($short->isShort(), '9 available for 10');

		$exact = new FifoIssueAllocation(outboundQty: 9.0);
		$exact->allocate([['quantity' => 4, 'unitCost' => 2.0, 'postedAt' => '2026-01-01'], ['quantity' => 5, 'unitCost' => 3.0, 'postedAt' => '2026-02-01']]);
		$this->assertFalse($exact->isShort(), 'exactly enough is not short');

		$none = new FifoIssueAllocation(outboundQty: 1.0);
		$none->allocate([]);
		$this->assertTrue($none->isShort(), 'no lots at all');
	}//end testAnAllocationIsShortWhenTheLotsHoldLess()

	/**
	 * A delivery line ships only with a sku and a positive quantity.
	 *
	 * @return void
	 */
	public function testADeliveryLineShipsOnlyWithSkuAndPositiveQuantity(): void {
		$this->assertTrue((new DeliveryIssueLine(index: 0, line: ['productReference' => ' SKU-1 ', 'quantityShipped' => 2]))->isShippable());
		$this->assertFalse((new DeliveryIssueLine(index: 1, line: ['productReference' => 'SKU-1', 'quantityShipped' => 0]))->isShippable(), 'zero quantity');
		$this->assertFalse((new DeliveryIssueLine(index: 2, line: ['productReference' => 'SKU-1', 'quantityShipped' => -1]))->isShippable(), 'negative quantity');
		$this->assertFalse((new DeliveryIssueLine(index: 3, line: ['productReference' => '   ', 'quantityShipped' => 2]))->isShippable(), 'blank sku');
		$this->assertFalse((new DeliveryIssueLine(index: 4, line: ['quantityShipped' => 2]))->isShippable(), 'no sku');
		$this->assertFalse((new DeliveryIssueLine(index: 5, line: 'not a line'))->isShippable(), 'not an array');
	}//end testADeliveryLineShipsOnlyWithSkuAndPositiveQuantity()

	/**
	 * Only a B2C party gets the consumer rate.
	 *
	 * @return void
	 */
	public function testOnlyB2cIsAConsumer(): void {
		$date = new DateTimeImmutable('2026-06-01');
		$this->assertTrue((new InterestAccrualRequest(partyType: 'B2C', principal: 100.0, effectiveDate: $date, calculatedOn: $date))->isConsumer());
		$this->assertFalse((new InterestAccrualRequest(partyType: 'B2B', principal: 100.0, effectiveDate: $date, calculatedOn: $date))->isConsumer());
		$this->assertFalse((new InterestAccrualRequest(partyType: 'b2c', principal: 100.0, effectiveDate: $date, calculatedOn: $date))->isConsumer(), 'the party type is exact');
	}//end testOnlyB2cIsAConsumer()

	/**
	 * Only the refund percentage calculation is a refund rule.
	 *
	 * @return void
	 */
	public function testOnlyTheRefundPercentageIsARefund(): void {
		$fees = new FeeCalculation();
		$this->assertTrue($fees->isRefund(['calculation' => 'refund_percentage']));
		$this->assertFalse($fees->isRefund(['calculation' => 'percentage']));
		$this->assertFalse($fees->isRefund([]));
	}//end testOnlyTheRefundPercentageIsARefund()
}//end class
