<?php

/**
 * shillinq's part of the Zuiddrecht example set writes the finance records the
 * ShAsset, ShVatReturn, ShBudget, ShPaymentRun and ShPurchaseOrder boards
 * open, in the shipped default administration.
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
 * Reads the shipped example-set fragment from disk.
 */
class ExampleSetFinanceRecordsTest extends TestCase {

	private const FRAGMENT = __DIR__ . '/../../../lib/Settings/example-sets/zuiddrecht.json';

	/**
	 * The fragment's objects by key.
	 *
	 * @return array<string, array<string, mixed>> The objects
	 */
	private static function objects(): array {
		self::assertFileExists(filename: self::FRAGMENT);
		$fragment = json_decode((string)file_get_contents(self::FRAGMENT), true);
		$byKey    = [];
		foreach ($fragment['objects'] as $object) {
			$byKey[$object['key']] = $object;
		}

		return $byKey;
	}//end objects()

	/**
	 * dossiq may raise payment requests in the demo (a forfeited penalty's
	 * invoice, the leges): the set grants it payment.request through shillinq's
	 * own app config, which is the only config a fragment may set.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-24-financial-documents-on-any-object/specs/financial-documents-on-any-object/spec.md (REQ-FDO-005)
	 */
	public function testTheSetLetsDossiqRaisePaymentRequests(): void {
		$fragment = json_decode((string)file_get_contents(self::FRAGMENT), true);
		$entries = array_column(($fragment['appConfig'] ?? []), 'value', 'key');

		$this->assertArrayHasKey(key: 'paymentActionApps', array: $entries);
		$this->assertSame(expected: ['payment.request' => ['dossiq']], actual: json_decode($entries['paymentActionApps'], true));
	}//end testTheSetLetsDossiqRaisePaymentRequests()

	/**
	 * One record per board, each of the schema the board's page reads.
	 *
	 * @return void
	 */
	public function testEveryBoardHasItsRecord(): void {
		$schemas = array_map(fn (array $o): string => $o['schema'], self::objects());

		$this->assertSame(expected: 'FixedAsset', actual: $schemas['fixed-asset-vrachtwagen'] ?? null);
		$this->assertSame(expected: 'BtwAangifte', actual: $schemas['btw-aangifte-2026-q3'] ?? null);
		$this->assertSame(expected: 'AnnualBudget', actual: $schemas['annual-budget-2027'] ?? null);
		$this->assertSame(expected: 'PaymentRun', actual: $schemas['payment-run-2026-41'] ?? null);
		$this->assertSame(expected: 'PurchaseOrder', actual: $schemas['purchase-order-io-2026-0087'] ?? null);
	}//end testEveryBoardHasItsRecord()

	/**
	 * Every record is in the default administration, which Pieter's membership
	 * names by code; the fixed asset's schema takes the administration's uuid.
	 *
	 * @return void
	 */
	public function testEveryRecordIsInTheDefaultAdministration(): void {
		foreach (self::objects() as $key => $object) {
			// A fee rule is the council's, for every administration.
			if ($object['schema'] === 'FeeSchedule') {
				continue;
			}

			if ($key === 'fixed-asset-vrachtwagen') {
				$this->assertSame(expected: '{{lookup:administration}}', actual: $object['data']['administrationId']);
				$this->assertSame(expected: ['administrationCode' => 'ADM-001'], actual: $object['lookups']['administration']['where']);
				continue;
			}

			$this->assertSame(expected: 'ADM-001', actual: $object['data']['administrationId'], message: $key);
		}
	}//end testEveryRecordIsInTheDefaultAdministration()

	/**
	 * The payment run waits for its second approval and adds up; the order is
	 * partly received from a supplier the run also pays.
	 *
	 * @return void
	 */
	public function testThePaymentRunAndOrderHangTogether(): void {
		$objects = self::objects();
		$run     = $objects['payment-run-2026-41']['data'];
		$order   = $objects['purchase-order-io-2026-0087']['data'];

		$this->assertSame(expected: 'draft', actual: $run['status']);
		$this->assertEqualsWithDelta(expected: $run['totalAmount'], actual: array_sum(array_column($run['paymentLines'], 'amount')), delta: 0.001);
		$this->assertSame(expected: 'partial_received', actual: $order['statusCode']);
		$this->assertSame(expected: '{{object:payee-de-linde.id}}', actual: $order['supplierId']);
		$this->assertContains(needle: $order['supplierId'], haystack: array_column($run['paymentLines'], 'payeeId'));
	}//end testThePaymentRunAndOrderHangTogether()

