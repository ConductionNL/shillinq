<?php

/**
 * Scenarios of invoice-from-time-and-expense that the billing model engine
 * decides: which lines each model drafts and what they add up to.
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
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Scenario;

use OCA\Shillinq\Service\BillingModelEngine;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * One test per billing-model scenario, over the real engine.
 */
#[CoversClass(\OCA\Shillinq\Service\BillingModelEngine::class)]
#[UsesClass(\OCA\Shillinq\Service\RetainerPeriod::class)]
// phpcs:disable CustomSniffs.Functions.NamedParameters
final class BillingModelLinesScenariosTest extends TestCase {

	/**
	 * An expense in the shape the generator resolves.
	 *
	 * @param string $id    Expense id.
	 * @param int    $cents Amount in cents.
	 *
	 * @return array<string,mixed>
	 */
	private static function expense(string $id, int $cents): array {
		return ['expenseId' => $id, 'description' => 'Expense ' . $id, 'costAmountCents' => $cents, 'vatRate' => 21.0];

	}//end expense()

	/**
	 * A resolved time entry.
	 *
	 * @param string $id   Entry id.
	 * @param string $type Resource type.
	 * @param float  $hrs  Hours.
	 * @param int    $rate Hourly rate in cents.
	 *
	 * @return array<string,mixed>
	 */
	private static function hours(string $id, string $type, float $hrs, int $rate): array {
		return [
			'timeEntryId' => $id,
			'resourceType' => $type,
			'hours' => $hrs,
			'rateCents' => $rate,
			'rateApplied' => ['rateCents' => $rate, 'currency' => 'EUR', 'rateCardVersion' => 'v1', 'effectiveDate' => '2026-05-21'],
		];

	}//end hours()

	/**
	 * A retainer configuration.
	 *
	 * @param int      $monthly   Monthly amount in cents.
	 * @param int|null $threshold Hours included.
	 * @param int|null $rate      Overage rate in cents.
	 *
	 * @return array<string,mixed>
	 */
	private static function retainer(int $monthly, ?int $threshold, ?int $rate): array {
		return [
			'label' => 'Retainer',
			'monthlyAmountCents' => $monthly,
			'overageHoursThreshold' => $threshold,
			'overageHourlyRateCents' => $rate,
			'effectiveDate' => '2026-05-01',
		];

	}//end retainer()

	/**
	 * The sum of a draft's line costs.
	 *
	 * @param array<int,array<string,mixed>> $lines The lines.
	 *
	 * @return int
	 */
	private static function total(array $lines): int {
		return array_sum(array_column($lines, 'costAmountCents'));

	}//end total()

	/**
	 * 40 senior hours at 150, 20 junior hours at 100 and 200 of expenses make 8,200, one line per rate and resource.
	 *
	 * @return void
	 */
	public function testMixedResourcesAreBilledPerResourceAndRate(): void {
		$lines = (new BillingModelEngine())->calculateTAndM(
			timeEntries: [
				self::hours('t-1', 'senior_consultant', 40.0, 15000),
				self::hours('t-2', 'junior_consultant', 20.0, 10000),
			],
			expenses: [self::expense('e-1', 20000)]
		);

		self::assertSame(820000, self::total($lines));
		self::assertSame(['time_entry', 'time_entry', 'expense'], array_column($lines, 'sourceType'));
		self::assertSame([600000, 200000, 20000], array_column($lines, 'costAmountCents'));
		self::assertSame([40.0, 20.0], [$lines[0]['billableUnits'], $lines[1]['billableUnits']]);

	}//end testMixedResourcesAreBilledPerResourceAndRate()

	/**
	 * A time entry line keeps the rate it was priced at, in cents, with the card version and date.
	 *
	 * @return void
	 */
	public function testATimeLineCarriesTheRateSnapshotAndTheUnits(): void {
		$lines = (new BillingModelEngine())->calculateTAndM(
			timeEntries: [self::hours('t-1', 'senior_consultant', 40.0, 15000)],
			expenses: []
		);

		self::assertCount(1, $lines);
		self::assertSame('time_entry', $lines[0]['sourceType']);
		self::assertSame(40.0, $lines[0]['billableUnits']);
		self::assertSame(600000, $lines[0]['costAmountCents']);
		self::assertSame(
			['rateCents' => 15000, 'currency' => 'EUR', 'rateCardVersion' => 'v1', 'effectiveDate' => '2026-05-21'],
			$lines[0]['rateApplied']
		);

	}//end testATimeLineCarriesTheRateSnapshotAndTheUnits()

