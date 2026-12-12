<?php

/**
 * Tests for the seller and buyer fields of a sales invoice.
 *
 * @category Tests
 * @package  OCA\Shillinq\Tests\Unit\Service\Sales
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

namespace OCA\Shillinq\Tests\Unit\Service\Sales;

use OCA\Shillinq\Service\Sales\InvoiceParties;
use PHPUnit\Framework\TestCase;

/**
 * The administration is the seller, the customer the buyer; what a record
 * does not hold stays off the invoice.
 */
final class InvoicePartiesTest extends TestCase {

	/**
	 * The seller fields come from the administration, its country from its jurisdiction.
	 *
	 * @return void
	 */
	public function testTheAdministrationIsTheSeller(): void {
		$this->assertSame(
			expected: [
				'sellerName' => 'Voorbeeld Advies B.V.',
				'sellerIdentifier' => '12345678',
				'sellerVatId' => 'NL123456789B01',
				'sellerAddress' => 'Stationsplein 1, 3311 AA Zuiddrecht',
				'sellerCountryCode' => 'BE',
			],
			actual: (new InvoiceParties())->seller(
				administration: [
					'name' => ' Voorbeeld Advies B.V. ',
					'kvkNumber' => '12345678',
					'vatNumber' => 'NL123456789B01',
					'jurisdiction' => 'BE',
					'address' => ['street' => 'Stationsplein', 'houseNumber' => '1', 'postcode' => '3311 AA', 'city' => 'Zuiddrecht', 'country' => 'NL'],
				]
			)
		);
	}//end testTheAdministrationIsTheSeller()

	/**
	 * Without a jurisdiction the address names the seller's country; an
	 * unreadable administration gives no seller field at all.
	 *
	 * @return void
	 */
	public function testTheSellerCountryFallsBackToTheAddress(): void {
		$seller = (new InvoiceParties())->seller(administration: ['name' => 'X', 'address' => ['street' => 'A', 'city' => 'B', 'country' => 'nl']]);
		$this->assertSame(expected: 'NL', actual: $seller['sellerCountryCode']);
		$this->assertSame(expected: 'A, B', actual: $seller['sellerAddress']);
		$this->assertSame(expected: [], actual: (new InvoiceParties())->seller(administration: []));
	}//end testTheSellerCountryFallsBackToTheAddress()

	/**
	 * The customer is the buyer: legal name first, else its trade name.
	 *
	 * @return void
	 */
	public function testTheCustomerIsTheBuyer(): void {
		$this->assertSame(
			expected: [
				'buyerName' => 'Gemeente Voorbeeld',
				'buyerVatId' => 'NL001234567B01',
				'buyerAddress' => 'Lindelaan 14, 3312 AB Zuiddrecht',
				'buyerCountryCode' => 'NL',
			],
			actual: (new InvoiceParties())->buyer(
				customer: [
					'legalName' => 'Gemeente Voorbeeld',
					'tradeName' => 'Voorbeeld',
					'vatId' => 'NL001234567B01',
					'address' => ['street' => 'Lindelaan', 'houseNumber' => '14', 'postcode' => '3312 AB', 'city' => 'Zuiddrecht', 'country' => 'NL'],
				]
			)
		);
		$this->assertSame(
			expected: ['buyerName' => 'Voorbeeld'],
			actual: (new InvoiceParties())->buyer(customer: ['legalName' => '', 'tradeName' => 'Voorbeeld'])
		);
	}//end testTheCustomerIsTheBuyer()

	/**
	 * An address without a street or a city is no address; a string is kept.
	 *
	 * @return void
	 */
	public function testAnIncompleteAddressIsNoAddress(): void {
		$this->assertSame(expected: '', actual: (new InvoiceParties())->addressLine(address: ['city' => 'Zuiddrecht']));
		$this->assertSame(expected: '', actual: (new InvoiceParties())->addressLine(address: ['street' => 'Lindelaan']));
		$this->assertSame(expected: '', actual: (new InvoiceParties())->addressLine(address: null));
		$this->assertSame(expected: 'Lindelaan 14, Zuiddrecht', actual: (new InvoiceParties())->addressLine(address: ' Lindelaan 14, Zuiddrecht '));
	}//end testAnIncompleteAddressIsNoAddress()
}//end class