	/**
	 * Pieter holds a membership of the default administration: without one the
	 * administration context is empty and the dashboard answers 403.
	 *
	 * @return void
	 */
	public function testPieterIsAMemberOfTheDefaultAdministration(): void {
		$membership = self::objects()['membership-pieter-adm-001'] ?? null;

		$this->assertNotNull(actual: $membership);
		$this->assertSame(expected: 'AdministrationMembership', actual: $membership['schema']);
		$this->assertSame(expected: '{{cast:pieter.uid}}', actual: $membership['data']['userId']);
		$this->assertSame(expected: 'ADM-001', actual: $membership['data']['administrationId']);
		$this->assertNull(actual: $membership['data']['validUntil']);
	}//end testPieterIsAMemberOfTheDefaultAdministration()

	/**
	 * Pieter is in the shillinq groups the records' schemas grant read to:
	 * the administration membership alone does not let him read them.
	 *
	 * @return void
	 */
	public function testPieterIsInTheGroupsThatReadTheRecords(): void {
		$fragment = json_decode((string)file_get_contents(self::FRAGMENT), true);
		$members  = [];
		foreach (($fragment['groups'] ?? []) as $group) {
			$members[$group['group']] = $group['members'];
		}

		$this->assertSame(expected: ['pieter'], actual: $members['shillinq_bookkeeper'] ?? null);
		$this->assertSame(expected: ['pieter'], actual: $members['shillinq_controller'] ?? null);
	}//end testPieterIsInTheGroupsThatReadTheRecords()

	/**
	 * The dashboard's receivables are current: every sales invoice is dated
	 * relative to the install day, bills one of the set's own debtors, and its
	 * amounts add up; one is overdue, one is paid, the rest are open.
	 *
	 * @spec openspec/changes/zuiddrecht-finance-seed/specs/example-set-finance/spec.md
	 *
	 * @return void
	 */
	public function testTheDashboardInvoicesAreCurrentAndBillTheSetsDebtors(): void {
		$objects  = self::objects();
		$debtors  = [];
		$invoices = [];
		foreach ($objects as $key => $object) {
			if ($object['schema'] === 'CustomerMaster') {
				$debtors[] = '{{object:' . $key . '.id}}';
			}

			if ($object['schema'] === 'ARInvoice') {
				$invoices[$key] = $object['data'];
			}
		}

		$this->assertCount(expectedCount: 3, haystack: $debtors);
		$this->assertCount(expectedCount: 5, haystack: $invoices);

		$overdue = 0;
		foreach ($invoices as $key => $invoice) {
			$this->assertMatchesRegularExpression(pattern: '/^\{\{date:-?\d+\}\}$/', string: $invoice['invoiceDate'], message: $key);
			$this->assertMatchesRegularExpression(pattern: '/^\{\{date:-?\d+\}\}$/', string: $invoice['dueDate'], message: $key);
			$this->assertContains(needle: $invoice['customerId'], haystack: $debtors, message: $key);
			$gross = $invoice['netAmount'] + $invoice['vatAmount'];
			$lines = array_sum(array_column($invoice['invoiceLines'], 'netAmount'));
			$this->assertEqualsWithDelta(expected: $invoice['grossAmount'], actual: $gross, delta: 0.001, message: $key);
			$this->assertEqualsWithDelta(expected: $invoice['netAmount'], actual: $lines, delta: 0.001, message: $key);

			$due = (int)substr($invoice['dueDate'], 7, -2);
			if ($invoice['lifecycleState'] === 'issued' && $due < 0) {
				$overdue++;
			}
		}

		$this->assertSame(expected: 1, actual: $overdue, message: 'one open invoice is past its due date');
		$states = array_values(array_unique(array_column($invoices, 'lifecycleState')));
		sort($states);
		$this->assertSame(expected: ['issued', 'paid'], actual: $states);
	}//end testTheDashboardInvoicesAreCurrentAndBillTheSetsDebtors()