	/**
	 * An expense of 150 becomes one unit of 15,000 cents with no rate.
	 *
	 * @return void
	 */
	public function testAnExpenseLineIsOneUnitWithoutARate(): void {
		$lines = (new BillingModelEngine())->calculateTAndM(timeEntries: [], expenses: [self::expense('e-1', 15000)]);

		self::assertCount(1, $lines);
		self::assertSame('expense', $lines[0]['sourceType']);
		self::assertSame(1.0, $lines[0]['billableUnits']);
		self::assertSame(15000, $lines[0]['costAmountCents']);
		self::assertNull($lines[0]['rateApplied']);

	}//end testAnExpenseLineIsOneUnitWithoutARate()

	/**
	 * The retainer charge is always the first line, with its month, even when no hours were logged.
	 *
	 * @return void
	 */
	public function testTheRetainerChargeLineIsMandatory(): void {
		$lines = (new BillingModelEngine())->calculateRetainer(
			retainer: self::retainer(300000, 30, 10000),
			retainerMonth: '2026-05',
			hoursLogged: 0.0
		);

		self::assertCount(1, $lines);
		self::assertSame('retainer_charge', $lines[0]['sourceType']);
		self::assertSame(1.0, $lines[0]['billableUnits']);
		self::assertSame(300000, $lines[0]['costAmountCents']);
		self::assertSame(['retainerMonth' => '2026-05'], $lines[0]['modelSpecificFields']);

	}//end testTheRetainerChargeLineIsMandatory()

	/**
	 * A fixed fee shows the fee and the expenses, never the 200 logged hours as lines.
	 *
	 * @return void
	 */
	public function testFixedFeeHidesTheTimeDetail(): void {
		$lines = (new BillingModelEngine())->calculateFixedFee(
			flatFeeCents: 5000000,
			description: 'Fixed-fee engagement',
			expenses: [self::expense('travel', 100000)],
			timeHourCount: 200
		);

		self::assertSame(['fixed_fee', 'expense'], array_column($lines, 'sourceType'));
		self::assertSame([5000000, 100000], array_column($lines, 'costAmountCents'));
		self::assertSame(5100000, self::total($lines));
		self::assertSame(['informationalHourCount' => 200], $lines[0]['modelSpecificFields']);

	}//end testFixedFeeHidesTheTimeDetail()

	/**
	 * A completed milestone bills its budget under its own name, with its completion date.
	 *
	 * @return void
	 */
	public function testAMilestoneBillsItsBudgetOnCompletion(): void {
		$lines = (new BillingModelEngine())->calculateMilestone(
			milestone: [
				'milestoneId' => 'm-1',
				'milestoneName' => 'Design Phase',
				'milestoneCompletedAt' => '2026-05-20',
				'milestoneBudgetCents' => 2500000,
			]
		);

		self::assertCount(1, $lines);
		self::assertSame('Design Phase', $lines[0]['description']);
		self::assertSame(2500000, self::total($lines));
		self::assertSame('m-1', $lines[0]['modelSpecificFields']['milestoneId']);
		self::assertSame('2026-05-20', $lines[0]['modelSpecificFields']['milestoneCompletedAt']);

	}//end testAMilestoneBillsItsBudgetOnCompletion()

	/**
	 * 3,000 retainer plus 20 overage hours at 100 plus 500 of expenses make 5,500.
	 *
	 * @return void
	 */
	public function testARetainerBillsTheOverageOverTheThreshold(): void {
		$lines = (new BillingModelEngine())->calculateRetainer(
			retainer: self::retainer(300000, 30, 10000),
			retainerMonth: '2026-05',
			hoursLogged: 50.0,
			expenses: [self::expense('e-1', 50000)]
		);

		self::assertSame(['retainer_charge', 'time_entry', 'expense'], array_column($lines, 'sourceType'));
		self::assertSame([300000, 200000, 50000], array_column($lines, 'costAmountCents'));
		self::assertSame(20.0, $lines[1]['billableUnits']);
		self::assertSame(550000, self::total($lines));

	}//end testARetainerBillsTheOverageOverTheThreshold()

	/**
	 * A mixed invoice adds the setup fee to retainer, overage and expenses: 2,000 + 1,000 + 2,400 + 300 = 5,700.
	 *
	 * @return void
	 */
	public function testAMixedInvoiceAddsTheSetupFee(): void {
		$lines = (new BillingModelEngine())->calculateMixed(
			retainer: self::retainer(200000, 40, 12000),
			usage: ['month' => '2026-05', 'hours' => 60.0],
			setupFee: ['cents' => 100000, 'description' => 'Setup fee'],
			expenses: [self::expense('e-1', 30000)]
		);

		self::assertSame(['retainer_charge', 'time_entry', 'fixed_fee', 'expense'], array_column($lines, 'sourceType'));
		self::assertSame([200000, 240000, 100000, 30000], array_column($lines, 'costAmountCents'));
		self::assertSame([1, 2, 3, 4], array_column($lines, 'lineNumber'));
		self::assertSame(570000, self::total($lines));

	}//end testAMixedInvoiceAddsTheSetupFee()
}//end class
