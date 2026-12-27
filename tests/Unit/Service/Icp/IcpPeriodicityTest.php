<?php

/**
 * Tests for IcpPeriodicity: the switch to monthly ICP filing and the offer to go back (REQ-ICP-002).
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Service\Icp
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/bookkeeping-icp-opgaaf/spec.md#REQ-ICP-002
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Service\Icp;

use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\Shillinq\Service\Icp\IcpPeriodicity;
use OCA\Shillinq\Tests\Unit\Service\Support\DuckObjectServiceAdapter;
use PHPUnit\Framework\TestCase;

/**
 * REQ-ICP-002 scenarios at the decision and storage level.
 */
class IcpPeriodicityTest extends TestCase {

	/**
	 * The in-memory store behind the adapter.
	 *
	 * @var object
	 */
	private object $store;

	/**
	 * A periodicity reader over a store holding the given switches.
	 *
	 * @param list<array<string,mixed>> $switches PeriodicitySwitch rows.
	 *
	 * @return IcpPeriodicity
	 */
	private function periodicity(array $switches = []): IcpPeriodicity {
		$this->store = new class($switches) {

			/**
			 * Saved objects by schema.
			 *
			 * @var array<string,list<array<string,mixed>>>
			 */
			public array $saved = [];

			/**
			 * @param list<array<string,mixed>> $switches PeriodicitySwitch rows.
			 */
			public function __construct(private array $switches) {
			}//end __construct()

			public function setRegister(string $register): static {
				return $this;
			}//end setRegister()

			public function setSchema(string $schema): static {
				return $this;
			}//end setSchema()

			/**
			 * @param array<string,mixed> $params The filters.
			 *
			 * @return list<array<string,mixed>>
			 */
			public function findAll(array $params = []): array {
				$filters = ($params['filters'] ?? []);
				return array_values(
					array_filter(
						$this->switches,
						static function (array $row) use ($filters): bool {
							foreach ($filters as $key => $value) {
								if (($row[$key] ?? null) !== $value) {
									return false;
								}
							}

							return true;
						}
					)
				);
			}//end findAll()

			/**
			 * @param array<string,mixed> $object  The object.
			 * @param ObjectSaveOptions   $options Where it goes.
			 *
			 * @return array<string,mixed>
			 */
			public function saveObject(array $object, ObjectSaveOptions $options = new ObjectSaveOptions(), bool $_rbac = true, bool $_multitenancy = true): array {
				$this->saved[(string)$options->target->schema][] = $object;
				if ($options->uuid !== null) {
					$this->switches = array_values(array_filter($this->switches, static fn (array $row): bool => ($row['id'] ?? null) !== $options->uuid));
				}

				$this->switches[] = $object;
				return $object;
			}//end saveObject()
		};

		return new IcpPeriodicity(objectService: new DuckObjectServiceAdapter($this->store), register: 'shillinq');
	}//end periodicity()

	/**
	 * A goods supply.
	 *
	 * @param string $date   Supply date.
	 * @param float  $amount Amount excluding VAT.
	 * @param string $type   Supply type.
	 *
	 * @return array<string,mixed>
	 */
	private function supply(string $date, float $amount, string $type = 'L'): array {
		return ['administrationId' => 'adm-1', 'supplyDate' => $date, 'supplyType' => $type, 'amountExclVat' => $amount, 'buyerVatId' => 'BE0123456789'];
	}//end supply()

	/**
	 * Q1 2026 at EUR 49,800 in goods, then EUR 300 to a Belgian buyer on 28 March.
	 *
	 * @return list<array<string,mixed>>
	 */
	private function q1Breach(): array {
		return [
			$this->supply('2026-01-15', 30000.0),
			$this->supply('2026-03-28', 300.0),
			$this->supply('2026-02-10', 19800.0, 'T'),
			$this->supply('2026-03-01', 90000.0, 'S'),
		];
	}//end q1Breach()

