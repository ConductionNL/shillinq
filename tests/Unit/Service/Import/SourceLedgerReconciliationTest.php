<?php

/**
 * Unit tests for SourceLedgerReconciliation.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Service\Import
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

namespace OCA\Shillinq\Tests\Unit\Service\Import;

use DomainException;
use OCA\Shillinq\Service\Import\AccountingSourceReader;
use OCA\Shillinq\Service\Import\ImportBatchEntries;
use OCA\Shillinq\Service\Import\SourceLedgerReconciliation;
use OCA\Shillinq\Service\RegisterLocation;
use OCA\Shillinq\Tests\Unit\Service\Support\InMemoryObjectServiceStub;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * A posted batch's booking lines against the source's balances per year, keyed by ledger identity.
 *
 * Synthetic data only: payables (code 1600) and input VAT (code 1600) share a code.
 *
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 */
#[CoversClass(SourceLedgerReconciliation::class)]
#[CoversClass(ImportBatchEntries::class)]
#[UsesClass(\OCA\Shillinq\Service\Ledger\Booking\LedgerYearReconciliation::class)]
#[UsesClass(\OCA\Shillinq\Service\Ledger\Booking\PostedBookingLines::class)]
#[UsesClass(\OCA\Shillinq\Service\Ledger\Booking\SourceBalances::class)]
#[UsesClass(\OCA\Shillinq\Util\ObjectIdentifier::class)]
final class SourceLedgerReconciliationTest extends TestCase {

	/**
	 * The periods the source was asked for.
	 *
	 * @var list<array<string,string>>
	 */
	private array $asked = [];

	/**
	 * The balance items the source answers.
	 *
	 * @var list<array<string,mixed>>
	 */
	private array $items = [];

	/**
	 * Every ledger with a unique code matches: the table is proven.
	 *
	 * @return void
	 */
	public function testMatchingBalancesAreProven(): void {
		$result = $this->reconciliation(['1300' => 121.0, '8000' => -121.0])->run(['batchId' => 'batch-1', 'connection' => 'acme']);

		$this->assertTrue($result['proven']);
		$this->assertSame([0, 0], array_column($result['rows'], 'difference'));
		$this->assertSame([['sourceConnection' => 'acme', 'periodFrom' => '2025-01-01', 'periodTo' => '2025-12-31']], $this->asked);
	}

	/**
	 * A difference nobody explains leaves the table unproven.
	 *
	 * @return void
	 */
	public function testAnUnexplainedDifferenceIsNotProven(): void {
		$result = $this->reconciliation(['1300' => 100.0, '8000' => -121.0])->run(['batchId' => 'batch-1', 'connection' => 'acme']);

		$this->assertFalse($result['proven']);
		$this->assertSame(2100, $result['rows'][0]['difference']);
		$this->assertSame([], $result['rows'][0]['explainedBy']);
	}

	/**
	 * A difference on a ledger the batch's own findings name is explained.
	 *
	 * @return void
	 */
	public function testTheBatchsFindingsExplainADifference(): void {
		$finding = ['severity' => 'warning', 'code' => 'unbalanced-mutation', 'context' => ['ledgerId' => 'src:ledger:1']];
		$result  = $this->reconciliation(['1300' => 100.0, '8000' => -121.0], [$finding])->run(['batchId' => 'batch-1', 'connection' => 'acme']);

		$this->assertTrue($result['proven']);
		$this->assertSame(['unbalanced-mutation'], $result['rows'][0]['explainedBy']);
	}

	/**
	 * A balance on a code two ledgers share names both, so their rows are explained.
	 *
	 * @return void
	 */
	public function testASharedCodeExplainsBothLedgers(): void {
		$result = $this->reconciliation(['1300' => 121.0, '8000' => -121.0, '1600' => 21.0])->run(['batchId' => 'batch-1', 'connection' => 'acme']);

		$this->assertTrue($result['proven']);
		$this->assertContains('balance-code-not-unique', array_column($result['findings'], 'code'));
	}

	/**
	 * Items that name their ledger match a shared code's ledgers one by one.
	 *
	 * @return void
	 */
	public function testItemsMatchASharedCodesLedgers(): void {
		$this->items = [
			['ledgerRef' => 'src:ledger:1', 'code' => '1300', 'balance' => 121.0],
			['ledgerRef' => 'src:ledger:4', 'code' => '8000', 'balance' => -121.0],
		];
		$result      = $this->reconciliation([])->run(['batchId' => 'batch-1', 'connection' => 'acme']);

		$this->assertTrue($result['proven']);
		$this->assertSame([], $result['findings']);
	}

	/**
	 * An unknown batch is refused.
	 *
	 * @return void
	 */
	public function testAnUnknownBatchIsRefused(): void {
		$this->expectException(DomainException::class);

		$this->reconciliation([])->run(['batchId' => 'nope', 'connection' => 'acme']);
	}

	/**
	 * The reconciliation over a store with one posted batch and a source answering these balances.
	 *
	 * @param array<string,float>       $balances The source's balances by code.
	 * @param list<array<string,mixed>> $findings The batch's own findings.
	 *
	 * @return SourceLedgerReconciliation
	 */
	private function reconciliation(array $balances, array $findings=[]): SourceLedgerReconciliation {
		$batch = [
			'id'             => 'batch-1',
			'findings'       => $findings,
			'postingRefs'    => ['bookingJournalIds' => ['je-1', 'je-gone']],
			'stagingPayload' => [
				'ledgerAccounts' => [
					['code' => '1300', 'sourceRef' => 'src:ledger:1'],
					['code' => '8000', 'sourceRef' => 'src:ledger:4'],
					['code' => '1600', 'sourceRef' => 'src:ledger:2'],
					['code' => '1600', 'sourceRef' => 'src:ledger:3'],
				],
			],
		];
		$entry = [
			'id'        => 'je-1',
			'entryDate' => '2025-06-30',
			'lines'     => [
				['ledgerId' => 'src:ledger:1', 'side' => 'debit', 'amount' => 121.0],
				['ledgerId' => 'src:ledger:4', 'side' => 'credit', 'amount' => 121.0],
			],
		];
		$store    = new InMemoryObjectServiceStub(['ImportBatch' => [$batch], 'JournalEntry' => [$entry]]);
		$location = $this->createMock(RegisterLocation::class);
		$location->method('getRegisterSlug')->willReturn('shillinq');
		$source = $this->createMock(AccountingSourceReader::class);
		$source->method('readBalances')->willReturnCallback(
			function (array $period) use ($balances): array {
				$this->asked[] = $period;
				return ['balances' => $balances, 'items' => $this->items, 'findings' => []];
			}
		);

		return new SourceLedgerReconciliation(new ImportBatchEntries($store, $location), $source);
	}
}//end class
