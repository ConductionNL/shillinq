<?php

/**
 * shillinq's part of the Conduction example set: a year of monthly invoices and
 * payments (and the year before) for the commercial dashboard.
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
 * @spec openspec/changes/archive/2026-12-16-commercial-invoice-facts/tasks.md (task 4.1)
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Settings;

use PHPUnit\Framework\TestCase;

/**
 * Reads the shipped conduction example-set fragment from disk.
 */
class ConductionInvoicesExampleSetTest extends TestCase {

	private const FRAGMENT = __DIR__ . '/../../../lib/Settings/example-sets/conduction.json';

	/**
	 * The fragment's objects by key.
	 *
	 * @return array<string, array<string, mixed>> The objects
	 */
	private static function objects(): array {
		self::assertFileExists(filename: self::FRAGMENT);
		$fragment = json_decode((string)file_get_contents(self::FRAGMENT), true);
		self::assertSame(expected: 'conduction', actual: $fragment['set']);
		$byKey = [];
		foreach ($fragment['objects'] as $object) {
			$byKey[$object['key']] = $object;
		}

		return $byKey;
	}//end objects()

	/**
	 * The objects of one schema.
	 *
	 * @param string $schema The schema name.
	 *
	 * @return array<string, array<string, mixed>> The objects by key
	 */
	private static function ofSchema(string $schema): array {
		return array_filter(self::objects(), fn (array $o): bool => $o['schema'] === $schema);
	}//end ofSchema()

	/**
	 * Every contract client invoices once a month, 24 months back for the oldest,
	 * so this year compares with last year; dates use the month anchors.
	 *
	 * @return void
	 */
	public function testEveryClientIsInvoicedMonthlyOverTwoYears(): void {
		$zuiddrecht = array_filter(
			self::ofSchema(schema: 'ARInvoice'),
			fn (string $key): bool => str_starts_with($key, 'cd-invoice-zuiddrecht-'),
			ARRAY_FILTER_USE_KEY
		);
		$this->assertCount(expectedCount: 24, haystack: $zuiddrecht);

		foreach (self::ofSchema(schema: 'ARInvoice') as $key => $invoice) {
			$data = $invoice['data'];
			$this->assertMatchesRegularExpression(pattern: '/^\{\{date:m-\d{1,2}\+0\}\}$/', string: $data['invoiceDate'], message: $key);
			$this->assertMatchesRegularExpression(pattern: '/^\{\{month:m-\d{1,2}\}\}$/', string: $data['periodId'], message: $key);
			$this->assertEqualsWithDelta(expected: $data['netAmount'] * 1.21, actual: $data['grossAmount'], delta: 0.01, message: $key);
			$required = ['customerId', 'administrationId', 'invoiceDate', 'dueDate', 'grossAmount', 'netAmount', 'currency', 'periodId', 'lifecycleState'];
			foreach ($required as $field) {
				$this->assertArrayHasKey(key: $field, array: $data, message: $key);
			}
		}
	}//end testEveryClientIsInvoicedMonthlyOverTwoYears()

	/**
	 * Past invoices are paid with a Payment and carry paidAt; the install
	 * month's are issued, except Noorderwaard's, which is paid on its day
	 * (boards commonground/PtStart "Laatste factuur ... Betaald" and
	 * PtInvoices "alles betaald"); one invoice is overdue so the dashboard
	 * shows it.
	 *
	 * @return void
	 */
	public function testPaymentsSettleThePastAndOneInvoiceIsOverdue(): void {
		$objects = self::objects();
		$states  = [];
		foreach (self::ofSchema(schema: 'ARInvoice') as $key => $invoice) {
			$state = $invoice['data']['lifecycleState'];
			$states[$state] = (($states[$state] ?? 0) + 1);
			$payment = $objects[str_replace('cd-invoice-', 'cd-payment-', $key)] ?? null;
			if ($state === 'paid') {
				$this->assertNotNull(actual: $payment, message: $key);
				$this->assertSame(expected: '{{object:' . $key . '.id}}', actual: $payment['data']['linkedInvoiceId']);
				$this->assertSame(expected: $invoice['data']['grossAmount'], actual: $payment['data']['amount']);
				$this->assertArrayHasKey(key: 'paidAt', array: $invoice['data']);
				$this->assertSame(expected: 0, actual: $invoice['data']['amountDue']);
				continue;
			}

			$this->assertNull(actual: $payment, message: $key);
			$this->assertArrayNotHasKey(key: 'paidAt', array: $invoice['data'], message: $key);
		}

		$this->assertSame(expected: 4, actual: $states['issued']);
		$this->assertSame(expected: 'paid', actual: $objects['cd-invoice-noorderwaard-m-0']['data']['lifecycleState']);
		$this->assertSame(expected: 1, actual: $states['overdue']);
		$this->assertSame(expected: 'overdue', actual: $objects['cd-invoice-hoekschewaard-m-2']['data']['lifecycleState']);
	}//end testPaymentsSettleThePastAndOneInvoiceIsOverdue()