	/**
	 * Scenario: Threshold breached mid-Q1 2026 stores an active switch effective 1 April.
	 *
	 * @return void
	 */
	public function testABreachStoresAnActiveSwitchToMonthlyFromTheNextMonth(): void {
		$switch = $this->periodicity()->recordBreach(administrationId: 'adm-1', quarter: '2026-Q1', quarterSupplies: $this->q1Breach());

		self::assertSame(
			[
				'administrationId' => 'adm-1',
				'switchFrom' => 'quarterly',
				'switchTo' => 'monthly',
				'triggerDate' => '2026-03-28',
				'triggerAmount' => 50100.0,
				'triggerQuarter' => '2026-Q1',
				'effectiveDate' => '2026-04-01',
				'status' => 'active',
			],
			$switch
		);
		self::assertSame([$switch], $this->store->saved['PeriodicitySwitch']);
	}//end testABreachStoresAnActiveSwitchToMonthlyFromTheNextMonth()

	/**
	 * Services (S) never count, and exactly EUR 50,000 is not a breach.
	 *
	 * @return void
	 */
	public function testExactlyTheThresholdOrServicesOnlyIsNoBreach(): void {
		$periodicity = $this->periodicity();

		self::assertNull($periodicity->breachPoint(quarterSupplies: [$this->supply('2026-01-02', 50000.0), $this->supply('2026-01-03', 80000.0, 'S')]));
		self::assertNull($periodicity->recordBreach(administrationId: 'adm-1', quarter: '2026-Q1', quarterSupplies: [$this->supply('2026-01-02', 50000.0)]));
		self::assertSame([], $this->store->saved);
	}//end testExactlyTheThresholdOrServicesOnlyIsNoBreach()

	/**
	 * A second check after the breach keeps the stored switch and stores nothing new.
	 *
	 * @return void
	 */
	public function testASecondCheckKeepsTheExistingSwitch(): void {
		$periodicity = $this->periodicity();
		$first = $periodicity->recordBreach(administrationId: 'adm-1', quarter: '2026-Q1', quarterSupplies: $this->q1Breach());
		$again = $periodicity->recordBreach(administrationId: 'adm-1', quarter: '2026-Q2', quarterSupplies: [$this->supply('2026-04-02', 60000.0)]);

		self::assertSame($first, $again);
		self::assertCount(1, $this->store->saved['PeriodicitySwitch']);
	}//end testASecondCheckKeepsTheExistingSwitch()

	/**
	 * The effective date is the first of the next month, also across a year end.
	 *
	 * @return void
	 */
	public function testTheEffectiveDateIsTheFirstOfTheNextMonth(): void {
		$periodicity = $this->periodicity();

		self::assertSame('2026-04-01', $periodicity->effectiveDate(triggerDate: '2026-03-28'));
		self::assertSame('2027-01-01', $periodicity->effectiveDate(triggerDate: '2026-12-31'));
		self::assertSame('2026-03-01', $periodicity->effectiveDate(triggerDate: '2026-02-01'));
	}//end testTheEffectiveDateIsTheFirstOfTheNextMonth()

	/**
	 * Scenario: monthly filing is in force from the effective date, quarterly before it.
	 *
	 * @return void
	 */
	public function testMonthlyIsInForceFromTheEffectiveDate(): void {
		$periodicity = $this->periodicity();
		$periodicity->recordBreach(administrationId: 'adm-1', quarter: '2026-Q1', quarterSupplies: $this->q1Breach());

		self::assertSame('quarterly', $periodicity->periodicityOn(administrationId: 'adm-1', date: '2026-03-31'));
		self::assertSame('monthly', $periodicity->periodicityOn(administrationId: 'adm-1', date: '2026-04-01'));
		self::assertSame('quarterly', $periodicity->periodicityOn(administrationId: 'adm-2', date: '2026-04-01'));
	}//end testMonthlyIsInForceFromTheEffectiveDate()

