<?php

/**
 * Golden parity of the journal posting path against the ARInvoice mapper, per account and VAT stamp.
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
 * @spec openspec/changes/ledger-booking-types/tasks.md#task-8
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Service\Ledger\Booking;

use DomainException;
use OCA\Shillinq\Lifecycle\Action\MaterialiseGlTransactionAction;
use OCA\Shillinq\Service\Ledger\Booking\AccountLedgers;
use OCA\Shillinq\Service\Ledger\Booking\BookingConfiguration;
use OCA\Shillinq\Service\Ledger\Booking\BookingJournal;
use OCA\Shillinq\Service\Ledger\Booking\JournalPostingRows;
use OCA\Shillinq\Service\Ledger\Booking\JournalPostings;
use OCA\Shillinq\Service\Ledger\Booking\SalesInvoiceBooking;
use OCA\Shillinq\Service\Ledger\Booking\SalesInvoiceJournalPosting;
use OCA\Shillinq\Service\Ledger\Booking\StatedVatAllocation;
use OCA\Shillinq\Service\Ledger\Booking\VatCodeTable;
use OCA\Shillinq\Service\Vat\VatLineStamper;
use OCA\Shillinq\Tests\Unit\Service\Support\InMemoryObjectServiceStub;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use ReflectionMethod;

/**
 * An ARInvoice declared `booking: journal` posts the same amount on every
 * account, and under every VAT stamp, as the mapper; the rows carry cents
 * for the foreign-currency step that follows.
 *
 * @spec openspec/changes/ledger-booking-types/tasks.md#task-8
 */
#[CoversClass(SalesInvoiceJournalPosting::class)]
#[CoversClass(JournalPostingRows::class)]
#[CoversClass(BookingConfiguration::class)]
#[CoversClass(AccountLedgers::class)]
#[CoversClass(JournalPostings::class)]
#[UsesClass(SalesInvoiceBooking::class)]
#[UsesClass(BookingJournal::class)]
#[UsesClass(StatedVatAllocation::class)]
#[UsesClass(VatCodeTable::class)]
#[UsesClass(VatLineStamper::class)]
#[UsesClass(\OCA\Shillinq\Lifecycle\Action\MaterialiseGlTransactionAction::class)]
#[UsesClass(\OCA\Shillinq\Service\Ledger\Booking\BookingType::class)]
#[UsesClass(\OCA\Shillinq\Service\Ledger\Booking\JournalBalance::class)]
#[UsesClass(\OCA\Shillinq\Support\Cents::class)]
#[UsesClass(\OCA\Shillinq\Support\RegisterSlug::class)]
final class SalesInvoiceJournalPostingTest extends TestCase {

	/**
	 * The invoices of the booking parity test.
	 *
	 * @return array<string,array{0:array<string,mixed>}>
	 */
	public static function invoices(): array {
		return SalesInvoiceParityTest::invoices();
	}

	/**
	 * Every account and every VAT stamp ends on the same signed total on either path.
	 *
	 * @param array<string,mixed> $invoice The ARInvoice.
	 *
	 * @return void
	 */
	#[DataProvider('invoices')]
	public function testTheJournalPathPostsWhatTheMapperPosts(array $invoice): void {
		$invoice += ['administrationId' => 'adm-1', 'invoiceNumber' => 'F-1', 'invoiceDate' => '2026-12-01'];
		$mapped   = $this->posting($invoice, '');
		$journal  = $this->posting($invoice, 'journal');

		$this->assertSame($mapped['header'], $journal['header']);
		$this->assertSame(self::totals($mapped['lines'], 'accountNumber'), self::totals($journal['lines'], 'accountNumber'));
		if (($invoice['invoiceLines'] ?? []) !== []) {
			$this->assertSame(self::totals($mapped['lines'], 'stamp'), self::totals($journal['lines'], 'stamp'));
		}
	}

	/**
	 * An invoice without lines is stamped with its breakdown's tariff, where the mapper leaves it out of the VAT return.
	 *
	 * @return void
	 */
	public function testAnInvoiceWithoutLinesIsStampedFromItsBreakdown(): void {
		$invoice = ['administrationId' => 'adm-1', 'netAmount' => 100, 'vatAmount' => 21, 'grossAmount' => 121, 'vatBreakdown' => [['category' => 'S', 'rate' => 21, 'taxAmount' => 21]]];

		$this->assertSame([], self::totals($this->posting($invoice, '')['lines'], 'stamp'));
		$this->assertSame(['-|-' => 12100, 'high|base' => -10000, 'high|vat' => -2100], self::totals($this->posting($invoice, 'journal')['lines'], 'stamp'));
	}

	/**
	 * A generated VAT line gets the VAT ledger's number, the label and its code's VAT stamp.
	 *
	 * @return void
	 */
	public function testAVatLineIsNamedAfterItsLedgerAndCode(): void {
		$rows = $this->posting(['administrationId' => 'adm-1', 'invoiceNumber' => 'F-2', 'vatAmount' => 21, 'invoiceLines' => [['netAmount' => 100, 'vatCategory' => 'S', 'vatRate' => 21]]], 'journal')['lines'];
		$vat  = array_values(array_filter($rows, static fn (array $row): bool => ($row['vatCode'] ?? '') === 'high-sales'));

		$this->assertCount(1, $vat);
		$this->assertSame(['2110', 'credit', 2100, 'Sales invoice F-2 VAT', 'high', 'vat'], [$vat[0]['accountNumber'], $vat[0]['side'], $vat[0]['cents'], $vat[0]['description'], $vat[0]['vatTariffCode'], $vat[0]['vatAmountKind']]);
		$this->assertArrayNotHasKey('amount', $vat[0]);
	}

