<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Standards\Support;

use OCA\Shillinq\Standards\Support\AmlBankingRules2;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Pins which helper and which arguments each AmlBankingRules2 predicate hands
 * its object to, through a probe class that records the helper calls.
 *
 * @covers \OCA\Shillinq\Standards\Support\AmlBankingRules2
 * @uses \OCA\Shillinq\Standards\Checks\CheckFields
 *
 * @spec openspec/specs/bookkeeping-rule-engine/spec.md
 */
final class AmlBankingRules2Test extends TestCase {

	/**
	 * Each predicate, the helper it delegates to and the arguments after the object.
	 *
	 * @return array<string, array{0: string, 1: string, 2: array<int, mixed>}>
	 */
	public static function delegations(): array {
		return [
			'form 8300 cash' => ['usForm8300Cash', 'form8300Filed', [10000.0]],
			'form 8300 related' => ['usForm8300RelatedTransactions', 'form8300Aggregate', [10000.0]],
			'ctr 10000' => ['usCtr10000', 'reportOverThreshold', ['CTR', 10000.0]],
			'ctr aggregate' => ['usCtrAggregateSameDay', 'ctrAggregate', [10000.0]],
			'sar 30 days' => ['usSar30DayFiling', 'filedWithinDays', ['SAR', 'detectionDate', 30]],
			'form 8300 15 days' => ['usForm830015DayFiling', 'filedWithinDays', ['8300', 'transactionDate', 15]],
			'form 8300 payer statement' => ['usForm8300PayerStatement', 'payerStatementByJan31', []],
			'cmir 10000' => ['usCmir10000', 'reportOverThreshold', ['CMIR', 10000.0]],
			'fbar' => ['usFbarForeignAccounts', 'reportAtOrOver', ['FBAR', 10000.0]],
			'nl unusual report' => ['nlCashNoGeneralLimit', 'unusualReportAtOrOver', [10000.0]],
			'wwft report retention' => ['nlWwftReportRetention5yr', 'retainsYearsFrom', ['filedDate', 5]],
			'amlr sanctions screening' => ['euAmlrTargetedSanctionsScreening', 'screenedBeforeTransaction', []],
			'sanctiewet' => ['nlWwftSanctionsSanctiewet', 'screenedAndMatchReported', []],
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
		$predicate = new \ReflectionMethod(AmlBankingRules2Probe::class, $method);

		AmlBankingRules2Probe::$calls = [];
		AmlBankingRules2Probe::$answer = true;
		$this->assertTrue($predicate->invoke(null, $object));
		$this->assertSame([[$helper, $object, ...$arguments]], AmlBankingRules2Probe::$calls);

		AmlBankingRules2Probe::$answer = false;
		try {
			$this->assertFalse($predicate->invoke(null, $object), 'the helper answer is the verdict');
		} finally {
			AmlBankingRules2Probe::$answer = true;
		}
	}//end testPredicateDelegatesWithItsArguments()

	/**
	 * The CTR e-filing rule needs both the 15-day filing and the e-filed flag.
	 *
	 * @return void
	 */
	public function testCtrEfileNeedsTheFlagAndTheDeadline(): void {
		$predicate = new \ReflectionMethod(AmlBankingRules2Probe::class, 'usCtr15DayEfile');

		AmlBankingRules2Probe::$calls = [];
		AmlBankingRules2Probe::$answer = true;
		$this->assertTrue($predicate->invoke(null, ['eFiled' => true]));
		$this->assertSame([['filedWithinDays', ['eFiled' => true], 'CTR', 'transactionDate', 15]], AmlBankingRules2Probe::$calls);
		$this->assertFalse($predicate->invoke(null, ['eFiled' => false]), 'paper filing fails');
		$this->assertFalse($predicate->invoke(null, []), 'no flag fails');

		AmlBankingRules2Probe::$answer = false;
		try {
			$this->assertFalse($predicate->invoke(null, ['eFiled' => true]), 'a late filing fails');
		} finally {
			AmlBankingRules2Probe::$answer = true;
		}
	}//end testCtrEfileNeedsTheFlagAndTheDeadline()
}//end class

/**
 * Probe host of the trait: any helper the predicates call records the call and answers from a switch.
 */
final class AmlBankingRules2Probe {
	use AmlBankingRules2;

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
