<?php

/**
 * Scenario tests for the bookkeeping-credit-control-dunning spec.
 *
 * Each test drives the shipped BIKStaffelCalculator (wired through the
 * register and the contract registrar) with the GIVEN of one spec scenario
 * and asserts its THEN. These scenarios are computations with no screen of
 * their own, so this suite is their proof instead of a Playwright test.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Scenario
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/bookkeeping-credit-control-dunning/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Scenario;

use DateTimeImmutable;
use OCA\Shillinq\Service\BIKStaffelCalculator;
use OCA\Shillinq\Service\Dunning\ConsumerCostHold;
use OCA\Shillinq\Service\Dunning\CostHoldRequest;
use OCA\Shillinq\Service\InterestAccrualRequest;
use PHPUnit\Framework\TestCase;

/**
 * One test per credit-control scenario that the staffel and interest calculator decide.
 */
final class BookkeepingCreditControlDunningScenariosTest extends TestCase {

	/**
	 * Accrue interest for one party over a window.
	 *
	 * @param string $party     B2B or B2C.
	 * @param float  $principal Principal in EUR.
	 * @param string $from      First accrual day.
	 * @param string $to        Calculation day.
	 *
	 * @return array<string,mixed>
	 */
	private function rente(string $party, float $principal, string $from, string $to): array {
		return (new BIKStaffelCalculator())->rente(
			request: new InterestAccrualRequest(
				partyType: $party,
				principal: $principal,
				effectiveDate: new DateTimeImmutable($from),
				calculatedOn: new DateTimeImmutable($to)
			)
		);
	}//end rente()

	/**
	 * Scenario: Statutory maximum 6.775 caps incassokosten on large claims.
	 *
	 * @return void
	 */
	public function testStatutoryMaximumCapsIncassokostenOnLargeClaims(): void {
		$calculator = new BIKStaffelCalculator();

		$large = $calculator->staffel(principal: 2000000.0);
		self::assertSame(11775.0, $large['total']);
		self::assertSame(6775.0, $large['applied']);

		$million = $calculator->staffel(principal: 1000000.0);
		self::assertSame(6775.0, $million['applied']);
	}//end testStatutoryMaximumCapsIncassokostenOnLargeClaims()

	/**
	 * Scenario: BTW-over-incassokosten added when creditor cannot offset VAT.
	 *
	 * @return void
	 */
	public function testBtwOverIncassokostenAddedWhenCreditorCannotOffsetVat(): void {
		$calculator = new BIKStaffelCalculator();

		$withVat = $calculator->staffel(principal: 8400.0, vatOffsettable: false);
		self::assertSame(795.0, $withVat['applied']);
		self::assertSame(166.95, $withVat['vatAmount']);
		self::assertSame(961.95, $withVat['appliedInclVat']);

		$default = $calculator->staffel(principal: 8400.0);
		self::assertSame(0.0, $default['vatAmount']);
	}//end testBtwOverIncassokostenAddedWhenCreditorCannotOffsetVat()

	/**
	 * Scenario: B2B incassokostenstaffel calculated correctly on 8.400.
	 *
	 * @return void
	 */
	public function testB2bIncassokostenstaffelOnEightThousandFourHundred(): void {
		$staffel = (new BIKStaffelCalculator())->staffel(principal: 8400.0);

		self::assertSame(375.0, $staffel['scale1_0_2500']);
		self::assertSame(250.0, $staffel['scale2_2500_5000']);
		self::assertSame(170.0, $staffel['scale3_5000_10000']);
		self::assertSame(795.0, $staffel['total']);
	}//end testB2bIncassokostenstaffelOnEightThousandFourHundred()

	/**
	 * Scenario: B2C rente splits across a statutory rate boundary.
	 *
	 * @return void
	 */
	public function testB2cRenteSplitsAcrossStatutoryRateBoundary(): void {
		$rente = $this->rente('B2C', 10000.0, '2025-12-17', '2026-01-16');

		self::assertCount(2, $rente['periods']);
		self::assertSame(15, $rente['periods'][0]['days']);
		self::assertSame(0.06, $rente['periods'][0]['rate']);
		self::assertSame(24.66, $rente['periods'][0]['amount']);
		self::assertSame(15, $rente['periods'][1]['days']);
		self::assertSame(0.04, $rente['periods'][1]['rate']);
		self::assertSame(16.44, $rente['periods'][1]['amount']);
		self::assertSame(41.10, $rente['amount']);
		self::assertSame(0.04, $rente['rate']);
	}//end testB2cRenteSplitsAcrossStatutoryRateBoundary()

