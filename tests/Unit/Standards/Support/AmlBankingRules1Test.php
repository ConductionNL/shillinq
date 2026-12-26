<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Standards\Support;

use OCA\Shillinq\Standards\Support\AmlBankingRules1;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Pins which helper and which threshold each AmlBankingRules1 predicate hands
 * its object to, through a probe class that records the helper calls.
 *
 * @covers \OCA\Shillinq\Standards\Support\AmlBankingRules1
 * @uses \OCA\Shillinq\Standards\Checks\GlTransactionLines
 * @uses \OCA\Shillinq\Support\Cents
 *
 * @spec openspec/specs/bookkeeping-rule-engine/spec.md
 */
final class AmlBankingRules1Test extends TestCase {

	/**
	 * Run one predicate of the probe and return its verdict and the recorded helper call.
	 *
	 * @param string              $method The predicate name.
	 * @param array<string,mixed> $object The object to check.
	 *
	 * @return array{0: bool, 1: array<int, array<int, mixed>>}
	 */
	private function probe(string $method, array $object): array {
		AmlBankingRules1Probe::$calls = [];
		$verdict = (new \ReflectionMethod(AmlBankingRules1Probe::class, $method))->invoke(null, $object);

		return [$verdict, AmlBankingRules1Probe::$calls];
	}//end probe()

	/**
	 * Each predicate, the helper it delegates to and the threshold it passes.
	 *
	 * @return array<string, array{0: string, 1: string, 2: array<int, mixed>}>
	 */
	public static function delegations(): array {
		return [
			'electronic payment records' => ['ledgerElectronicPaymentRecords', 'electronicPaymentSupported', []],
			'closed period' => ['ledgerNoPostToClosedPeriod', 'notInClosedPeriod', []],
			'derdengelden' => ['nlDerdengeldenSegregation', 'accountSegregated', []],
			'iolta escrow' => ['usIoltaEscrowSegregation', 'accountSegregated', []],
			'eu cash limit' => ['euCashLimit10000', 'cashWithinLimit', [10000.0]],
			'eu member state limit' => ['euCashLimitMemberStateLower', 'strictestLimitApplied', [10000.0]],
			'eu large occasional cdd' => ['euCashLargeOccasionalCdd', 'cddAtOrAbove', [3000.0]],
			'de dealer cdd' => ['deCashDealerCdd10000', 'cddAtOrAbove', [10000.0]],
			'de precious metals' => ['dePreciousMetalsCash2000', 'preciousMetalsCdd', [2000.0]],
			'fr cash limit' => ['frCashLimit1000', 'cashWithinLimit', [1000.0]],
			'it cash limit' => ['itCashLimit5000', 'cashBelow', [5000.0]],
			'es cash limit' => ['esCashLimit1000', 'cashBelow', [1000.0]],
		];
	}//end delegations()

	/**
	 * A predicate asks its helper about the object with the documented threshold and returns the answer.
	 *
	 * @param string            $method    The predicate.
	 * @param string            $helper    The helper expected.
	 * @param array<int,mixed>  $arguments The extra arguments expected after the object.
	 *
	 * @return void
	 */
	#[DataProvider('delegations')]
	public function testPredicateDelegatesWithItsThreshold(string $method, string $helper, array $arguments): void {
		$object = ['marker' => $method];

		[$verdict, $calls] = $this->probe($method, $object);

		$this->assertTrue($verdict);
		$this->assertSame([[$helper, $object, ...$arguments]], $calls);

		AmlBankingRules1Probe::$answer = false;
		try {
			[$verdict] = $this->probe($method, $object);
		} finally {
			AmlBankingRules1Probe::$answer = true;
		}

		$this->assertFalse($verdict, 'the helper answer is the verdict');
	}//end testPredicateDelegatesWithItsThreshold()

