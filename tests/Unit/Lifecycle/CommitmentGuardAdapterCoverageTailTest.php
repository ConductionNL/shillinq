<?php

/**
 * Tail coverage for CommitmentGuardAdapter.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Lifecycle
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

// phpcs:disable CustomSniffs.Functions.NamedParameters

namespace OCA\Shillinq\Tests\Unit\Lifecycle;

use OCA\Shillinq\Kernel\Contracts\CommitmentLedgerInterface;
use OCA\Shillinq\Lifecycle\CommitmentGuardAdapter;
use OCA\Shillinq\Lifecycle\MandateEnforcer;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * A mandate guard that says no refuses with the plain message, without
 * asking the ledger for a budget shortfall (only the budget blocker has one).
 */
#[CoversClass(\OCA\Shillinq\Lifecycle\CommitmentGuardAdapter::class)]
final class CommitmentGuardAdapterCoverageTailTest extends TestCase {

	/**
	 * A refusing MandateEnforcer is denied with the configured message.
	 *
	 * @return void
	 */
	public function testARefusingMandateGuardIsDeniedWithThePlainMessage(): void {
		$guard = $this->createMock(MandateEnforcer::class);
		$guard->expects(self::once())
			->method('requiresApproval')
			->with('V-0001', ['commitmentNumber' => 'V-0001', 'id' => 'x'])
			->willReturn(false);
		$ledger = $this->createMock(CommitmentLedgerInterface::class);
		$ledger->expects(self::never())->method('openLines');
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects(self::never())->method('error');

		$adapter = new CommitmentGuardAdapter($guard, 'requiresApproval', 'Mandate refused.', $ledger, $logger);
		$result = $adapter->check(['commitmentNumber' => 'V-0001', 'id' => 'x'], 'aangaan', 'm.jansen');

		self::assertFalse($result->isAllowed());
		self::assertSame('Mandate refused.', $result->getMessage());
	}//end testARefusingMandateGuardIsDeniedWithThePlainMessage()

	/**
	 * Without a commitment number the id is handed to the guard; an allowing guard allows.
	 *
	 * @return void
	 */
	public function testTheIdStandsInForAMissingNumber(): void {
		$guard = $this->createMock(MandateEnforcer::class);
		$guard->expects(self::once())->method('requiresApproval')->with('obj-7', ['id' => 'obj-7'])->willReturn(true);
		$adapter = new CommitmentGuardAdapter($guard, 'requiresApproval', 'Mandate refused.', $this->createMock(CommitmentLedgerInterface::class), $this->createMock(LoggerInterface::class));

		self::assertTrue($adapter->check(['id' => 'obj-7'], 'aangaan', 'u')->isAllowed());
	}//end testTheIdStandsInForAMissingNumber()
}//end class