	/**
	 * Scenario: B2B handelsrente calculated per art. 6:119a BW (10.15% per 1-1-2026).
	 *
	 * The type is stored as its English enum value (RenameDutchValueDecisions).
	 *
	 * @return void
	 */
	public function testB2bHandelsrenteIsTenPointOneFivePercentIn2026(): void {
		$rente = $this->rente('B2B', 8400.0, '2026-03-01', '2026-03-23');

		self::assertSame(22, $rente['days']);
		self::assertSame(51.39, $rente['amount']);
		self::assertSame(0.1015, $rente['rate']);
		self::assertSame('COMMERCIAL_INTEREST_B2_B_6_119_A_BW', $rente['type']);
	}//end testB2bHandelsrenteIsTenPointOneFivePercentIn2026()

	/**
	 * Scenario: B2C rente calculated per art. 6:119 BW (4% per 1-1-2026).
	 *
	 * @return void
	 */
	public function testB2cRenteIsFourPercentIn2026(): void {
		$rente = $this->rente('B2C', 820.0, '2026-03-01', '2026-04-01');

		self::assertSame(31, $rente['days']);
		self::assertSame(2.79, $rente['amount']);
		self::assertSame(0.04, $rente['rate']);
		self::assertSame('STATUTORY_INTEREST_B2_C_6_119_BW', $rente['type']);
	}//end testB2cRenteIsFourPercentIn2026()

	/**
	 * Scenario: Partial payment recalculates staffel on remaining saldo. EUR 8.400 owes EUR 795; after EUR 3.000 the
	 * remaining EUR 5.400 owes less, by the same statutory slabs (15% of the first 2.500, 10% of the next 2.500, 5% of
	 * the rest).
	 *
	 * @return void
	 */
	public function testPartialPaymentRecalculatesTheStaffelOnTheRemainingSaldo(): void {
		$calculator = new BIKStaffelCalculator();

		self::assertSame(795.0, $calculator->staffel(principal: 8400.0)['applied']);

		$remaining = $calculator->staffel(principal: 5400.0);
		self::assertSame(375.0, $remaining['scale1_0_2500']);
		self::assertSame(250.0, $remaining['scale2_2500_5000']);
		self::assertSame(20.0, $remaining['scale3_5000_10000']);
		self::assertSame(645.0, $remaining['applied']);
	}//end testPartialPaymentRecalculatesTheStaffelOnTheRemainingSaldo()

	/**
	 * Scenarios: B2C incassokostenstaffel NOT calculated before day 44 / blocked before the 14-day termijn expires.
	 *
	 * The controller maps this refusal to HTTP 422 B2C_GRACE_PERIOD
	 * (DunningControllerTest::testBikB2cInsideGracePeriodReturns422).
	 *
	 * @return void
	 */
	public function testB2cIncassokostenstaffelIsBlockedBeforeDayFortyFour(): void {
		$calculator = new BIKStaffelCalculator();

		self::assertFalse($calculator->isCalculationPermitted(partyType: 'B2C', daysInArrears: 35));
		self::assertFalse($calculator->isCalculationPermitted(partyType: 'B2C', daysInArrears: 40));
		self::assertFalse($calculator->isCalculationPermitted(partyType: 'B2C', daysInArrears: 43));
		self::assertTrue($calculator->isCalculationPermitted(partyType: 'B2C', daysInArrears: 44));
		self::assertTrue($calculator->isCalculationPermitted(partyType: 'B2B', daysInArrears: 35));
	}//end testB2cIncassokostenstaffelIsBlockedBeforeDayFortyFour()

	/**
	 * Scenario: Costs are held back until the period has passed (letter delivered 10 days ago).
	 *
	 * @return void
	 */
	public function testCostsAreHeldBackUntilThePeriodHasPassed(): void {
		$costsAfter = static function (string $letterDeliveredOn): mixed {
			$request           = new CostHoldRequest();
			$request->params   = ['collectionCostAmount' => 181.5];
			$request->customer = ['legalName' => 'J. de Vries'];
			$request->stages   = [
				['nr' => 3, 'statutoryEffect' => ConsumerCostHold::LETTER_EFFECT],
				['nr' => 4, 'statutoryEffect' => null],
			];
			$request->runs     = [['stageNr' => 3, 'deliveryStatus' => 'DELIVERED', 'executedOn' => $letterDeliveredOn]];
			$request->now      = new DateTimeImmutable('2026-06-01T09:00:00+00:00');

			return (new ConsumerCostHold())->apply(request: $request)['collectionCostAmount'];
		};

		self::assertNull($costsAfter('2026-05-22T09:00:00+00:00'));
		self::assertSame(181.5, $costsAfter('2026-05-17T09:00:00+00:00'));
	}//end testCostsAreHeldBackUntilThePeriodHasPassed()
}//end class
