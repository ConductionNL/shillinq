<?php

/**
 * The zuidwaard example set: the finance of a fictitious installer adds up.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Settings
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec exclude example-set data integrity; no requirement covers the demo fragment
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Settings;

use PHPUnit\Framework\TestCase;

/**
 * Reads lib/Settings/example-sets/zuidwaard.json.
 */
class ZuidwaardFinanceTest extends TestCase {

	/**
	 * The set's objects by key.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private function objects(): array {
		$set = json_decode((string) file_get_contents(__DIR__.'/../../../lib/Settings/example-sets/zuidwaard.json'), true);
		$this->assertSame(expected: 'zuidwaard', actual: $set['set']);

		return array_column($set['objects'], null, 'key');
	}//end objects()

	/**
	 * The objects of one schema.
	 *
	 * @param array<string, array<string, mixed>> $objects The set's objects
	 * @param string                              $schema  The schema
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private static function of(array $objects, string $schema): array {
		return array_filter($objects, static fn (array $o): bool => $o['schema'] === $schema);
	}//end of()

	/**
	 * A sales invoice is worth its lines, with each line's VAT rate (21%, or 0% for solar panels on homes).
	 *
	 * @return void
	 */
	public function testASalesInvoiceAddsUp(): void {
		foreach (self::of(objects: $this->objects(), schema: 'ARInvoice') as $key => $invoice) {
			$data = $invoice['data'];
			$net  = array_sum(array_column($data['invoiceLines'], 'netAmount'));
			$vat  = array_sum(array_map(static fn (array $l): float => $l['netAmount'] * $l['vatRate'] / 100, $data['invoiceLines']));
			$this->assertEqualsWithDelta(expected: $net, actual: $data['netAmount'], delta: 0.001, message: $key);
			$this->assertEqualsWithDelta(expected: round($vat, 2), actual: $data['vatAmount'], delta: 0.001, message: $key);
			$this->assertEqualsWithDelta(expected: $data['netAmount'] + $data['vatAmount'], actual: $data['grossAmount'], delta: 0.001, message: $key);
			$this->assertSame(expected: 'ADM-001', actual: $data['administrationId'], message: $key);
		}
	}//end testASalesInvoiceAddsUp()

	/**
	 * Board zuidwaard/LpFinance: VvE Parkzicht's 30% instalment after mounting its solar roof, EUR 8.940 at 0% VAT,
	 * is ready to send today.
	 *
	 * @return void
	 */
	public function testParkzichtsInstalmentIsReadyToSend(): void {
		$objects = $this->objects();
		$invoice = $objects['zw-factuur-parkzicht-termijn']['data'];
		$this->assertSame(expected: '{{object:zw-debiteur-parkzicht.id}}', actual: $invoice['customerId']);
		$this->assertSame(expected: ['draft', '{{date:0}}'], actual: [$invoice['lifecycleState'], $invoice['invoiceDate']]);
		$this->assertEqualsWithDelta(expected: 8940.0, actual: $invoice['grossAmount'], delta: 0.001);
		$this->assertSame(expected: ['Z', 0], actual: [$invoice['invoiceLines'][0]['vatCategory'], $invoice['invoiceLines'][0]['vatRate']]);
	}//end testParkzichtsInstalmentIsReadyToSend()

	/**
	 * A purchase order's totals, in cents, are the sum of its lines.
	 *
	 * @return void
	 */
	public function testAPurchaseOrderIsItsLines(): void {
		$objects = $this->objects();
		$orders  = self::of(objects: $objects, schema: 'PurchaseOrder');
		$this->assertCount(expectedCount: 3, haystack: $orders);
		foreach ($orders as $key => $order) {
			$ref   = '{{object:'.$key.'.id}}';
			$lines = array_filter(self::of(objects: $objects, schema: 'PurchaseOrderLine'), static fn (array $l): bool => $l['data']['poId'] === $ref);
			$this->assertNotSame(expected: [], actual: $lines, message: $key);
			$exclVat = array_sum(array_map(static fn (array $l): int => $l['data']['lineTotal'], $lines));
			$vat     = array_sum(array_map(static fn (array $l): int => $l['data']['vatAmount'], $lines));
			$this->assertSame(expected: $exclVat, actual: $order['data']['totalExclVat'], message: $key);
			$this->assertSame(expected: $vat, actual: $order['data']['totalVat'], message: $key);
			$this->assertSame(expected: $exclVat + $vat, actual: $order['data']['totalInclVat'], message: $key);
		}
	}//end testAPurchaseOrderIsItsLines()

	/**
	 * The payment run pays the approved supplier invoice in full, on the IBAN of its supplier.
	 *
	 * @return void
	 */
	public function testThePaymentRunPaysTheApprovedInvoice(): void {
		$objects = $this->objects();
		$invoice = $objects['zw-inkoopfactuur-warmtebron-blok-a']['data'];
		$run     = $objects['zw-betaalrun-2026-49']['data'];
		$payee   = $objects['zw-leverancier-warmtebron']['data'];

		$this->assertSame(expected: 'approved', actual: $invoice['statusCode']);
		$this->assertCount(expectedCount: 1, haystack: $run['paymentLines']);
		$line = $run['paymentLines'][0];
		$this->assertSame(expected: $invoice['invoiceNumber'], actual: $line['apTransactionRef']);
		$this->assertEqualsWithDelta(expected: $invoice['totalInclVat'] / 100, actual: $line['amount'], delta: 0.001);
		$this->assertEqualsWithDelta(expected: $line['amount'], actual: $run['totalAmount'], delta: 0.001);
		$this->assertSame(expected: $payee['bankAccount']['iban'], actual: $line['creditorIban']);
		$this->assertSame(expected: $payee['bankAccount']['iban'], actual: $invoice['payeeIban']);
	}//end testThePaymentRunPaysTheApprovedInvoice()
}//end class