	/**
	 * Every invoice carries its contract's lines (board commonground/PtInvoices
	 * reads the Omschrijving column from the line names), and the lines add up
	 * to the invoice's net amount.
	 *
	 * @return void
	 */
	public function testEveryInvoiceCarriesLinesThatAddUpToItsNetAmount(): void {
		foreach (self::ofSchema(schema: 'ARInvoice') as $key => $invoice) {
			$data = $invoice['data'];
			$this->assertNotEmpty(actual: $data['invoiceLines'] ?? [], message: $key);
			$sum = 0.0;
			foreach ($data['invoiceLines'] as $line) {
				$this->assertNotSame(expected: '', actual: $line['itemName'], message: $key);
				$this->assertEqualsWithDelta(expected: $line['quantity'] * $line['netPrice'], actual: $line['netAmount'], delta: 0.001, message: $key);
				$sum += $line['netAmount'];
			}

			$this->assertEqualsWithDelta(expected: $data['netAmount'], actual: $sum, delta: 0.001, message: $key);
		}

		$noorderwaard = self::objects()['cd-invoice-noorderwaard-m-8']['data']['invoiceLines'];
		$this->assertSame(expected: ['Licenties pakket Gemeente', '2 TB extra opslag'], actual: array_column($noorderwaard, 'itemName'));
	}//end testEveryInvoiceCarriesLinesThatAddUpToItsNetAmount()

	/**
	 * Noorderwaard's subscription bills what its invoices bill and records what
	 * it contracted, so the portal can measure the environment against it
	 * (board commonground/PtStart: '8 licenties vrij', 'van 2 TB').
	 *
	 * @return void
	 */
	public function testNoorderwaardsSubscriptionCarriesItsContractedSeatsAndStorage(): void {
		$objects      = self::objects();
		$subscription = $objects['cd-subscription-noorderwaard'];
		$this->assertSame(expected: 'RecurringInvoiceProfile', actual: $subscription['schema']);

		$data = $subscription['data'];
		$this->assertSame(expected: '{{object:cd-customer-noorderwaard.id}}', actual: $data['customerMasterId']);
		$this->assertSame(expected: 'active', actual: $data['status']);
		$this->assertSame(expected: 420, actual: $data['contractedSeats']);
		$this->assertSame(expected: 2000000000000, actual: $data['contractedStorageBytes']);

		$invoiceLines = $objects['cd-invoice-noorderwaard-m-0']['data']['invoiceLines'];
		$this->assertSame(expected: array_column($invoiceLines, 'quantity'), actual: array_column($data['lines'], 'quantity'));
		$this->assertSame(expected: array_column($invoiceLines, 'netPrice'), actual: array_column($data['lines'], 'unitPrice'));
	}//end testNoorderwaardsSubscriptionCarriesItsContractedSeatsAndStorage()

	/**
	 * Every contract client's customer carries its pipelinq client's id in
	 * externalReference, found by a lookup on the client's customer number, so a
	 * portal account linked to the client reads that client's invoices.
	 *
	 * @return void
	 */
	public function testEveryCustomerCarriesItsPipelinqClientsId(): void {
		$customers = self::ofSchema(schema: 'CustomerMaster');
		$this->assertCount(expectedCount: 5, haystack: $customers);

		foreach ($customers as $key => $customer) {
			$name = substr(string: $key, offset: strlen(string: 'cd-customer-'));
			$this->assertCount(expectedCount: 1, haystack: $customer['lookups'], message: $key . ' has one lookup');
			$lookup = array_values(array: $customer['lookups'])[0];
			$this->assertSame(expected: 'pipelinq', actual: $lookup['register'], message: $key);
			$this->assertSame(expected: 'client', actual: $lookup['schema'], message: $key);
			$this->assertSame(
				expected: ['customerNumber' => '{{cast:' . $name . '.identifier}}'],
				actual: $lookup['where'],
				message: $key
			);
			$this->assertSame(
				expected: '{{lookup:' . array_key_first(array: $customer['lookups']) . '}}',
				actual: $customer['data']['externalReference'],
				message: $key
			);
		}
	}//end testEveryCustomerCarriesItsPipelinqClientsId()
}//end class
