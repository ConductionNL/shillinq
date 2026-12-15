<?php

/**
 * Unit tests for BillableInvoiceRecords.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/invoice-from-time-and-expense/spec.md#requirement-invoice-generation-service
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Service;

use OCA\Shillinq\Request\InvoiceGenerationRequest;
use OCA\Shillinq\Service\BillableInvoiceRecords;
use OCA\Shillinq\Service\InvoiceDraft;
use OCA\Shillinq\Service\Tax\VatTariffResolver;
use OCA\Shillinq\Service\VATCalculationService;
use OCA\Shillinq\Tests\Unit\Service\Support\SeededVatTariffs;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * The journal's revenue account per billing model, a line without a VAT
 * tariff, and a due date that cannot be computed.
 *
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 */
#[CoversClass(BillableInvoiceRecords::class)]
#[UsesClass(InvoiceGenerationRequest::class)]
#[UsesClass(InvoiceDraft::class)]
#[UsesClass(VATCalculationService::class)]
#[UsesClass(VatTariffResolver::class)]
#[UsesClass(\OCA\Shillinq\Support\Cents::class)]
final class BillableInvoiceRecordsTest extends TestCase {
	use SeededVatTariffs;

	/**
	 * The records builder over the seeded tariffs.
	 *
	 * @return BillableInvoiceRecords
	 */
	private function records(): BillableInvoiceRecords {
		return new BillableInvoiceRecords(vat: $this->seededVat());
	}//end records()

	/**
	 * A draft for a T&M request ending on the given date.
	 *
	 * @param string $toDate The request's end date.
	 *
	 * @return InvoiceDraft
	 */
	private static function draft(string $toDate): InvoiceDraft {
		$draft = new InvoiceDraft();
		$draft->request = new InvoiceGenerationRequest(
			administrationId: 'adm-1',
			billingModel: 't_and_m',
			customerId: 'cust-a',
			fromDate: '2026-09-01',
			toDate: $toDate,
			timeEntryIds: ['te-1'],
		);
		$draft->totals = ['netCents' => 10000, 'vatCents' => 2100, 'grossCents' => 12100, 'breakdown' => []];
		$draft->invoiceId = 'inv-1';
		$draft->paymentTermDays = 14;
		return $draft;
	}//end draft()

	/**
	 * Each billing model credits its own revenue account; an unknown one the general 4000.
	 *
	 * @return void
	 */
	public function testTheJournalCreditsTheRevenueAccountOfTheBillingModel(): void {
		$expected = [
			't_and_m' => '4100',
			'fixed_fee' => '4200',
			'milestone' => '4200',
			'retainer' => '4300',
			'mixed' => '4400',
			'usage' => '4500',
			'barter' => '4000',
		];
		foreach ($expected as $model => $account) {
			$journal = $this->records()->journalFor(
				invoice: ['id' => 'inv-1', 'billingModel' => $model, 'netAmount' => 100.0, 'vatAmount' => 21.0, 'grossAmount' => 121.0]
			);

			self::assertSame(
				['accountNumber' => $account, 'debitCents' => 0, 'creditCents' => 10000, 'description' => 'Revenue'],
				$journal['postings'][1],
				$model
			);
		}
	}//end testTheJournalCreditsTheRevenueAccountOfTheBillingModel()

	/**
	 * A line that carries no tariff code records none.
	 *
	 * @return void
	 */
	public function testALineWithoutATariffRecordsNone(): void {
		$line = $this->records()->linePayload(
			draft: self::draft(toDate: '2026-09-30'),
			line: ['lineNumber' => 1, 'sourceType' => 'manual', 'description' => 'Advice', 'costAmountCents' => 10000, 'vatRate' => 21.0, 'vatTariff' => '  ']
		);

		self::assertNull($line['vatTariff']);
		self::assertSame(21.0, $line['vatAmount']);
		self::assertSame('inv-1', $line['invoiceId']);
	}//end testALineWithoutATariffRecordsNone()

	/**
	 * The due date is the invoice date plus the payment term; an invoice
	 * date that is no date is kept as the due date rather than guessed.
	 *
	 * @return void
	 */
	public function testTheDueDateFollowsThePaymentTerm(): void {
		self::assertSame('2026-10-14', $this->records()->invoicePayload(draft: self::draft(toDate: '2026-09-30'))['dueDate']);
		self::assertSame('end of term', $this->records()->invoicePayload(draft: self::draft(toDate: 'end of term'))['dueDate']);
	}//end testTheDueDateFollowsThePaymentTerm()
}//end class