	/**
	 * The private-to-private exemption passes when either party rule holds, and asks the limit only when it must.
	 *
	 * @return void
	 */
	public function testPrivateExemptionPassesWhenEitherSideHolds(): void {
		AmlBankingRules1Probe::$private = true;
		AmlBankingRules1Probe::$answer = false;
		try {
			[$exempt, $calls] = $this->probe('euCashLimitPrivateExemption', []);
			$this->assertTrue($exempt, 'private to private is exempt even over the limit');
			$this->assertSame([['isPrivateToPrivate', []]], $calls, 'the limit is not asked for an exempt payment');

			AmlBankingRules1Probe::$private = false;
			[$limited, $calls] = $this->probe('euCashLimitPrivateExemption', ['x' => 1]);
			$this->assertFalse($limited, 'a professional payment over the limit fails');
			$this->assertSame([['isPrivateToPrivate', ['x' => 1]], ['cashWithinLimit', ['x' => 1], 10000.0]], $calls);

			AmlBankingRules1Probe::$answer = true;
			[$within] = $this->probe('euCashLimitPrivateExemption', []);
			$this->assertTrue($within, 'a payment within the limit passes');
		} finally {
			AmlBankingRules1Probe::$private = false;
			AmlBankingRules1Probe::$answer = true;
		}
	}//end testPrivateExemptionPassesWhenEitherSideHolds()

	/**
	 * The double-entry predicate follows the balance of the transaction lines to the cent.
	 *
	 * @return void
	 */
	public function testDoubleEntryBalanceFollowsTheLines(): void {
		$balanced = ['lines' => [['side' => 'debit', 'amount' => '10.10'], ['side' => 'credit', 'amount' => '10.10']]];
		$off = ['lines' => [['side' => 'debit', 'amount' => '10.10'], ['side' => 'credit', 'amount' => '10.09']]];

		$this->assertTrue($this->probe('ledgerDoubleEntryBalance', $balanced)[0]);
		$this->assertFalse($this->probe('ledgerDoubleEntryBalance', $off)[0]);
		$this->assertFalse($this->probe('ledgerDoubleEntryBalance', [])[0], 'no lines is never balanced');
	}//end testDoubleEntryBalanceFollowsTheLines()
}//end class

/**
 * Probe host of the trait: its helpers record the call and answer from a switch.
 */
final class AmlBankingRules1Probe {
	use AmlBankingRules1;

	/** @var array<int, array<int, mixed>> */
	public static array $calls = [];

	public static bool $answer = true;

	public static bool $private = false;

	/**
	 * @param array<string,mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function electronicPaymentSupported(array $o): bool {
		self::$calls[] = ['electronicPaymentSupported', $o];

		return self::$answer;
	}//end electronicPaymentSupported()

	/**
	 * @param array<string,mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function notInClosedPeriod(array $o): bool {
		self::$calls[] = ['notInClosedPeriod', $o];

		return self::$answer;
	}//end notInClosedPeriod()

	/**
	 * @param array<string,mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function accountSegregated(array $o): bool {
		self::$calls[] = ['accountSegregated', $o];

		return self::$answer;
	}//end accountSegregated()

	/**
	 * @param array<string,mixed> $o     The object.
	 * @param float               $limit The limit.
	 *
	 * @return bool
	 */
	private static function cashWithinLimit(array $o, float $limit): bool {
		self::$calls[] = ['cashWithinLimit', $o, $limit];

		return self::$answer;
	}//end cashWithinLimit()

	/**
	 * @param array<string,mixed> $o     The object.
	 * @param float               $limit The limit.
	 *
	 * @return bool
	 */
	private static function strictestLimitApplied(array $o, float $limit): bool {
		self::$calls[] = ['strictestLimitApplied', $o, $limit];

		return self::$answer;
	}//end strictestLimitApplied()

	/**
	 * @param array<string,mixed> $o         The object.
	 * @param float               $threshold The threshold.
	 *
	 * @return bool
	 */
	private static function cddAtOrAbove(array $o, float $threshold): bool {
		self::$calls[] = ['cddAtOrAbove', $o, $threshold];

		return self::$answer;
	}//end cddAtOrAbove()

	/**
	 * @param array<string,mixed> $o         The object.
	 * @param float               $threshold The threshold.
	 *
	 * @return bool
	 */
	private static function preciousMetalsCdd(array $o, float $threshold): bool {
		self::$calls[] = ['preciousMetalsCdd', $o, $threshold];

		return self::$answer;
	}//end preciousMetalsCdd()

	/**
	 * @param array<string,mixed> $o         The object.
	 * @param float               $threshold The threshold.
	 *
	 * @return bool
	 */
	private static function cashBelow(array $o, float $threshold): bool {
		self::$calls[] = ['cashBelow', $o, $threshold];

		return self::$answer;
	}//end cashBelow()

	/**
	 * @param array<string,mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function isPrivateToPrivate(array $o): bool {
		self::$calls[] = ['isPrivateToPrivate', $o];

		return self::$private;
	}//end isPrivateToPrivate()
}//end class
