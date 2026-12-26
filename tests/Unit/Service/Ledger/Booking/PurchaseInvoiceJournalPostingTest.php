<?php

/**
 * Golden parity of the journal posting path against the APInvoice mapper, per account and VAT stamp.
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

use OCA\Shillinq\Lifecycle\Action\MaterialiseGlTransactionAction;
use OCA\Shillinq\Service\Ledger\Booking\AccountLedgers;
use OCA\Shillinq\Service\Ledger\Booking\BookingConfiguration;
use OCA\Shillinq\Service\Ledger\Booking\BookingContext;
use OCA\Shillinq\Service\Ledger\Booking\BookingJournal;
use OCA\Shillinq\Service\Ledger\Booking\BookingType;
use OCA\Shillinq\Service\Ledger\Booking\DeductibleShareRows;
use OCA\Shillinq\Service\Ledger\Booking\InvoicePostingFrame;
use OCA\Shillinq\Service\Ledger\Booking\JournalBalance;
use OCA\Shillinq\Service\Ledger\Booking\JournalPostingRows;
use OCA\Shillinq\Service\Ledger\Booking\JournalPostings;
use OCA\Shillinq\Service\Ledger\Booking\PurchaseInvoiceBooking;
use OCA\Shillinq\Service\Ledger\Booking\PurchaseInvoiceJournalPosting;
use OCA\Shillinq\Service\Ledger\Booking\StatedVatAllocation;
use OCA\Shillinq\Service\Ledger\Booking\VatCodeTable;
use OCA\Shillinq\Service\Ledger\DeductibleShareSplitter;
use OCA\Shillinq\Service\Ledger\PurchaseCostRows;
use OCA\Shillinq\Service\Vat\VatLineStamper;
use OCA\Shillinq\Support\Cents;
use OCA\Shillinq\Support\RegisterSlug;
use OCA\Shillinq\Tests\Unit\Service\Support\InMemoryObjectServiceStub;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use ReflectionMethod;
use RuntimeException;

/**
 * An APInvoice declared `booking: journal` posts the same amount on every
 * account, and under every VAT stamp, as the mapper: two tariffs, rounding,
 * reverse charge, a private share by account and by line, and a credit note.
 * The rows carry cents for the foreign-currency step that follows.
 *
 * @spec openspec/changes/ledger-booking-types/tasks.md#task-8
 */
#[CoversClass(PurchaseInvoiceJournalPosting::class)]
#[CoversClass(DeductibleShareRows::class)]
#[CoversClass(JournalPostingRows::class)]
#[UsesClass(PurchaseInvoiceBooking::class)]
#[UsesClass(PurchaseCostRows::class)]
#[UsesClass(BookingContext::class)]
#[UsesClass(BookingConfiguration::class)]
#[UsesClass(AccountLedgers::class)]
#[UsesClass(BookingJournal::class)]
#[UsesClass(StatedVatAllocation::class)]
#[UsesClass(VatCodeTable::class)]
#[UsesClass(DeductibleShareSplitter::class)]
#[UsesClass(VatLineStamper::class)]
#[UsesClass(BookingType::class)]
#[UsesClass(InvoicePostingFrame::class)]
#[UsesClass(JournalBalance::class)]
#[CoversClass(JournalPostings::class)]
#[UsesClass(Cents::class)]
#[UsesClass(RegisterSlug::class)]
#[UsesClass(MaterialiseGlTransactionAction::class)]
#[UsesClass(\OCA\Shillinq\Service\Ledger\ChartRoleAccounts::class)]
final class PurchaseInvoiceJournalPostingTest extends TestCase {

