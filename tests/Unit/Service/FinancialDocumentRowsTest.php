<?php

/**
 * Unit tests for FinancialDocumentRows.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-11-24-financial-documents-on-any-object/specs/financial-documents-on-any-object/spec.md (REQ-FDO-002)
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Service;

use OCA\Shillinq\Service\FinancialDocumentRows;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The row shape of the financial documents leaf: the kind of a document, its
 * payment state and open amount, and the restricted form of a row.
 *
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 */
#[CoversClass(FinancialDocumentRows::class)]
final class FinancialDocumentRowsTest extends TestCase {

	/**
	 * The class under test.
	 *
	 * @var FinancialDocumentRows
	 */
	private FinancialDocumentRows $rows;

	/**
	 * Build the class under test.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->rows = new FinancialDocumentRows();
	}//end setUp()

	/**
	 * The kind a schema reads as, a credit note being an invoice of that type.
	 *
	 * @return array<string, array{string, array<string, mixed>, string}>
	 */
	public static function kindProvider(): array {
		return [
			'quote' => ['Quote', [], 'quote'],
			'payment request' => ['PaymentRequest', [], 'payment-request'],
			'inbound payable is a payout' => ['InboundPayable', [], 'payout'],
			'invoice' => ['ARInvoice', ['invoiceType' => 'standard'], 'invoice'],
			'invoice without a type' => ['ARInvoice', [], 'invoice'],
			'credit note' => ['ARInvoice', ['invoiceType' => 'credit-note'], 'credit-note'],
			'a credit-note type on a quote stays a quote' => ['Quote', ['invoiceType' => 'credit-note'], 'quote'],
		];
	}//end kindProvider()

	/**
	 * A document reads as the kind its schema and type say.
	 *
	 * @param string               $schema   The schema.
	 * @param array<string, mixed> $document The document.
	 * @param string               $expected The kind.
	 *
	 * @return void
	 */
	#[DataProvider('kindProvider')]
	public function testKindOfReadsTheKindFromTheSchemaAndTheInvoiceType(string $schema, array $document, string $expected): void {
		self::assertSame($expected, $this->rows->kindOf(schema: $schema, document: $document));
	}//end testKindOfReadsTheKindFromTheSchemaAndTheInvoiceType()

	/**
	 * An outstanding invoice maps its own fields and links to its page.
	 *
	 * @return void
	 */
	public function testAnOutstandingInvoiceRowCarriesItsFieldsAndItsPage(): void {
		$row = $this->rows->row(
			schema: 'ARInvoice',
			document: [
				'id' => 'a/b',
				'invoiceNumber' => 'INV-7',
				'lifecycleState' => 'sent',
				'grossAmount' => '121.00',
				'currency' => 'EUR',
				'invoiceDate' => '2026-03-01T10:00:00+00:00',
				'dueDate' => '2026-03-31',
			]
		);

		self::assertSame('invoice', $row['kind']);
		self::assertSame('INV-7', $row['number']);
		self::assertSame('sent', $row['status']);
		self::assertSame(121.0, $row['amount']);
		self::assertSame('EUR', $row['currency']);
		self::assertSame('2026-03-01', $row['issuedOn']);
		self::assertSame('2026-03-31', $row['dueOn']);
		self::assertSame('outstanding', $row['paymentState']);
		self::assertSame(121.0, $row['openAmount']);
		self::assertSame('/apps/shillinq/bookkeeping/accounts-receivable/a%2Fb', $row['path']);
		self::assertFalse($row['restricted']);
		self::assertArrayNotHasKey('requestType', $row);
	}//end testAnOutstandingInvoiceRowCarriesItsFieldsAndItsPage()

	/**
	 * The amount still due wins over the gross amount for an outstanding invoice.
	 *
	 * @return void
	 */
	public function testTheAmountDueIsTheOpenAmountWhenTheInvoiceIsPartlyPaid(): void {
		$row = $this->rows->row(
			schema: 'ARInvoice',
			document: ['id' => '1', 'lifecycleState' => 'sent', 'grossAmount' => 100, 'amountDue' => '40.5']
		);

		self::assertSame(100.0, $row['amount']);
		self::assertSame(40.5, $row['openAmount']);
	}//end testTheAmountDueIsTheOpenAmountWhenTheInvoiceIsPartlyPaid()

