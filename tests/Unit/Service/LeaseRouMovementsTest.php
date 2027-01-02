<?php

/**
 * Unit tests for LeaseRouMovements and the RoU figures of LeaseDisclosureService.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/bookkeeping-lease-disclosures/spec.md
 *
 * SPDX-FileCopyrightText: 2027 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Service;

use OCA\Shillinq\Service\LeaseAmortizationCalculator;
use OCA\Shillinq\Service\LeaseDisclosureService;
use OCA\Shillinq\Service\LeaseRouMovements;
use OCA\Shillinq\Tests\Unit\Service\Support\DuckObjectServiceAdapter;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * The RoU added and disposed of in a fiscal period (REQ-LD-001, IFRS 16.53(h)).
 *
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 */
#[CoversClass(LeaseRouMovements::class)]
#[UsesClass(LeaseAmortizationCalculator::class)]
#[UsesClass(LeaseDisclosureService::class)]
#[UsesClass(\OCA\Shillinq\Support\Cents::class)]
final class LeaseRouMovementsTest extends TestCase {

	/**
	 * A capitalised lease of 12 monthly payments of 1,000.
	 *
	 * @param array<string,mixed> $overrides Fields to replace.
	 *
	 * @return array<string,mixed>
	 */
	private function lease(array $overrides = []): array {
		return array_merge(
			[
				'assetClass' => 'vehicle',
				'status' => 'active',
				'classification' => 'IFRS16-capitalised',
				'commencementDate' => '2024-03-01',
				'nonCancellableTermMonths' => 12,
				'paymentFrequency' => 'monthly',
				'paymentTiming' => 'in-arrears',
				'basePaymentAmount' => 1000.0,
				'ibrPercent' => 4.0,
				'extensionOptions' => [],
			],
			$overrides
		);
	}//end lease()

	/**
	 * Overrides for a 24-month lease from 2023-03-01 that was terminated on a date.
	 *
	 * @param string $date The termination date.
	 *
	 * @return array<string,mixed>
	 */
	private function terminatedOn(string $date): array {
		return ['commencementDate' => '2023-03-01', 'nonCancellableTermMonths' => 24, 'status' => 'terminated', 'terminationDate' => $date];
	}//end terminatedOn()

	/**
	 * The opening RoU asset of a lease.
	 *
	 * @param array<string,mixed> $lease The lease.
	 *
	 * @return float
	 */
	private function openingRou(array $lease): float {
		return (new LeaseAmortizationCalculator())->openingBalances(lease: $lease)['rouAsset'];
	}//end openingRou()

	/**
	 * The movements service over the real calculator.
	 *
	 * @return LeaseRouMovements
	 */
	private function movements(): LeaseRouMovements {
		return new LeaseRouMovements(calculator: new LeaseAmortizationCalculator());
	}//end movements()

	/**
	 * Leases that commenced in the year are added at their opening RoU; others are not.
	 *
	 * @return void
	 */
	public function testAdditionsAreTheOpeningRouOfLeasesCommencedInThePeriod(): void {
		$in = $this->lease();
		$before = $this->lease(['commencementDate' => '2023-03-01']);
		$after = $this->lease(['commencementDate' => '2025-01-01']);

		$result = $this->movements()->forPeriod(leases: [$in, $before, $after], fiscalPeriod: '2024');

		self::assertGreaterThan(0.0, $this->openingRou($in));
		self::assertSame($this->openingRou($in), $result['additions']);
		self::assertSame(0.0, $result['disposals']);
	}//end testAdditionsAreTheOpeningRouOfLeasesCommencedInThePeriod()