	/**
	 * Invoices covering two tariffs, rounding, reverse charge, private shares and a credit note.
	 *
	 * @return array<string,array{0:array<string,mixed>}>
	 */
	public static function invoices(): array {
		$high    = ['amount' => 100, 'accountNumber' => '4100', 'taxCode' => 'high'];
		$low     = ['amount' => 10, 'accountNumber' => '4200', 'taxCode' => 'low'];
		$half    = ['amount' => 0.50, 'accountNumber' => '4100', 'taxCode' => 'high'];
		$reverse = ['amount' => 200, 'accountNumber' => '4200', 'taxCode' => 'reverse-charge-purchase', 'vatRate' => 21];
		$car     = ['amount' => 100, 'accountNumber' => '4300', 'taxCode' => 'high'];
		$odd     = ['amount' => 33.33, 'accountNumber' => '4300', 'taxCode' => 'low'];

		return [
			'two tariffs'                => [['taxAmount' => 21.90, 'totalAmount' => 131.90, 'lines' => [$high, $low]]],
			'rounding'                   => [['taxAmount' => 0.32, 'totalAmount' => 1.82, 'lines' => [$half, $half, $half]]],
			'reverse charge'             => [['taxAmount' => 21, 'totalAmount' => 321, 'lines' => [$high, $reverse]]],
			'private share by account'   => [['taxAmount' => 24, 'totalAmount' => 157.33, 'lines' => [$car, $odd]]],
			'private share by line'      => [['taxAmount' => 21, 'totalAmount' => 121, 'lines' => [['deductiblePercentage' => 25] + $high]]],
			'reverse charge, private'    => [['taxAmount' => 0, 'totalAmount' => 200, 'lines' => [['accountNumber' => '4300'] + $reverse]]],
			'credit note, private share' => [['taxAmount' => -21, 'totalAmount' => -121, 'lines' => [['amount' => -100] + $car]]],
			'without a tax code'         => [['taxAmount' => 0, 'totalAmount' => 50, 'lines' => [['amount' => 50, 'accountNumber' => '4300']]]],
		];
	}

	/**
	 * Every account and every VAT stamp ends on the same signed total on either path.
	 *
	 * @param array<string,mixed> $invoice The APInvoice.
	 *
	 * @return void
	 */
	#[DataProvider('invoices')]
	public function testTheJournalPathPostsWhatTheMapperPosts(array $invoice): void {
		$invoice += ['administrationId' => 'adm-1', 'invoiceNumber' => 'P-1', 'invoiceDate' => '2026-12-01'];
		$mapped   = $this->posting($invoice, '');
		$journal  = $this->posting($invoice, 'journal');

		$this->assertSame($mapped['header'], $journal['header']);
		$this->assertSame(self::totals($mapped['lines'], 'accountNumber'), self::totals($journal['lines'], 'accountNumber'));
		$this->assertSame(self::totals($mapped['lines'], 'stamp'), self::totals($journal['lines'], 'stamp'));
	}

	/**
	 * A 60 percent deductible car cost: 40 percent of the base and of its VAT go to the private-share account.
	 *
	 * @return void
	 */
	public function testThePrivateShareTakesItsVatOffTheInputVat(): void {
		$invoice = ['administrationId' => 'adm-1', 'invoiceNumber' => 'P-2', 'taxAmount' => 21, 'lines' => [['amount' => 100, 'accountNumber' => '4300', 'taxCode' => 'high']]];
		$rows    = $this->posting($invoice, 'journal')['lines'];

		$this->assertSame(
			['4300 debit 6000', '1230 debit 1260', '4390 debit 4840', '2000 credit 12100'],
			array_map(static fn (array $row): string => $row['accountNumber'].' '.$row['side'].' '.$row['cents'], self::sorted($rows))
		);
		$private = array_values(array_filter($rows, static fn (array $row): bool => $row['accountNumber'] === '4390'))[0];
		$this->assertSame(['nonDeductible', 'Purchase invoice P-2 (non-deductible 40%)'], [$private['taxTreatment'], $private['description']]);
		$this->assertArrayNotHasKey('deductiblePercentage', $rows[0]);
	}

	/**
	 * A reverse charge's owed row is stamped in its tariff's box and says what it is.
	 *
	 * @return void
	 */
	public function testTheOwedRowOfAReverseChargeIsStampedInItsBox(): void {
		$line  = ['amount' => 200, 'accountNumber' => '4200', 'taxCode' => 'reverse-charge-purchase', 'vatRate' => 21];
		$rows  = $this->posting(['administrationId' => 'adm-1', 'invoiceNumber' => 'P-3', 'taxAmount' => 0, 'lines' => [$line]], 'journal')['lines'];
		$owed  = array_values(array_filter($rows, static fn (array $row): bool => $row['accountNumber'] === '2110'))[0];

		$this->assertSame(['credit', 4200, '4b', 'vat', 'Purchase invoice P-3 reverse-charged VAT owed'], [$owed['side'], $owed['cents'], $owed['vatReturnBox'], $owed['vatAmountKind'], $owed['description']]);
	}