	/**
	 * Statuses that are settled or void owe nothing.
	 *
	 * @return array<string, array{string, array<string, mixed>, string}>
	 */
	public static function settledProvider(): array {
		return [
			'paid invoice' => ['ARInvoice', ['lifecycleState' => 'paid', 'grossAmount' => 10], 'paid'],
			'written off invoice' => ['ARInvoice', ['lifecycleState' => 'written-off', 'grossAmount' => 10], 'waived'],
			'draft invoice' => ['ARInvoice', ['lifecycleState' => 'draft', 'grossAmount' => 10], 'none'],
			'declined invoice' => ['ARInvoice', ['lifecycleState' => 'declined', 'grossAmount' => 10], 'none'],
			'captured payment request' => ['PaymentRequest', ['state' => 'captured', 'amount' => 10], 'paid'],
			'voided payment request' => ['PaymentRequest', ['state' => 'voided', 'amount' => 10], 'none'],
			'paid payout' => ['InboundPayable', ['state' => 'paid', 'amount' => 10], 'paid'],
			'rejected payout' => ['InboundPayable', ['state' => 'rejected', 'amount' => 10], 'none'],
			'quote' => ['Quote', ['status' => 'sent'], 'none'],
			'credit note' => ['ARInvoice', ['invoiceType' => 'credit-note', 'lifecycleState' => 'sent', 'grossAmount' => 10], 'none'],
		];
	}//end settledProvider()

	/**
	 * A settled, void or non-payable document has a payment state and no open amount.
	 *
	 * @param string               $schema   The schema.
	 * @param array<string, mixed> $document The document without an id.
	 * @param string               $expected The payment state.
	 *
	 * @return void
	 */
	#[DataProvider('settledProvider')]
	public function testASettledOrVoidDocumentOwesNothing(string $schema, array $document, string $expected): void {
		$row = $this->rows->row(schema: $schema, document: array_merge(['id' => 'x', 'amountDue' => 99], $document));

		self::assertSame($expected, $row['paymentState']);
		self::assertNull($row['openAmount']);
	}//end testASettledOrVoidDocumentOwesNothing()

	/**
	 * A quote has no amount; a non-numeric amount reads as no amount too.
	 *
	 * @return void
	 */
	public function testAQuoteAndANonNumericAmountReadAsNoAmount(): void {
		$quote = $this->rows->row(
			schema: 'Quote',
			document: ['id' => 'q', 'quoteNumber' => 'Q-1', 'status' => 'sent', 'acceptedAt' => '2026-02-02T00:00:00Z', 'validUntil' => '2026-03-02']
		);
		self::assertNull($quote['amount']);
		self::assertSame('Q-1', $quote['number']);
		self::assertSame('2026-02-02', $quote['issuedOn']);
		self::assertSame('2026-03-02', $quote['dueOn']);
		self::assertSame('', $quote['path']);

		$odd = $this->rows->row(schema: 'ARInvoice', document: ['id' => 'i', 'lifecycleState' => 'sent', 'grossAmount' => 'n/a']);
		self::assertNull($odd['amount']);
		self::assertNull($odd['openAmount']);
	}//end testAQuoteAndANonNumericAmountReadAsNoAmount()

	/**
	 * A payment request row also names what it asks for.
	 *
	 * @return void
	 */
	public function testAPaymentRequestRowNamesWhatItAsksFor(): void {
		$row = $this->rows->row(
			schema: 'PaymentRequest',
			document: [
				'id' => 'p',
				'paymentReference' => 'PR-1',
				'state' => 'requested',
				'amount' => 25,
				'requestType' => 'leges',
				'description' => 'Leges omgevingsvergunning',
				'requestedAt' => '2026-04-01T08:00:00Z',
				'dueAt' => '2026-04-15T08:00:00Z',
			]
		);

		self::assertSame('payment-request', $row['kind']);
		self::assertSame('leges', $row['requestType']);
		self::assertSame('Leges omgevingsvergunning', $row['description']);
		self::assertSame('outstanding', $row['paymentState']);
		self::assertSame(25.0, $row['openAmount']);
		self::assertSame('2026-04-15', $row['dueOn']);
		self::assertSame('', $row['path']);
	}//end testAPaymentRequestRowNamesWhatItAsksFor()

	/**
	 * A restricted row keeps its kind, status and payment state and blanks the rest.
	 *
	 * @return void
	 */
	public function testARestrictedRowKeepsOnlyKindStatusAndPaymentState(): void {
		$full = $this->rows->row(
			schema: 'PaymentRequest',
			document: ['id' => 'p', 'paymentReference' => 'PR-1', 'state' => 'requested', 'amount' => 25, 'currency' => 'EUR', 'description' => 'Leges']
		);
		$restricted = $this->rows->restricted($full);

		self::assertSame('payment-request', $restricted['kind']);
		self::assertSame('requested', $restricted['status']);
		self::assertSame('outstanding', $restricted['paymentState']);
		self::assertSame('p', $restricted['id']);
		self::assertSame('', $restricted['number']);
		self::assertNull($restricted['amount']);
		self::assertSame('', $restricted['currency']);
		self::assertNull($restricted['openAmount']);
		self::assertSame('', $restricted['description']);
		self::assertTrue($restricted['restricted']);

		$invoice = $this->rows->restricted($this->rows->row(schema: 'ARInvoice', document: ['id' => 'i', 'lifecycleState' => 'sent']));
		self::assertArrayNotHasKey('description', $invoice);
		self::assertSame('', $invoice['path']);
	}//end testARestrictedRowKeepsOnlyKindStatusAndPaymentState()
}//end class
