<?php

/**
 * Unit tests for ContractBillingPlan.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Service\Billing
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

namespace OCA\Shillinq\Tests\Unit\Service\Billing;

use DateTimeImmutable;
use OCA\Shillinq\Service\Billing\ContractBillingPlan;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The invoices of a signed contract and of the yearly run.
 */
#[CoversClass(\OCA\Shillinq\Service\Billing\ContractBillingPlan::class)]
final class ContractBillingPlanTest extends TestCase {

	/**
	 * Signed 15 March: the implementation once, and ten months of hosting.
	 *
	 * @return void
	 */
	public function testSignedInMarchBillsImplementationAndTenMonths(): void {
		$plan = ContractBillingPlan::atSigning(['signedAt' => '2026-03-15 14:00', 'valuePerInterval' => 100.0, 'oneOffValue' => 2500.0, 'quoteKind' => 'hosting'], [12, 1]);

		$this->assertCount(2, $plan);
		$this->assertSame(['kind' => 'oneOff', 'periodStart' => '2026-03-15', 'periodEnd' => '2026-03-15', 'months' => 0, 'amount' => 2500.0], $plan[0]);
		$this->assertSame(['kind' => 'restOfYear', 'periodStart' => '2026-03-01', 'periodEnd' => '2026-12-31', 'months' => 10, 'amount' => 1000.0], $plan[1]);
	}//end testSignedInMarchBillsImplementationAndTenMonths()

	/**
	 * Signed in December: December itself, and the next year at once (the yearly run has passed).
	 *
	 * @return void
	 */
	public function testSignedInDecemberBillsTheNextYearAtOnce(): void {
		$plan = ContractBillingPlan::atSigning(['signedAt' => '2026-12-10', 'valuePerInterval' => 100.0, 'oneOffValue' => 0.0, 'quoteKind' => 'hosting'], [12, 1]);

		$this->assertSame(['restOfYear', 'nextYear'], array_column($plan, 'kind'));
		$this->assertSame(1, $plan[0]['months']);
		$this->assertSame(100.0, $plan[0]['amount']);
		$this->assertSame(['kind' => 'nextYear', 'periodStart' => '2027-01-01', 'periodEnd' => '2027-12-31', 'months' => 12, 'amount' => 1200.0], $plan[1]);
	}//end testSignedInDecemberBillsTheNextYearAtOnce()

	/**
	 * Signed 30 November: two months now; the next year comes with the run on 1 December.
	 *
	 * @return void
	 */
	public function testSignedOnThirtiethNovemberLeavesTheNextYearToTheRun(): void {
		$plan = ContractBillingPlan::atSigning(['signedAt' => '2026-11-30', 'valuePerInterval' => 50.0, 'oneOffValue' => 0.0, 'quoteKind' => 'hosting'], [12, 1]);

		$this->assertSame(['restOfYear'], array_column($plan, 'kind'));
		$this->assertSame(2, $plan[0]['months']);
		$this->assertSame(100.0, $plan[0]['amount']);
		$this->assertTrue(ContractBillingPlan::isRunDay(new DateTimeImmutable('2026-12-01'), [12, 1]));
		$this->assertFalse(ContractBillingPlan::isRunDay(new DateTimeImmutable('2026-11-30'), [12, 1]));
	}//end testSignedOnThirtiethNovemberLeavesTheNextYearToTheRun()

	/**
	 * The billing day is configuration: with 15 November, a contract signed 20 November gets its next year at once.
	 *
	 * @return void
	 */
	public function testTheBillingDayIsConfiguration(): void {
		$config = $this->createMock(IAppConfig::class);
		$config->method('getValueString')->willReturn('11-15');
		$day = (new ContractBillingPlan($config))->billingDay();

		$this->assertSame([11, 15], $day);
		$plan = ContractBillingPlan::atSigning(['signedAt' => '2026-11-20', 'valuePerInterval' => 10.0, 'oneOffValue' => 0.0, 'quoteKind' => 'hosting'], $day);
		$this->assertSame(['restOfYear', 'nextYear'], array_column($plan, 'kind'));
		$this->assertSame([12, 1], ContractBillingPlan::parseDay('13-40'));
		$this->assertSame([12, 1], ContractBillingPlan::parseDay(''));
	}//end testTheBillingDayIsConfiguration()

	/**
	 * Hosting at EUR 0 with no setup fee: the plan still says which period it covers, at 0.
	 *
	 * @return void
	 */
	public function testFreeHostingPlansZeroAmounts(): void {
		$plan = ContractBillingPlan::atSigning(['signedAt' => '2026-03-15', 'valuePerInterval' => 0.0, 'oneOffValue' => 0.0, 'quoteKind' => 'hosting'], [12, 1]);

		$this->assertSame(['restOfYear'], array_column($plan, 'kind'));
		$this->assertSame(0.0, $plan[0]['amount']);
	}//end testFreeHostingPlansZeroAmounts()

	/**
	 * A build is one amount, once; a strip card once, valid 12 months.
	 *
	 * @return void
	 */
	public function testBuildAndStripCardAreBilledOnce(): void {
		$build = ContractBillingPlan::atSigning(['signedAt' => '2026-06-01', 'valuePerInterval' => 0.0, 'oneOffValue' => 12500.0, 'quoteKind' => 'build'], [12, 1]);
		$this->assertSame(['oneOff'], array_column($build, 'kind'));
		$this->assertSame(12500.0, $build[0]['amount']);

		$card = ContractBillingPlan::atSigning(['signedAt' => '2026-02-28', 'valuePerInterval' => 0.0, 'oneOffValue' => 3800.0, 'quoteKind' => 'stripCard'], [12, 1]);
		$this->assertSame(['oneOff'], array_column($card, 'kind'));
		$this->assertSame('2027-02-28', $card[0]['validUntil']);
	}//end testBuildAndStripCardAreBilledOnce()
}//end class