	/**
	 * VAT on a private share that no input VAT row can give up is refused, never left unbalanced.
	 *
	 * @return void
	 */
	public function testPrivateVatWithoutAnInputVatRowIsRefused(): void {
		$stamper = new VatLineStamper(objectService: self::objects(), register: 'shillinq');
		$shares  = new DeductibleShareSplitter(objectService: self::objects(), register: 'shillinq', administrationId: 'adm-1');
		$row     = ['accountNumber' => '4300', 'side' => 'debit', 'cents' => 10000, 'vatTariffCode' => 'high', 'vatAmountKind' => 'base'];

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('840 cents of VAT on a private share have no input VAT row to come off.');
		(new DeductibleShareRows($shares, $stamper))->rows([$row, ['accountNumber' => '2000', 'side' => 'credit', 'cents' => 10000, 'subLedgerType' => 'ap']]);
	}

	/**
	 * The action's APInvoice posting on the declared path.
	 *
	 * @param array<string,mixed> $invoice The APInvoice.
	 * @param string              $booking The declared booking path.
	 *
	 * @return array{header:array<string,mixed>,lines:list<array<string,mixed>>}
	 */
	private function posting(array $invoice, string $booking): array {
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(static fn (string $app, string $key, string $default = ''): string => $default);
		$action = new MaterialiseGlTransactionAction(self::objects(), $appConfig, $this->createMock(LoggerInterface::class));

		return (new ReflectionMethod($action, 'declaredPosting'))->invoke($action, $invoice, ['schema' => 'APInvoice', 'sourceId' => 'ap-1', 'booking' => $booking]);
	}

	/**
	 * Accounts (one 60 percent deductible, one with only a private-share account), tariffs and linked input VAT codes.
	 *
	 * @return InMemoryObjectServiceStub
	 */
	private static function objects(): InMemoryObjectServiceStub {
		$account = static fn (string $number, array $extra = []): array => ['id' => 'led-'.$number, 'accountNumber' => $number, 'administrationId' => 'adm-1'] + $extra;
		$code    = static fn (string $code, string $tariff, int $rate): array => ['code' => $code, 'tariffCode' => $tariff, 'direction' => 'input', 'rate' => $rate, 'ledgerId' => 'led-1230'];
		$data    = [
			'Account'   => [
				$account('2000'), $account('1230'), $account('2110'), $account('4200'), $account('4390'),
				$account('4100', ['privateShareAccountNumber' => '4390']),
				$account('4300', ['deductiblePercentage' => 60, 'privateShareAccountNumber' => '4390']),
			],
			'VatCode'   => [
				$code('high-purchases', 'high', 21), $code('low-purchases', 'low', 9),
				['reverseCharge' => true, 'reverseChargeLedgerId' => 'led-2110'] + $code('eu-services', 'reverse-charge-purchase', 21),
			],
			'VatTariff' => [
				['id' => 't1', 'code' => 'high', 'rate' => 21, 'section' => '1a'],
				['id' => 't2', 'code' => 'low', 'rate' => 9, 'section' => '1b'],
				['id' => 't3', 'code' => 'reverse-charge-purchase', 'reverseCharge' => true, 'rate' => 0, 'section' => '4b'],
			],
		];

		return new InMemoryObjectServiceStub(data: $data, findAllRendersEntities: true);
	}

	/**
	 * Rows sorted by account number and side, for a stable comparison.
	 *
	 * @param list<array<string,mixed>> $rows The posting rows.
	 *
	 * @return list<array<string,mixed>>
	 */
	private static function sorted(array $rows): array {
		$order = ['4300' => 0, '1230' => 1, '4390' => 2, '2000' => 3];
		usort($rows, static fn (array $a, array $b): int => (($order[$a['accountNumber']] ?? 9) <=> ($order[$b['accountNumber']] ?? 9)));

		return $rows;
	}

	/**
	 * Signed cents per account number, or per VAT tariff, amount kind and return box.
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
				$key = ($line['vatTariffCode'] ?? '-').'|'.($line['vatAmountKind'] ?? '-').'|'.($line['vatReturnBox'] ?? '-');
			}

			$signed       = ($line['side'] === 'credit') ? -(int) $line['cents'] : (int) $line['cents'];
			$totals[$key] = (($totals[$key] ?? 0) + $signed);
		}

		ksort($totals);

		return array_filter($totals);
	}
}
