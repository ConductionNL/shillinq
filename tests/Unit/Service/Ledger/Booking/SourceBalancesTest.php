<?php

/**
 * Unit tests for SourceBalances.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Service\Ledger\Booking
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/ledger-booking-types/tasks.md#task-7
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Service\Ledger\Booking;

use OCA\Shillinq\Service\Ledger\Booking\LedgerYearReconciliation;
use OCA\Shillinq\Service\Ledger\Booking\SourceBalances;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * Balances by code keyed by ledger identity, with findings for codes that do not name one ledger.
 *
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 */
#[CoversClass(SourceBalances::class)]
#[UsesClass(\OCA\Shillinq\Service\Ledger\Booking\LedgerYearReconciliation::class)]
final class SourceBalancesTest extends TestCase {

	/**
	 * Synthetic ledgers: payables and input VAT share code 1600.
	 */
	private const LEDGERS = [
		['code' => '1300', 'sourceRef' => 'src:ledger:1'],
		['code' => '1600', 'sourceRef' => 'src:ledger:2'],
		['code' => '1600', 'sourceRef' => 'src:ledger:3'],
	];

	/**
	 * A code one ledger carries becomes that ledger's balance in cents.
	 *
	 * @return void
	 */
	public function testAUniqueCodeBecomesItsLedgersBalance(): void {
		$result = SourceBalances::byIdentity(self::LEDGERS, ['year' => 2026, 'balances' => ['1300' => 121.0]]);

		$this->assertSame([['ledgerId' => 'src:ledger:1', 'year' => '2026', 'balance' => 12100]], $result['source']);
		$this->assertSame([], $result['findings']);
	}

	/**
	 * A shared code names every ledger with it, and an unknown code keeps its balance under the code.
	 *
	 * @return void
	 */
	public function testASharedOrUnknownCodeIsAFinding(): void {
		$result = SourceBalances::byIdentity(self::LEDGERS, ['year' => '2026', 'balances' => ['1600' => -50.5, '9999' => 1.0]]);

		$this->assertSame(['src:ledger:2', 'code:9999'], array_column($result['source'], 'ledgerId'));
		$this->assertSame(['balance-code-not-unique', 'balance-ledger-unknown'], array_column($result['findings'], 'code'));
		$this->assertSame(['src:ledger:2', 'src:ledger:3'], $result['findings'][0]['context']['ledgers']);
	}

	/**
	 * The rows of a shared code are explained in the reconciliation, not proven by luck.
	 *
	 * @return void
	 */
	public function testTheReconciliationExplainsASharedCode(): void {
		$balances       = SourceBalances::byIdentity(self::LEDGERS, ['year' => 2026, 'balances' => ['1600' => -50.0]]);
		$reconciliation = new LedgerYearReconciliation();
		$lines          = [['ledgerId' => 'src:ledger:3', 'date' => '2026-02-01', 'side' => 'credit', 'amount' => 5000]];

		$rows = $reconciliation->explain($reconciliation->table($lines, $balances['source']), $balances['findings']);

		$this->assertTrue($reconciliation->proven($rows));
		$this->assertSame([['balance-code-not-unique'], ['balance-code-not-unique']], array_column($rows, 'explainedBy'));
	}

	/**
	 * Items that name their ledger keep both balances of a shared code, with no finding.
	 *
	 * @return void
	 */
	public function testItemsNamingTheirLedgerKeepASharedCode(): void {
		$items  = [
			['ledgerRef' => 'src:ledger:2', 'code' => '1600', 'balance' => -121.0],
			['ledgerRef' => 'src:ledger:3', 'code' => '1600', 'balance' => 21.0],
			['ledgerRef' => '', 'code' => '1300', 'balance' => 50.0],
			['code' => '1300', 'balance' => 50.0],
		];
		$result = SourceBalances::fromAnswer(self::LEDGERS, ['year' => 2026, 'balances' => ['1600' => 21.0], 'items' => $items]);

		$this->assertSame(
			[
				['ledgerId' => 'src:ledger:2', 'year' => '2026', 'balance' => -12100],
				['ledgerId' => 'src:ledger:3', 'year' => '2026', 'balance' => 2100],
				['ledgerId' => 'src:ledger:1', 'year' => '2026', 'balance' => 10000],
			],
			$result['source']
		);
		$this->assertSame([], $result['findings']);
	}

	/**
	 * Without items the balances by code are joined as before.
	 *
	 * @return void
	 */
	public function testWithoutItemsTheCodesAreJoined(): void {
		$answer = ['year' => 2026, 'balances' => ['1300' => 121.0], 'items' => []];

		$this->assertSame(SourceBalances::byIdentity(self::LEDGERS, $answer), SourceBalances::fromAnswer(self::LEDGERS, $answer));
	}
}
