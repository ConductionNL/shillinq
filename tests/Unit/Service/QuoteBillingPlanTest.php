<?php

/**
 * QuoteBillingPlanTest — what a signed quote bills, by signing date and kind.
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
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Service;

use DateTimeImmutable;
use InvalidArgumentException;
use OCA\Shillinq\Service\QuoteBillingPlan;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Covers OCA\Shillinq\Service\QuoteBillingPlan.
 */
#[CoversClass(QuoteBillingPlan::class)]
final class QuoteBillingPlanTest extends TestCase {

	/**
	 * Hosting signed in March bills setup plus ten months.
	 *
	 * @return void
	 */
	public function testHostingSignedInMarchBillsTenMonths(): void {
		$result = (new QuoteBillingPlan())->plan(new DateTimeImmutable('2026-03-15'), [
			['kind' => 'one-off', 'description' => 'Setup', 'amountCents' => 50000],
			['kind' => 'monthly', 'description' => 'Hosting', 'amountCents' => 10000],
		]);
		self::assertCount(2, $result['charges']);
		self::assertSame(50000, $result['charges'][0]['amountCents']);
		self::assertSame(100000, $result['charges'][1]['amountCents']);
		self::assertSame(10, $result['charges'][1]['months']);
		self::assertSame('2026-12-01', $result['nextRunOn']);
	}//end testHostingSignedInMarchBillsTenMonths()

	/**
	 * Signed in December bills the last month and the whole next year now.
	 *
	 * @return void
	 */
	public function testSignedInDecemberBillsNextYearAtOnce(): void {
		$result = (new QuoteBillingPlan())->plan(new DateTimeImmutable('2026-12-10'), [
			['kind' => 'monthly', 'description' => 'Hosting', 'amountCents' => 10000],
		]);
		self::assertSame([10000, 120000], array_column($result['charges'], 'amountCents'));
		self::assertSame(2027, $result['charges'][1]['period']);
		self::assertSame('2027-12-01', $result['nextRunOn']);
	}//end testSignedInDecemberBillsNextYearAtOnce()

	/**
	 * Signed on 30 November bills two months and leaves next year to the run.
	 *
	 * @return void
	 */
	public function testSignedOn30NovemberLeavesNextYearToTheRun(): void {
		$result = (new QuoteBillingPlan())->plan(new DateTimeImmutable('2026-11-30'), [
			['kind' => 'monthly', 'description' => 'Hosting', 'amountCents' => 10000],
		]);
		self::assertSame([20000], array_column($result['charges'], 'amountCents'));
		self::assertSame('2026-12-01', $result['nextRunOn']);
	}//end testSignedOn30NovemberLeavesNextYearToTheRun()

	/**
	 * A hosting quote at zero per month and no setup fee bills nothing.
	 *
	 * @return void
	 */
	public function testZeroPriceHostingBillsNothing(): void {
		$result = (new QuoteBillingPlan())->plan(new DateTimeImmutable('2026-06-01'), [
			['kind' => 'one-off', 'description' => 'Setup', 'amountCents' => 0],
			['kind' => 'monthly', 'description' => 'Hosting', 'amountCents' => 0],
		]);
		self::assertSame([], $result['charges']);
	}//end testZeroPriceHostingBillsNothing()

	/**
	 * A build quote is one charge at signing, no recurring part.
	 *
	 * @return void
	 */
	public function testBuildQuoteIsBilledOnce(): void {
		$result = (new QuoteBillingPlan())->plan(new DateTimeImmutable('2026-05-02'), [
			['kind' => 'one-off', 'description' => 'Build', 'amountCents' => 1200000],
		]);
		self::assertCount(1, $result['charges']);
		self::assertSame('2026-05-02', $result['charges'][0]['billOn']);
	}//end testBuildQuoteIsBilledOnce()

	/**
	 * A strip card is billed at signing and valid twelve months.
	 *
	 * @return void
	 */
	public function testStripCardExpiresTwelveMonthsAfterSigning(): void {
		$result = (new QuoteBillingPlan())->plan(new DateTimeImmutable('2026-08-31'), [
			['kind' => 'hours', 'description' => '20 hours', 'amountCents' => 200000],
		]);
		self::assertSame('2026-08-31', $result['charges'][0]['billOn']);
		self::assertSame('2027-08-31', $result['charges'][0]['validUntil']);
	}//end testStripCardExpiresTwelveMonthsAfterSigning()

	/**
	 * The billing date is configuration.
	 *
	 * @return void
	 */
	public function testBillingDateIsConfigurable(): void {
		$plan = new QuoteBillingPlan(billingMonth: 10, billingDay: 15);
		self::assertSame('2026-10-15', $plan->nextRunOn(new DateTimeImmutable('2026-03-01')));
		self::assertSame('2027-10-15', $plan->nextRunOn(new DateTimeImmutable('2026-10-20')));
	}//end testBillingDateIsConfigurable()

	/**
	 * An unknown line kind is refused.
	 *
	 * @return void
	 */
	public function testUnknownKindIsRefused(): void {
		$this->expectException(InvalidArgumentException::class);
		(new QuoteBillingPlan())->plan(new DateTimeImmutable('2026-01-01'), [['kind' => 'x', 'description' => 'd', 'amountCents' => 1]]);
	}//end testUnknownKindIsRefused()
}//end class