	/**
	 * A ledger identity no account has is refused, never given a guessed number.
	 *
	 * @return void
	 */
	public function testAnUnknownLedgerIdentityIsRefused(): void {
		$this->expectException(DomainException::class);
		$this->expectExceptionMessage('No account has identity led-9999.');

		(new AccountLedgers([['id' => 'led-1100', 'accountNumber' => '1100']]))->accountNumberOf('led-9999');
	}

	/**
	 * A tariff whose only code waits for its VAT ledger is refused naming that code, where the mapper would post it (task 8.3c3d2).
	 *
	 * @e2e bookkeeping-journal-entries::an-issued-invoice-on-an-unlinked-code-is-refused-naming-it
	 *
	 * @return void
	 */
	public function testAnInvoiceOnAnUnlinkedCodeIsRefusedNamingTheCode(): void {
		$this->expectException(\InvalidArgumentException::class);
		$this->expectExceptionMessage('VAT code high-sales applies tariff "high" for output but is not linked to a VAT ledger yet');

		$this->posting(['administrationId' => 'adm-3', 'vatAmount' => 21, 'invoiceLines' => [['netAmount' => 100, 'vatCategory' => 'S', 'vatRate' => 21]]], 'journal');
	}

	/**
	 * The ARInvoice `issue` declaration posts through the booking journal.
	 *
	 * @return void
	 */
	public function testTheIssueDeclarationSaysBookingJournal(): void {
		$fragment = json_decode((string) file_get_contents(__DIR__.'/../../../../../lib/Settings/register.d/add-shillinq-bookkeeping-compliance.json'), true);
		$actions  = $fragment['components']['schemas']['ARInvoice']['x-openregister-lifecycle']['transitions']['issue']['actions'];
		$posting  = array_values(array_filter($actions, static fn (array $action): bool => str_ends_with((string) $action['action'], 'MaterialiseGlTransactionAction')));

		$this->assertCount(1, $posting);
		$this->assertSame('journal', $posting[0]['actionParameters']['booking']);
	}

	/**
	 * Another administration's accounts and VAT codes are not read.
	 *
	 * @return void
	 */
	public function testOnlyTheInvoicesAdministrationIsRead(): void {
		$configuration = new BookingConfiguration(self::objects(), 'shillinq');

		$this->assertSame(['high-sales', 'low-sales'], array_keys($configuration->vatCodes('adm-1')));
		$this->assertSame(['high-sales', 'low-sales', 'own-sales'], array_keys($configuration->vatCodes('adm-2')));
		$this->assertSame('led-1100', $configuration->ledgers('adm-1')->ledgerIdOf('1100'));
		$this->assertSame(['high-sales'], array_keys($configuration->vatTable('adm-3')['awaitingLink']));
	}

	/**
	 * The action's ARInvoice posting on the declared path.
	 *
	 * @param array<string,mixed> $invoice The ARInvoice.
	 * @param string              $booking The declared booking path.
	 *
	 * @return array{header:array<string,mixed>,lines:list<array<string,mixed>>}
	 */
	private function posting(array $invoice, string $booking): array {
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(static fn (string $app, string $key, string $default = ''): string => $default);
		$action = new MaterialiseGlTransactionAction(self::objects(), $appConfig, $this->createMock(LoggerInterface::class));

		return (new ReflectionMethod($action, 'declaredPosting'))->invoke($action, $invoice, ['schema' => 'ARInvoice', 'sourceId' => 'inv-1', 'booking' => $booking]);
	}

	/**
	 * Accounts and VAT codes of two administrations, plus shared defaults.
	 *
	 * @return InMemoryObjectServiceStub
	 */
	private static function objects(): InMemoryObjectServiceStub {
		$account = static fn (string $number, string $administration = 'adm-1'): array => ['id' => 'led-'.$number, 'accountNumber' => $number, 'administrationId' => $administration];
		$code    = static fn (string $code, string $tariff, int $rate): array => ['code' => $code, 'tariffCode' => $tariff, 'direction' => 'output', 'rate' => $rate, 'ledgerId' => 'led-2110'];
		$data    = [
			'Account' => [$account('1100'), $account('8000'), $account('2110'), $account('2310'), $account('1100', 'adm-2'), $account('1100', 'adm-3'), $account('8000', 'adm-3'), $account('2110', 'adm-3')],
			'VatCode' => [$code('high-sales', 'high', 21), $code('low-sales', 'low', 9), ['administrationId' => 'adm-2'] + $code('own-sales', 'high', 21), ['administrationId' => 'adm-3', 'ledgerId' => null] + $code('high-sales', 'high', 21)],
		];

		return new InMemoryObjectServiceStub(data: $data, findAllRendersEntities: true);
	}

	/**
	 * Signed cents per account number, or per VAT tariff and amount kind.
	 *
	 * @param list<array<string,mixed>> $lines The posting rows.
	 * @param string                    $by    `accountNumber` or `stamp`.
	 *
	 * @return array<string,int>
	 */
	private static function totals(array $lines, string $by): array {
		$totals = [];
		foreach ($lines as $line) {
			$key = (string) ($line['accountNumber'] ?? '');
			if ($by === 'stamp') {
				$key = ($line['vatTariffCode'] ?? '-').'|'.($line['vatAmountKind'] ?? '-');
			}

			$signed       = ($line['side'] === 'credit') ? -(int) $line['cents'] : (int) $line['cents'];
			$totals[$key] = (($totals[$key] ?? 0) + $signed);
		}

		ksort($totals);

		return array_filter($totals);
	}
}
