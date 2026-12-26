<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Standards\Support;

use OCA\Shillinq\Standards\Support\AmlBankingRules3;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Pins which helper and which arguments each AmlBankingRules3 predicate hands
 * its object to, through a probe class that records the helper calls.
 *
 * @covers \OCA\Shillinq\Standards\Support\AmlBankingRules3
 *
 * @spec openspec/specs/bookkeeping-rule-engine/spec.md
 */
final class AmlBankingRules3Test extends TestCase {

	/**
	 * Each predicate, the helper it delegates to and the arguments after the object.
	 *
	 * @return array<string, array{0: string, 1: string, 2: array<int, mixed>}>
	 */
	public static function delegations(): array {
		return [
			'ofac screening' => ['usOfacSanctionsScreening', 'ofacScreened', []],
			'cdd 15000' => ['euAmlrCddOccasional15000', 'cddRecordPerformedAt', [15000.0]],
			'ubo 25 percent' => ['euAmlrUbo25Percent', 'uboThresholdRecorded', [25.0]],
			'amlr retention' => ['euAmlrRecordKeeping5yr', 'retainsYearsFrom', ['recordedDate', 5]],
			'wwft cdd retention' => ['nlWwftCddRetention5yr', 'retainsYearsFrom', ['recordedDate', 5]],
			'gwg retention' => ['deGwgRecordRetention5yr', 'retainsYearsFrom', ['recordedDate', 5]],
			'fatf rec 11 retention' => ['fatfRec11RecordKeeping', 'retainsYearsFrom', ['recordedDate', 5]],
			'fatf rec 16 travel rule' => ['fatfRec16TravelRule', 'travelRuleComplete', []],
			'tfr travel rule' => ['euTfrTravelRule', 'travelRuleComplete', []],
			'escrow overdraw' => ['ledgerEscrowNoOverdraw', 'noClientOverdraw', []],
			'cash count' => ['ledgerCashCountKasadministratie', 'cashCountReconciled', []],
			'cash balance' => ['ledgerCashBalanceNonNegative', 'cashBalanceNonNegative', []],
			'z report' => ['ledgerDailyZReport', 'zReportReconciled', []],
			'bank reconciliation' => ['ledgerBankReconciliation', 'bankReconciled', []],
		];
	}//end delegations()

	/**
	 * A predicate hands the object and its documented arguments to one helper and returns the answer.
	 *
	 * @param string           $method    The predicate.
	 * @param string           $helper    The helper expected.
	 * @param array<int,mixed> $arguments The arguments expected after the object.
	 *
	 * @return void
	 */
	#[DataProvider('delegations')]
	public function testPredicateDelegatesWithItsArguments(string $method, string $helper, array $arguments): void {
		$object = ['marker' => $method];
		$predicate = new \ReflectionMethod(AmlBankingRules3Probe::class, $method);

		AmlBankingRules3Probe::$calls = [];
		AmlBankingRules3Probe::$answer = true;
		$this->assertTrue($predicate->invoke(null, $object));
		$this->assertSame([[$helper, $object, ...$arguments]], AmlBankingRules3Probe::$calls);

		AmlBankingRules3Probe::$answer = false;
		try {
			$this->assertFalse($predicate->invoke(null, $object), 'the helper answer is the verdict');
		} finally {
			AmlBankingRules3Probe::$answer = true;
		}
	}//end testPredicateDelegatesWithItsArguments()
}//end class

/**
 * Probe host of the trait: any helper the predicates call records the call and answers from a switch.
 */
final class AmlBankingRules3Probe {
	use AmlBankingRules3;

	/** @var array<int, array<int, mixed>> */
	public static array $calls = [];

	public static bool $answer = true;

	/**
	 * Record a helper call.
	 *
	 * @param string           $name      The helper.
	 * @param array<int,mixed> $arguments Its arguments.
	 *
	 * @return bool
	 */
	public static function __callStatic(string $name, array $arguments): bool {
		self::$calls[] = [$name, ...$arguments];

		return self::$answer;
	}//end __callStatic()
}//end class
