<?php

/**
 * Contract invoices test
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Service\Billing
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/recurring-invoicing/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Service\Billing;

use DateTimeImmutable;
use OCA\Shillinq\Service\Billing\ContractInvoices;
use PHPUnit\Framework\TestCase;

/**
 * The draft invoices of a signed contract.
 *
 * @covers \OCA\Shillinq\Service\Billing\ContractInvoices
 */
final class ContractInvoicesTest extends TestCase {

	/**
	 * The contract id used throughout.
	 *
	 * @var string
	 */
	private const ID = '1a2b3c4d-0000-4000-8000-000000000001';

	/**
	 * A hosting contract signed 15 March: the implementation and ten months of hosting, due in 14 days.
	 *
	 * @return void
	 */
	public function testHostingSignedInMarchGetsImplementationAndTenMonths(): void {
		$contract = ['title' => 'Hosting', 'signedAt' => '2026-03-15T14:00:00+01:00', 'valuePerInterval' => 100.0, 'oneOffValue' => 2500.0, 'quoteKind' => 'hosting'];

		$invoices = ContractInvoices::atSigning($contract, self::ID, 'cust-1', [12, 1]);

		$this->assertCount(2, $invoices);
		$this->assertSame('CON-1A2B3C4D-ONEOFF-202603', $invoices[0]['invoiceNumber']);
		$this->assertSame(2500.0, $invoices[0]['netAmount']);
		$this->assertSame(525.0, $invoices[0]['vatAmount']);
		$this->assertSame(3025.0, $invoices[0]['grossAmount']);
		$this->assertSame('CON-1A2B3C4D-RESTOFYEAR-202603', $invoices[1]['invoiceNumber']);
		$this->assertSame(1000.0, $invoices[1]['netAmount']);
		$this->assertSame('Hosting: 10 months (2026-03-01 - 2026-12-31)', $invoices[1]['invoiceLines'][0]['itemName']);
		$this->assertSame('2026-03-15', $invoices[1]['invoiceDate']);
		$this->assertSame('2026-03-29', $invoices[1]['dueDate']);
		$this->assertSame('cust-1', $invoices[1]['customerId']);
		$this->assertSame('draft', $invoices[1]['lifecycleState']);
	}//end testHostingSignedInMarchGetsImplementationAndTenMonths()

	/**
	 * Signed in December: December and the whole next year, at once.
	 *
	 * @return void
	 */
	public function testSignedInDecemberAlsoBillsTheNextYear(): void {
		$contract = ['signedAt' => '2026-12-10', 'valuePerInterval' => 100.0, 'quoteKind' => 'hosting'];

		$invoices = ContractInvoices::atSigning($contract, self::ID, 'cust-1', [12, 1]);

		$this->assertSame(['CON-1A2B3C4D-RESTOFYEAR-202612', 'CON-1A2B3C4D-NEXTYEAR-202701'], array_column($invoices, 'invoiceNumber'));
		$this->assertSame(1200.0, $invoices[1]['netAmount']);
		$this->assertSame('2027-01', $invoices[1]['billingPeriod']);
	}//end testSignedInDecemberAlsoBillsTheNextYear()

	/**
	 * A hosting contract at EUR 0 per month (cloud.zuiddrecht.nl) still gets its rest-of-year invoice, at zero and VAT category S.
	 *
	 * @return void
	 */
	public function testAFreeHostingContractGetsAZeroInvoice(): void {
		$contract = ['signedAt' => '2026-12-23', 'valuePerInterval' => 0, 'quoteKind' => 'hosting'];

		$invoices = ContractInvoices::atSigning($contract, self::ID, 'cust-1', [12, 1]);

		$this->assertSame([0.0, 0.0], array_column($invoices, 'grossAmount'));
	}//end testAFreeHostingContractGetsAZeroInvoice()

	/**
	 * A strip card is billed once, with its validity on the line; a build once without one.
	 *
	 * @return void
	 */
	public function testStripCardAndBuildAreBilledOnce(): void {
		$strip = ContractInvoices::atSigning(['signedAt' => '2026-05-02', 'oneOffValue' => 1500.0, 'quoteKind' => 'stripCard', 'title' => 'Strip card'], self::ID, 'c', [12, 1]);
		$build = ContractInvoices::atSigning(['signedAt' => '2026-05-02', 'oneOffValue' => 8000.0, 'quoteKind' => 'build', 'vatRate' => 0], self::ID, 'c', [12, 1]);

		$this->assertCount(1, $strip);
		$this->assertSame('Strip card: one-off, valid until 2027-05-02 (2026-05-02 - 2026-05-02)', $strip[0]['invoiceLines'][0]['itemName']);
		$this->assertCount(1, $build);
		$this->assertSame(8000.0, $build[0]['grossAmount']);
		$this->assertSame('Z', $build[0]['invoiceLines'][0]['vatCategory']);
	}//end testStripCardAndBuildAreBilledOnce()

	/**
	 * Without a signing date or contract id nothing is billed.
	 *
	 * @return void
	 */
	public function testAnUnsignedContractGetsNoInvoice(): void {
		$this->assertSame([], ContractInvoices::atSigning(['valuePerInterval' => 100.0], self::ID, 'c', [12, 1]));
		$this->assertSame([], ContractInvoices::atSigning(['signedAt' => 'not a date'], self::ID, 'c', [12, 1]));
		$this->assertSame([], ContractInvoices::atSigning(['signedAt' => '2026-03-15'], '', 'c', [12, 1]));
	}//end testAnUnsignedContractGetsNoInvoice()

	/**
	 * The yearly run bills the next year of an active contract with a monthly price, under a payment term of its own.
	 *
	 * @return void
	 */
	public function testYearlyRunBillsTheNextYear(): void {
		$today   = new DateTimeImmutable('2026-12-01');
		$invoice = ContractInvoices::yearly(['valuePerInterval' => 50.0, 'status' => 'active', 'paymentTermDays' => 30], self::ID, 'c', $today);

		$this->assertNotNull($invoice);
		$this->assertSame('CON-1A2B3C4D-NEXTYEAR-202701', $invoice['invoiceNumber']);
		$this->assertSame(600.0, $invoice['netAmount']);
		$this->assertSame('2026-12-31', $invoice['dueDate']);
		$this->assertNull(ContractInvoices::yearly(['valuePerInterval' => 50.0, 'status' => 'terminated'], self::ID, 'c', $today));
		$this->assertNull(ContractInvoices::yearly(['valuePerInterval' => 0], self::ID, 'c', $today));
	}//end testYearlyRunBillsTheNextYear()

	/**
	 * The signing-time next-year invoice and the yearly run of the same year share a number, so one never doubles the other.
	 *
	 * @return void
	 */
	public function testSigningAndYearlyRunShareTheNextYearNumber(): void {
		$contract = ['signedAt' => '2026-12-05', 'valuePerInterval' => 10.0, 'quoteKind' => 'hosting', 'status' => 'active'];

		$atSigning = ContractInvoices::atSigning($contract, self::ID, 'c', [12, 1]);
		$yearly    = ContractInvoices::yearly($contract, self::ID, 'c', new DateTimeImmutable('2026-12-05'));

		$this->assertSame(end($atSigning)['invoiceNumber'], $yearly['invoiceNumber']);
	}//end testSigningAndYearlyRunShareTheNextYearNumber()
}//end class