	/**
	 * A lease terminated in the year is disposed of at its carrying amount; a
	 * termination in another year, or a lease that is still active, is not.
	 *
	 * @return void
	 */
	public function testDisposalsAreTheCarryingAmountOfLeasesTerminatedInThePeriod(): void {
		$calculator = new LeaseAmortizationCalculator();
		$terminated = $this->lease($this->terminatedOn('2024-03-01'));
		$outside = $this->lease($this->terminatedOn('2025-03-01'));
		$stillActive = $this->lease(['commencementDate' => '2023-03-01', 'terminationDate' => '2024-03-01']);

		$rows = $calculator->buildSchedule(lease: $terminated);
		$result = $this->movements()->forPeriod(leases: [$terminated, $outside, $stillActive], fiscalPeriod: '2024');

		self::assertGreaterThan(0.0, $rows[11]['closingRouAsset']);
		self::assertLessThan($rows[0]['openingRouAsset'], $rows[11]['closingRouAsset']);
		self::assertSame($rows[11]['closingRouAsset'], $result['disposals']);
		self::assertSame(0.0, $result['additions']);
	}//end testDisposalsAreTheCarryingAmountOfLeasesTerminatedInThePeriod()

	/**
	 * A lease terminated on its commencement day is disposed of at its opening RoU.
	 *
	 * @return void
	 */
	public function testTerminationBeforeTheFirstPeriodDisposesTheOpeningRou(): void {
		$lease = $this->lease(['status' => 'terminated', 'terminationDate' => '2024-03-01']);

		$result = $this->movements()->forPeriod(leases: [$lease], fiscalPeriod: '2024');

		self::assertSame($this->openingRou($lease), $result['disposals']);
		self::assertSame($this->openingRou($lease), $result['additions']);
	}//end testTerminationBeforeTheFirstPeriodDisposesTheOpeningRou()

	/**
	 * A date-range label bounds the period, and a label that reads as neither a
	 * year nor a range gives no movements.
	 *
	 * @return void
	 */
	public function testPeriodLabelsAreReadAsYearOrRange(): void {
		$lease = $this->lease();
		$movements = $this->movements();

		self::assertSame(['from' => '2024-01-01', 'to' => '2024-12-31'], $movements->periodBounds(fiscalPeriod: '2024'));
		self::assertSame(['from' => '2024-04-01', 'to' => '2024-06-30'], $movements->periodBounds(fiscalPeriod: '2024-04-01 to 2024-06-30'));
		self::assertNull($movements->periodBounds(fiscalPeriod: 'Q2'));
		self::assertSame(0.0, $movements->forPeriod(leases: [$lease], fiscalPeriod: '2024-04-01 to 2024-06-30')['additions']);
		self::assertSame($this->openingRou($lease), $movements->forPeriod(leases: [$lease], fiscalPeriod: '2024-03-01 to 2024-03-31')['additions']);
		self::assertSame(0.0, $movements->forPeriod(leases: [$lease], fiscalPeriod: 'Q2')['additions']);
	}//end testPeriodLabelsAreReadAsYearOrRange()

	/**
	 * The disclosure reports both figures, and a terminated lease adds no closing RoU.
	 *
	 * @return void
	 */
	public function testTheDisclosureReportsAdditionsAndDisposals(): void {
		$added = $this->lease();
		$gone = $this->lease($this->terminatedOn('2024-03-01'));
		$service = new LeaseDisclosureService(
			appConfig: $this->createMock(IAppConfig::class),
			calculator: new LeaseAmortizationCalculator(),
			logger: $this->createMock(LoggerInterface::class),
			objectService: new DuckObjectServiceAdapter(new \stdClass()),
		);

		$table = $service->aggregateFromLeases(leases: [$added, $gone], fiscalPeriod: '2024');
		$live = $service->aggregateFromLeases(leases: [$added]);

		self::assertSame($this->openingRou($added), $table['totalRouAdditionsInPeriod']);
		self::assertGreaterThan(0.0, $table['totalRouDisposalsInPeriod']);
		self::assertSame($live['totalRouAssetByClass'], $table['totalRouAssetByClass']);
		self::assertSame(0.0, $live['totalRouAdditionsInPeriod']);
		self::assertSame(0.0, $live['totalRouDisposalsInPeriod']);
	}//end testTheDisclosureReportsAdditionsAndDisposals()
}//end class
