<?php

/**
 * Unit tests for ImportBookingEntries and LedgerAccountIndex.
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
 * @spec openspec/changes/ledger-booking-types/tasks.md#task-5
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Service\Import;

use OCA\Shillinq\Service\Import\ImportBookingEntries;
use OCA\Shillinq\Service\Import\LedgerAccountIndex;
use OCA\Shillinq\Service\RegisterLocation;
use OCA\Shillinq\Tests\Unit\Service\Support\InMemoryObjectServiceStub;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * A batch's staged bookings become stamped journal entries with the administration's VAT codes (REQ-LBT-007).
 *
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 */
#[CoversClass(ImportBookingEntries::class)]
#[CoversClass(LedgerAccountIndex::class)]
#[UsesClass(\OCA\Shillinq\Service\Import\ImportPostingPayloads::class)]
#[UsesClass(\OCA\Shillinq\Service\Import\SourceRefLedger::class)]
#[UsesClass(\OCA\Shillinq\Service\Ledger\Booking\BookingConfiguration::class)]
#[UsesClass(\OCA\Shillinq\Service\Ledger\Booking\BookingJournal::class)]
#[UsesClass(\OCA\Shillinq\Service\Ledger\Booking\BookingType::class)]
#[UsesClass(\OCA\Shillinq\Service\Ledger\Booking\JournalBalance::class)]
#[UsesClass(\OCA\Shillinq\Service\Ledger\Booking\StagedBookings::class)]
#[UsesClass(\OCA\Shillinq\Service\Ledger\Booking\VatCodeTable::class)]
#[UsesClass(\OCA\Shillinq\Service\Ledger\Booking\VatSplit::class)]
#[UsesClass(\OCA\Shillinq\Tests\Unit\Service\Support\InMemoryObjectServiceStub::class)]
#[UsesClass(\OCA\Shillinq\Tests\Unit\Service\Support\ObjectEntityStub::class)]
final class ImportBookingEntriesTest extends TestCase {

	/**
	 * The shared sales VAT code, not linked to a ledger, and the administration's own linked one.
	 *
	 * @var list<array<string,mixed>>
	 */
	private const VAT_CODES = [
		['code' => 'high-sales', 'rate' => 21, 'direction' => 'output', 'ledgerId' => null],
		['code' => 'high-sales', 'rate' => 21, 'direction' => 'output', 'ledgerId' => 'src:ledger:1500', 'administrationId' => 'adm-1'],
	];

	/**
	 * The builder under test, over a register holding the given VAT codes.
	 *
	 * @param list<array<string,mixed>> $vatCodes The VAT code objects.
	 * @param bool $entities Whether the register answers entities instead of arrays.
	 *
	 * @return ImportBookingEntries
	 */
	private function builder(array $vatCodes = self::VAT_CODES, bool $entities = false): ImportBookingEntries {
		$store = new InMemoryObjectServiceStub(data: ['VatCode' => $vatCodes], findAllRendersEntities: $entities);
		$location = $this->createMock(RegisterLocation::class);
		$location->method('getRegisterSlug')->willReturn('shillinq');

		return new ImportBookingEntries(objectService: $store, registerLocation: $location);
	}

	/**
	 * An invoice sent of 100.00 excluding VAT, on synthetic ledgers.
	 *
	 * @param string $sourceRef The transaction's source reference.
	 *
	 * @return array<string,mixed>
	 */
	private static function invoiceSent(string $sourceRef = 'src:adm:mutation:42'): array {
		return [
			'transactionId' => '42',
			'date' => '2026-11-03T00:00:00',
			'description' => 'Invoice 2026-001',
			'sourceRef' => $sourceRef,
			'hash' => str_repeat('a', 64),
			'booking' => [
				'type' => 2,
				'mainLedgerId' => 'src:ledger:1300',
				'inExVat' => 'ex',
				'lines' => [['ledgerId' => 'src:ledger:8000', 'amount' => 10000, 'vatCode' => 'high-sales']],
			],
		];
	}

	/**
	 * A batch of administration adm-1 with three mapped ledgers and the given transactions.
	 *
	 * @param list<array<string,mixed>> $transactions The staged transactions.
	 *
	 * @return array<string,mixed>
	 */
	private static function batch(array $transactions): array {
		return [
			'id' => 'batch-1',
			'administrationId' => 'adm-1',
			'mappings' => [
				['sourceCode' => '1300', 'targetAccount' => '1300'],
				['sourceCode' => '8000', 'targetAccount' => '8000'],
				['sourceCode' => '1500', 'targetAccount' => '1510'],
			],
			'stagingPayload' => [
				'ledgerAccounts' => [
					['code' => '1300', 'sourceRef' => 'src:ledger:1300'],
					['code' => '8000', 'sourceRef' => 'src:ledger:8000'],
					['code' => '1500', 'sourceRef' => 'src:ledger:1500'],
				],
				'journals' => [['journalId' => 'memo', 'transactions' => $transactions]],
			],
		];
	}

