<?php

/**
 * Unit tests for LedgerYearReconciliation.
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

use OCA\Shillinq\Service\Ledger\Booking\BookingJournal;
use OCA\Shillinq\Service\Ledger\Booking\LedgerYearReconciliation;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * Derived balances per ledger and year against the source's own (REQ-LBT-006).
 *
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 */
#[CoversClass(LedgerYearReconciliation::class)]
#[UsesClass(\OCA\Shillinq\Service\Ledger\Booking\BookingJournal::class)]
#[UsesClass(\OCA\Shillinq\Service\Ledger\Booking\BookingType::class)]
#[UsesClass(\OCA\Shillinq\Service\Ledger\Booking\JournalBalance::class)]
#[UsesClass(\OCA\Shillinq\Service\Ledger\Booking\VatSplit::class)]
final class LedgerYearReconciliationTest extends TestCase {

	/**
	 * Lines of one invoice sent in 2025 and one in 2026, dated.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	private static function lines(): array {
		$journal = new BookingJournal(['high-sales' => ['rate' => 21, 'ledgerId' => 'vat-out']]);
		$dated   = [];
		foreach (['2025-12-31' => 10000, '2026-01-02' => 20000] as $date => $amount) {
			$line    = ['ledgerId' => 'revenue', 'amount' => $amount, 'vatCode' => 'high-sales'];
			$booking = ['type' => 2, 'mainLedgerId' => 'ar', 'inExVat' => 'ex', 'lines' => [$line]];
			foreach ($journal->lines($booking) as $line) {
				$dated[] = $line + ['date' => $date];
			}
		}

		return $dated;
	}

	/**
	 * Matching balances give zero differences and the rules count as proven.
	 *
	 * @return void
	 */
	public function testMatchingBalancesAreProven(): void {
		$recon  = new LedgerYearReconciliation();
		$source = [
			['ledgerId' => 'ar', 'year' => 2025, 'balance' => 12100],
			['ledgerId' => 'revenue', 'year' => 2025, 'balance' => -10000],
			['ledgerId' => 'vat-out', 'year' => 2025, 'balance' => -2100],
			['ledgerId' => 'ar', 'year' => 2026, 'balance' => 24200],
			['ledgerId' => 'revenue', 'year' => 2026, 'balance' => -20000],
			['ledgerId' => 'vat-out', 'year' => 2026, 'balance' => -4200],
		];

		$rows = $recon->explain($recon->table(self::lines(), $source), []);

		$this->assertCount(6, $rows);
		$first = [$rows[0]['ledgerId'], $rows[0]['year'], $rows[0]['derived'], $rows[0]['source'], $rows[0]['difference']];
		$this->assertSame(['ar', '2025', 12100, 12100, 0], $first);
		$this->assertSame([0, 0, 0, 0, 0, 0], array_column($rows, 'difference'));
		$this->assertTrue($recon->proven($rows));
	}

	/**
	 * An unexplained difference is not proven; a finding naming the ledger explains it.
	 *
	 * @return void
	 */
	public function testADifferenceNeedsAFindingNamingTheLedger(): void {
		$recon  = new LedgerYearReconciliation();
		$source = [
			['ledgerId' => 'ar', 'year' => 2026, 'balance' => 24250],
			['ledgerId' => 'revenue', 'year' => 2026, 'balance' => -20000],
			['ledgerId' => 'vat-out', 'year' => 2026, 'balance' => -4200],
			['ledgerId' => 'suspense', 'year' => 2026, 'balance' => 50],
		];
		$table = $recon->table(array_slice(self::lines(), 3), $source);

		$rows = $recon->explain($table, []);
		$this->assertFalse($recon->proven($rows));
		$suspense = array_values(array_filter($rows, static fn (array $r): bool => $r['ledgerId'] === 'suspense'))[0];
		$this->assertSame([0, 50, -50], [$suspense['derived'], $suspense['source'], $suspense['difference']]);

		$findings = [
			['code' => 'unbalanced-mutation', 'context' => ['ledgerId' => 'ar']],
			['code' => 'ledger-code-not-unique', 'context' => ['ledgers' => ['suspense', 'other']]],
			['code' => 'unbalanced-mutation', 'context' => ['ledgerId' => 'ar']],
		];
		$rows = $recon->explain($table, $findings);
		$this->assertTrue($recon->proven($rows));
		$byLedger = array_column($rows, 'explainedBy', 'ledgerId');
		$this->assertSame(['unbalanced-mutation'], $byLedger['ar']);
		$this->assertSame(['ledger-code-not-unique'], $byLedger['suspense']);
		$this->assertSame([], $byLedger['revenue']);
	}

	/**
	 * Nothing on either side is an empty, proven table.
	 *
	 * @return void
	 */
	public function testNothingIsAnEmptyProvenTable(): void {
		$recon = new LedgerYearReconciliation();

		$this->assertSame([], $recon->table([], []));
		$this->assertTrue($recon->proven([]));
	}
}