	/**
	 * A reversed switch is not in force.
	 *
	 * @return void
	 */
	public function testAReversedSwitchIsNotInForce(): void {
		$reversed = ['administrationId' => 'adm-1', 'switchTo' => 'monthly', 'effectiveDate' => '2025-04-01', 'status' => 'reversed'];

		self::assertSame('quarterly', $this->periodicity(switches: [$reversed])->periodicityOn(administrationId: 'adm-1', date: '2026-02-01'));
	}//end testAReversedSwitchIsNotInForce()

	/**
	 * Scenario: Revert to quarterly is offered after four quarters below the threshold.
	 *
	 * @return void
	 */
	public function testRevertIsOfferedOnlyAfterFourQuietQuartersOfAMonthlyYear(): void {
		$monthly = ['administrationId' => 'adm-1', 'switchFrom' => 'quarterly', 'switchTo' => 'monthly', 'effectiveDate' => '2025-04-01', 'status' => 'active'];
		$periodicity = $this->periodicity(switches: [$monthly]);

		self::assertTrue($periodicity->revertOffered(administrationId: 'adm-1', year: 2026, previousBreaches: [false, false, false, false]));
		self::assertFalse($periodicity->revertOffered(administrationId: 'adm-1', year: 2026, previousBreaches: [false, true, false, false]));
		self::assertFalse($periodicity->revertOffered(administrationId: 'adm-1', year: 2026, previousBreaches: [false, false, false]));
		self::assertFalse($this->periodicity()->revertOffered(administrationId: 'adm-1', year: 2026, previousBreaches: [false, false, false, false]));
	}//end testRevertIsOfferedOnlyAfterFourQuietQuartersOfAMonthlyYear()
	/**
	 * Confirming the revert reverses the monthly switch and makes quarterly filing in force from 1 January.
	 *
	 * @return void
	 */
	public function testConfirmingTheRevertMakesQuarterlyInForceFromJanuary(): void {
		$monthly = ['id' => 'sw-1', 'administrationId' => 'adm-1', 'switchFrom' => 'quarterly', 'switchTo' => 'monthly', 'effectiveDate' => '2025-04-01', 'status' => 'active'];
		$periodicity = $this->periodicity(switches: [$monthly]);

		$quarterly = $periodicity->revertToQuarterly(administrationId: 'adm-1', year: 2026, reversedAt: '2026-01-02T09:00:00+00:00');

		self::assertSame(['administrationId' => 'adm-1', 'switchFrom' => 'monthly', 'switchTo' => 'quarterly', 'effectiveDate' => '2026-01-01', 'status' => 'active'], $quarterly);
		$reversed = $this->store->saved['PeriodicitySwitch'][0];
		self::assertSame('sw-1', $reversed['id']);
		self::assertSame('reversed', $reversed['status']);
		self::assertSame('2026-01-02T09:00:00+00:00', $reversed['reversedAt']);
		self::assertSame('Four quarters of 2025 below EUR 50,000 in goods supplies.', $reversed['reversalReason']);
		self::assertSame('quarterly', $periodicity->periodicityOn(administrationId: 'adm-1', date: '2026-01-01'));
		self::assertSame($quarterly, $periodicity->activeSwitch(administrationId: 'adm-1'));
	}//end testConfirmingTheRevertMakesQuarterlyInForceFromJanuary()

	/**
	 * After a revert, a new breach switches to monthly again.
	 *
	 * @return void
	 */
	public function testABreachAfterARevertSwitchesToMonthlyAgain(): void {
		$quarterly = ['administrationId' => 'adm-1', 'switchFrom' => 'monthly', 'switchTo' => 'quarterly', 'effectiveDate' => '2026-01-01', 'status' => 'active'];
		$switch = $this->periodicity(switches: [$quarterly])->recordBreach(administrationId: 'adm-1', quarter: '2026-Q1', quarterSupplies: $this->q1Breach());

		self::assertSame('monthly', $switch['switchTo']);
		self::assertSame('2026-04-01', $switch['effectiveDate']);
	}//end testABreachAfterARevertSwitchesToMonthlyAgain()
}//end class