	/**
	 * A staged booking becomes a draft manual journal entry, stamped with its source reference and hash.
	 *
	 * @return void
	 */
	public function testAStagedBookingBecomesAStampedDraftEntry(): void {
		$result = $this->builder()->entries(self::batch([self::invoiceSent()]));

		$this->assertSame([], $result['findings']);
		$this->assertCount(1, $result['entries']);
		$entry = $result['entries'][0];
		$this->assertSame('IMP-' . substr(hash('sha256', 'src:adm:mutation:42'), 0, 12), $entry['journalNumber']);
		$this->assertSame('2026-11-03', $entry['entryDate']);
		$this->assertSame('Invoice 2026-001', $entry['description']);
		$this->assertSame('manual', $entry['journalType']);
		$this->assertSame('import', $entry['sourceApp']);
		$this->assertSame('not-required', $entry['approvalState']);
		$this->assertSame('adm-1', $entry['administrationId']);
		$this->assertSame('draft', $entry['state']);
		$this->assertSame('src:adm:mutation:42', $entry['sourceRef']);
		$this->assertSame(str_repeat('a', 64), $entry['sourceHash']);
		$this->assertSame(['8000', '1510', '1300'], array_column($entry['lines'], 'accountNumber'));
		$this->assertSame([100.0, 21.0, 121.0], array_column($entry['lines'], 'amount'));
	}

	/**
	 * Without a source reference the journal number is derived from the batch and the transaction.
	 *
	 * @return void
	 */
	public function testWithoutASourceRefTheNumberFollowsBatchAndTransaction(): void {
		$result = $this->builder()->entries(self::batch([self::invoiceSent('')]));

		$this->assertSame('IMP-' . substr(hash('sha256', 'batch-1:42'), 0, 12), $result['entries'][0]['journalNumber']);
	}

	/**
	 * Entity rows from the register are read through jsonSerialize.
	 *
	 * @return void
	 */
	public function testEntityRowsAreRead(): void {
		$result = $this->builder(self::VAT_CODES, true)->entries(self::batch([self::invoiceSent()]));

		$this->assertSame([], $result['findings']);
		$this->assertSame(['8000', '1510', '1300'], array_column($result['entries'][0]['lines'], 'accountNumber'));
	}

	/**
	 * Another administration's VAT code does not apply, so the shared unlinked one cannot book the VAT.
	 *
	 * @return void
	 */
	public function testAnotherAdministrationsVatCodeDoesNotApply(): void {
		$codes = self::VAT_CODES;
		$codes[1]['administrationId'] = 'adm-2';

		$result = $this->builder($codes)->entries(self::batch([self::invoiceSent()]));

		$this->assertSame([], $result['entries']);
		$this->assertSame(['booking-not-bookable'], array_column($result['findings'], 'code'));
	}

	/**
	 * A batch without staged transactions books nothing.
	 *
	 * @return void
	 */
	public function testABatchWithoutTransactionsBooksNothing(): void {
		$this->assertSame(['entries' => [], 'findings' => []], $this->builder([])->entries(['id' => 'batch-1']));
	}

	/**
	 * Each staged ledger is indexed to its mapped target account.
	 *
	 * @return void
	 */
	public function testTheIndexJoinsLedgersToTheirTargetAccounts(): void {
		$this->assertSame(
			['src:ledger:1300' => '1300', 'src:ledger:8000' => '8000', 'src:ledger:1500' => '1510'],
			LedgerAccountIndex::fromBatch(self::batch([]))
		);
	}

	/**
	 * A ledger without identity, or whose code has no (or a blank) target, is left out.
	 *
	 * @return void
	 */
	public function testUnmappedOrAnonymousLedgersAreLeftOut(): void {
		$batch = [
			'mappings' => [
				['sourceCode' => '1300', 'targetAccount' => ' 1300 '],
				['sourceCode' => '8000', 'targetAccount' => '  '],
				['sourceCode' => '4000'],
			],
			'stagingPayload' => [
				'ledgerAccounts' => [
					['code' => '1300', 'sourceRef' => 'src:ledger:1300'],
					['code' => '1300'],
					['code' => '8000', 'sourceRef' => 'src:ledger:8000'],
					['code' => '4000', 'sourceRef' => 'src:ledger:4000'],
					['code' => '9999', 'sourceRef' => 'src:ledger:9999'],
				],
			],
		];

		$this->assertSame(['src:ledger:1300' => '1300'], LedgerAccountIndex::fromBatch($batch));
		$this->assertSame([], LedgerAccountIndex::fromBatch([]));
	}
}
