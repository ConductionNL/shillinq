<?php

/**
 * Unit tests for the pure record rules of PaymentRecords.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Service\Payment
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Service\Payment;

use OCA\Shillinq\Service\Payment\PaymentRecords;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * Which invoices and requests may be paid, and what a new payment request carries.
 */
final class PaymentRecordsTest extends TestCase {
	private PaymentRecords $records;

	protected function setUp(): void {
		$this->records = new PaymentRecords();
	}

	public function testATargetIdFillsOnlyAMissingId(): void {
		$this->assertSame(['id' => 't-1'], $this->records->withTargetId([], 't-1'));
		$this->assertSame(['id' => 't-1'], $this->records->withTargetId(['id' => ''], 't-1'));
		$this->assertSame(['id' => 'own'], $this->records->withTargetId(['id' => 'own'], 't-1'));
	}

	public function testARequestIsPayableByItsOwnerWhileStandaloneAndPending(): void {
		$request = ['customerId' => 'c-1', 'state' => 'pending'];

		$this->assertTrue($this->records->isPayableRequestOf($request, 'c-1'));
		$this->assertTrue($this->records->isPayableRequestOf(['debtor' => ['customerMasterId' => 'c-1'], 'state' => 'pending'], 'c-1'));
	}

	public function testARequestIsNotPayableByAnotherCustomerAfterPaymentOrWhenItBelongsToAnInvoice(): void {
		$this->assertFalse($this->records->isPayableRequestOf(['customerId' => 'c-2', 'state' => 'pending'], 'c-1'));
		$this->assertFalse($this->records->isPayableRequestOf(['customerId' => 'c-1', 'state' => 'paid'], 'c-1'));
		$this->assertFalse($this->records->isPayableRequestOf(['customerId' => 'c-1', 'state' => 'pending', 'invoiceReference' => 'inv-1'], 'c-1'));
		$this->assertFalse($this->records->isPayableRequestOf([], 'c-1'));
	}

	public function testTheChargeableAmountIsTheRequestAmountAsAFloat(): void {
		$this->assertSame(12.5, $this->records->chargeableAmount(['amount' => '12.5']));
		$this->assertSame(3.0, $this->records->chargeableAmount(['amount' => 3]));
	}

	#[DataProvider('unchargeableAmounts')]
	public function testARequestWithoutAChargeableAmountIsRefused(mixed $amount): void {
		$this->expectException(RuntimeException::class);

		$this->records->chargeableAmount(['amount' => $amount]);
	}

	/**
	 * @return array<string, array{mixed}>
	 */
	public static function unchargeableAmounts(): array {
		return ['zero' => [0], 'negative' => [-1.5], 'text' => ['ten'], 'boolean' => [true], 'null' => [null]];
	}

	public function testTheDescriptionFallsBackToPaymentRequest(): void {
		$this->assertSame('Monthly fee', $this->records->requestDescription(['description' => '  Monthly fee ']));
		$this->assertSame('Payment request', $this->records->requestDescription(['description' => '   ']));
		$this->assertSame('Payment request', $this->records->requestDescription([]));
	}

	public function testTheMetadataCorrelatesOnTheRequestId(): void {
		$this->assertSame(
			['paymentRequestId' => 'pr-1', 'administrationId' => 'adm-1', 'correlationId' => 'pr-1'],
			$this->records->requestMetadata(['id' => 'pr-1', 'administrationId' => 'adm-1'])
		);
		$this->assertSame('', $this->records->requestMetadata(['id' => 'pr-1'])['administrationId']);
	}

	public function testAnInvoiceIsPayableByItsCustomerInAPayableState(): void {
		foreach (['issued', 'partially-paid', 'overdue'] as $state) {
			$this->assertTrue($this->records->isPayableInvoiceOf(['customerId' => 'c-1', 'lifecycleState' => $state], 'c-1'), $state);
		}

		$this->assertTrue($this->records->isPayableInvoiceOf(['customerId' => 'c-1', 'state' => 'issued'], 'c-1'));
	}

	public function testAnInvoiceIsNotPayableWhenPaidDraftOrAnotherCustomers(): void {
		$this->assertFalse($this->records->isPayableInvoiceOf(['customerId' => 'c-1', 'lifecycleState' => 'paid'], 'c-1'));
		$this->assertFalse($this->records->isPayableInvoiceOf(['customerId' => 'c-1', 'lifecycleState' => 'draft'], 'c-1'));
		$this->assertFalse($this->records->isPayableInvoiceOf(['customerId' => 'c-2', 'lifecycleState' => 'issued'], 'c-1'));
	}

	public function testANewPaymentRequestIsPendingForTheInvoiceTotal(): void {
		$request = $this->records->newPaymentRequest(['id' => 'inv-1', 'totalAmount' => '99.95', 'administrationId' => 'adm-1'], 'mollie');

		$this->assertSame(
			['invoiceReference' => 'inv-1', 'amount' => 99.95, 'currency' => 'EUR', 'paymentGateway' => 'mollie', 'state' => 'pending', 'administrationId' => 'adm-1'],
			$request
		);
	}

	public function testTheInvoiceAmountFallsBackToTheGrossAmountAndRefusesNone(): void {
		$this->assertSame(40, $this->records->chargeableInvoiceAmount(['grossAmount' => 40]));
		$this->assertSame('7', $this->records->chargeableInvoiceAmount(['totalAmount' => '7', 'grossAmount' => 40]));

		$this->expectException(RuntimeException::class);
		$this->records->chargeableInvoiceAmount(['totalAmount' => 0]);
	}

	public function testAContributionInvoiceMakesAContributionRequest(): void {
		$invoice = [
			'customerId' => 'c-1',
			'contribution' => ['chargeable' => ['kind' => 'membership'], 'beneficiary' => 'club', 'voluntary' => true, 'raiseBatchId' => 'b-1'],
		];

		$request = $this->records->withContribution(['state' => 'pending'], $invoice);

		$this->assertSame('contribution', $request['requestType']);
		$this->assertSame(['kind' => 'membership'], $request['subject']);
		$this->assertSame('club', $request['beneficiary']);
		$this->assertTrue($request['voluntary']);
		$this->assertSame('b-1', $request['raiseBatchId']);
		$this->assertSame(['customerMasterId' => 'c-1'], $request['debtor']);
		$this->assertSame('pending', $request['state']);
	}

	public function testAnInvoiceWithoutAChargeableContributionLeavesTheRequestAlone(): void {
		$request = ['state' => 'pending'];

		$this->assertSame($request, $this->records->withContribution($request, []));
		$this->assertSame($request, $this->records->withContribution($request, ['contribution' => ['beneficiary' => 'club']]));
	}

	public function testVoluntaryOnlyCountsWhenExactlyTrue(): void {
		$request = $this->records->withContribution([], ['contribution' => ['chargeable' => [], 'voluntary' => 'yes']]);

		$this->assertFalse($request['voluntary']);
	}
}//end class
