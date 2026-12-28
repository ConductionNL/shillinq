<?php

/**
 * Unit tests for PaymentRunReadiness.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\PaymentRun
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

namespace OCA\Shillinq\Tests\Unit\PaymentRun;

use OCA\Shillinq\PaymentRun\PaymentBlockChecker;
use OCA\Shillinq\PaymentRun\PaymentRunApprovalLock;
use OCA\Shillinq\PaymentRun\PaymentRunReadiness;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

/**
 * Why money may not leave for a run, step by step.
 */
#[CoversClass(\OCA\Shillinq\PaymentRun\PaymentRunReadiness::class)]
#[UsesClass(\OCA\Shillinq\PaymentRun\PaymentRunApprovalLock::class)]
final class PaymentRunReadinessTest extends TestCase {

	/**
	 * Build the readiness check over a block checker answering $blocked.
	 *
	 * @param array<int, array<string, mixed>> $blocked The blocked lines.
	 *
	 * @return PaymentRunReadiness
	 */
	private function readiness(array $blocked = []): PaymentRunReadiness {
		$checker = $this->createMock(PaymentBlockChecker::class);
		$checker->method('blockedLines')->willReturn($blocked);

		return new PaymentRunReadiness(blockChecker: $checker, logger: new NullLogger());

	}//end readiness()

	/**
	 * An unapproved run is refused with its state.
	 *
	 * @return void
	 */
	public function testAnUnapprovedRunIsRefused(): void {
		self::assertSame(
			['error' => 'not-approved', 'state' => 'draft'],
			$this->readiness()->refusal(paymentRun: ['status' => 'draft'])
		);

	}//end testAnUnapprovedRunIsRefused()

	/**
	 * A run whose lines are not a list has no line missing an IBAN; a
	 * pre-lock approved run then passes.
	 *
	 * @return void
	 */
	public function testNonListLinesMissNoIban(): void {
		self::assertNull($this->readiness()->refusal(paymentRun: ['lifecycleState' => 'approved', 'paymentLines' => 'x']));

	}//end testNonListLinesMissNoIban()

	/**
	 * Lines without a creditor IBAN are named by their 1-based index.
	 *
	 * @return void
	 */
	public function testLinesMissingAnIbanAreNamed(): void {
		$run = [
			'lifecycleState' => 'approved',
			'paymentLines' => [['creditorIban' => 'NL01BANK0123456789'], ['creditorIban' => ' '], 'junk'],
		];

		self::assertSame(
			['error' => 'missing-creditor-iban', 'lines' => [2, 3]],
			$this->readiness()->refusal(paymentRun: $run)
		);

	}//end testLinesMissingAnIbanAreNamed()

	/**
	 * A digest-locked run whose lines changed is refused; an unchanged one
	 * reaches the block check.
	 *
	 * @return void
	 */
	public function testDigestAndBlockChecks(): void {
		$run = [
			'lifecycleState' => 'approved',
			'approvedBy' => 'alice',
			'paymentLines' => [['creditorIban' => 'NL01BANK0123456789']],
		];
		self::assertSame(['error' => 'changed-after-approval'], $this->readiness()->refusal(paymentRun: $run));

		$run['approvedLinesDigest'] = (new PaymentRunApprovalLock())->digest(run: $run);
		$blocked = [['invoiceNumber' => 'INV-1']];
		self::assertSame(
			['error' => 'payment-blocked', 'blocked' => $blocked],
			$this->readiness(blocked: $blocked)->refusal(paymentRun: $run)
		);
		self::assertNull($this->readiness()->refusal(paymentRun: $run));

	}//end testDigestAndBlockChecks()
}//end class
