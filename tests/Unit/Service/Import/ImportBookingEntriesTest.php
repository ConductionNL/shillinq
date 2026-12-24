<?php

/**
 * Tests for ImportBookingEntries.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Service\Import
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://shillinq.app
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Service\Import;

use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\Shillinq\Service\Import\ImportBookingEntries;
use OCA\Shillinq\Service\RegisterLocation;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * A batch's staged bookings become draft journal entries with a stable journal number.
 */
#[CoversClass(ImportBookingEntries::class)]
#[UsesClass(\OCA\Shillinq\Service\Import\LedgerAccountIndex::class)]
#[UsesClass(\OCA\Shillinq\Service\Import\SourceRefLedger::class)]
#[UsesClass(\OCA\Shillinq\Service\Import\ImportPostingPayloads::class)]
#[UsesClass(\OCA\Shillinq\Service\Ledger\Booking\BookingJournal::class)]
#[UsesClass(\OCA\Shillinq\Service\Ledger\Booking\BookingType::class)]
#[UsesClass(\OCA\Shillinq\Service\Ledger\Booking\JournalBalance::class)]
#[UsesClass(\OCA\Shillinq\Service\Ledger\Booking\StagedBookings::class)]
#[UsesClass(\OCA\Shillinq\Service\Ledger\Booking\UnbalancedJournalException::class)]
#[UsesClass(\OCA\Shillinq\Service\Ledger\Booking\VatCodeTable::class)]
#[UsesClass(\OCA\Shillinq\Service\Ledger\Booking\VatSplit::class)]
final class ImportBookingEntriesTest extends TestCase {

	/**
	 * The service under test over a register holding the given VAT code rows.
	 *
	 * @param list<mixed> $rows The VatCode rows the register answers.
	 *
	 * @return ImportBookingEntries
	 */
	private function bookings(array $rows): ImportBookingEntries {
		$register = $this->createMock(ObjectServiceInterface::class);
		$register->method('setRegister')->willReturnSelf();
		$register->method('setSchema')->willReturnSelf();
		$register->method('findAll')->willReturn($rows);
		$location = $this->createMock(RegisterLocation::class);
		$location->method('getRegisterSlug')->willReturn('shillinq');

		return new ImportBookingEntries(objectService: $register, registerLocation: $location);
	}//end bookings()

	/**
	 * A batch with one staged invoice of 100.00 excluding 21% VAT.
	 *
	 * @param string $sourceRef The transaction's source reference.
	 *
	 * @return array<string,mixed>
	 */
	private static function batch(string $sourceRef): array {
		return [
			'id'               => 'batch-1',
			'administrationId' => 'adm-1',
			'mappings'         => [
				['sourceCode' => '1300', 'targetAccount' => '1300'],
				['sourceCode' => '8000', 'targetAccount' => '8000'],
				['sourceCode' => '1500', 'targetAccount' => '1500'],
			],
			'stagingPayload'   => [
				'ledgerAccounts' => [
					['sourceRef' => 'src:ledger:1300', 'code' => '1300'],
					['sourceRef' => 'src:ledger:8000', 'code' => '8000'],
					['sourceRef' => 'src:ledger:1500', 'code' => '1500'],
				],
				'journals'       => [
					[
						'journalId'    => 'memo',
						'transactions' => [
							[
								'transactionId' => '42',
								'date'          => '2026-11-03T00:00:00',
								'description'   => 'Invoice 2026-001',
								'sourceRef'     => $sourceRef,
								'hash'          => 'abc',
								'booking'       => [
									'type'         => 2,
									'mainLedgerId' => 'src:ledger:1300',
									'inExVat'      => 'ex',
									'lines'        => [['ledgerId' => 'src:ledger:8000', 'amount' => 10000, 'vatCode' => 'high-sales']],
								],
							],
						],
					],
				],
			],
		];
	}//end batch()

	/**
	 * The shared VAT code row and the batch's own row both apply, a foreign administration's does not.
	 *
	 * @return void
	 */
	public function testSharedAndOwnVatCodesBookTheInvoice(): void {
		$shared  = ['code' => 'high-sales', 'rate' => 21, 'direction' => 'output', 'ledgerId' => 'src:ledger:1500', 'administrationId' => ''];
		$foreign = ['code' => 'high-sales', 'rate' => 9, 'direction' => 'output', 'ledgerId' => 'src:ledger:1500', 'administrationId' => 'adm-2'];
		$entity  = new class (['code' => 'zero', 'rate' => 0, 'direction' => 'none', 'administrationId' => 'adm-1']) {
			public function __construct(private readonly array $data) {
			}

			public function jsonSerialize(): array {
				return $this->data;
			}
		};

		$result = $this->bookings(rows: [$shared, $foreign, $entity])->entries(batch: self::batch(sourceRef: 'src:adm:mutation:42'));

		$this->assertSame([], $result['findings']);
		$this->assertCount(1, $result['entries']);
		$entry = $result['entries'][0];
		$this->assertSame('draft', $entry['state']);
		$this->assertSame('manual', $entry['journalType']);
		$this->assertSame('adm-1', $entry['administrationId']);
		$this->assertSame('2026-11-03', $entry['entryDate']);
		$this->assertSame('IMP-' . substr(hash('sha256', 'src:adm:mutation:42'), 0, 12), $entry['journalNumber']);
		$this->assertCount(3, $entry['lines']);
	}//end testSharedAndOwnVatCodesBookTheInvoice()

	/**
	 * A booking without a source reference gets a journal number from the batch and transaction.
	 *
	 * @return void
	 */
	public function testJournalNumberFallsBackToBatchAndTransaction(): void {
		$shared = ['code' => 'high-sales', 'rate' => 21, 'direction' => 'output', 'ledgerId' => 'src:ledger:1500'];

		$result = $this->bookings(rows: [$shared])->entries(batch: self::batch(sourceRef: ''));

		$this->assertSame('IMP-' . substr(hash('sha256', 'batch-1:42'), 0, 12), $result['entries'][0]['journalNumber']);
	}//end testJournalNumberFallsBackToBatchAndTransaction()
}//end class