	/**
	 * The creditor side: De Linde invoiced the first delivery of the purchase
	 * order, approved and due relative to the install day, its amounts adding up.
	 *
	 * @spec openspec/changes/zuiddrecht-finance-seed/specs/example-set-finance/spec.md
	 *
	 * @return void
	 */
	public function testTheSupplierInvoiceMatchesTheOrderAndAddsUp(): void {
		$invoice = self::objects()['inkoopfactuur-de-linde-2026-0412'] ?? null;

		$this->assertNotNull(actual: $invoice);
		$this->assertSame(expected: 'SupplierInvoice', actual: $invoice['schema']);
		$data = $invoice['data'];
		$this->assertSame(expected: '{{object:payee-de-linde.id}}', actual: $data['supplierId']);
		$this->assertSame(expected: ['{{object:purchase-order-io-2026-0087.id}}'], actual: $data['matchedPoIds']);
		$this->assertSame(expected: 'approved', actual: $data['statusCode']);
		$this->assertMatchesRegularExpression(pattern: '/^\{\{date:\d+\}\}$/', string: $data['dueDate']);
		$this->assertSame(expected: $data['totalInclVat'], actual: $data['totalExclVat'] + $data['totalVat']);
		$this->assertSame(expected: $data['totalExclVat'], actual: array_sum(array_column($data['lines'], 'lineExtension')));
		$order = self::objects()['purchase-order-io-2026-0087']['data'];
		$this->assertLessThanOrEqual(
			expected: $order['totalExclVat'],
			actual: $data['totalExclVat'],
			message: 'a partial delivery bills no more than the order'
		);
	}//end testTheSupplierInvoiceMatchesTheOrderAndAddsUp()

	/**
	 * The ledger behind the revenue, result and cash figures: six full months
	 * of posted, balanced transactions, dated relative to the install day, on
	 * RGS MKB chart accounts the set itself declares in ADM-001 (revenue,
	 * expenses, bank and debtors), because a fresh install seeds no chart there.
	 *
	 * @spec openspec/changes/zuiddrecht-finance-seed/specs/example-set-finance/spec.md
	 *
	 * @return void
	 */
	public function testTheLedgerIsPostedBalancedAndOnTheShippedChart(): void {
		$chart = [];
		$seed  = json_decode((string)file_get_contents(__DIR__ . '/../../../lib/Settings/seeds/rgs-3.5-mkb.json'), true);
		foreach ($seed['accounts'] as $account) {
			$chart[$account['accountNumber']] = $account['accountType'];
		}

		$headers  = [];
		$sums     = [];
		$types    = [];
		$declared = [];
		foreach (self::objects() as $key => $object) {
			if ($object['schema'] === 'GLTransaction') {
				$headers['{{object:' . $key . '.id}}'] = $object['data'];
			}

			if ($object['schema'] === 'Account') {
				$declared[$object['data']['accountNumber']] = $object['data']['accountType'];
			}
		}

		foreach (self::objects() as $key => $object) {
			if ($object['schema'] !== 'GLLine') {
				continue;
			}

			$line = $object['data'];
			$this->assertArrayHasKey(key: $line['transactionId'], array: $headers, message: $key);
			$this->assertSame(expected: $headers[$line['transactionId']]['periodId'], actual: $line['periodId'], message: $key);
			$this->assertArrayHasKey(key: $line['accountNumber'], array: $chart, message: $key);
			$this->assertSame(
				expected: $chart[$line['accountNumber']],
				actual: ($declared[$line['accountNumber']] ?? null),
				message: $key . ': the set declares the account'
			);
			$types[$chart[$line['accountNumber']]] = true;
			$signed = $line['amount'];
			if ($line['side'] === 'credit') {
				$signed = -$line['amount'];
			}

			$sums[$line['transactionId']] = ($sums[$line['transactionId']] ?? 0.0) + $signed;
		}

		$this->assertCount(expectedCount: 24, haystack: $headers);
		$months = [];
		foreach ($headers as $ref => $header) {
			$this->assertSame(expected: 'posted', actual: $header['state'], message: $ref);
			$this->assertMatchesRegularExpression(pattern: '/^\{\{date:m-[1-6]\+\d{1,2}\}\}$/', string: $header['postingDate'], message: $ref);
			$this->assertSame(expected: '{{month:' . substr($header['postingDate'], 7, 3) . '}}', actual: $header['periodId'], message: $ref);
			$this->assertEqualsWithDelta(expected: 0.0, actual: $sums[$ref] ?? null, delta: 0.001, message: $ref . ' balances');
			$months[$header['periodId']] = true;
		}

		$this->assertCount(expectedCount: 6, haystack: $months);
		ksort($types);
		$this->assertSame(expected: ['assets', 'expenses', 'revenue'], actual: array_keys($types));
		$this->assertSame(expected: 'assets', actual: $chart['1020']);
	}//end testTheLedgerIsPostedBalancedAndOnTheShippedChart()
}//end class
