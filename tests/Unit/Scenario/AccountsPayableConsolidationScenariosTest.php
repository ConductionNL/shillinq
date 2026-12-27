<?php

/**
 * Scenario tests for the accounts-payable-consolidation spec.
 *
 * Each test checks the register the app ships against the GIVEN of one spec
 * scenario and asserts its THEN. These scenarios have no screen of their own,
 * so this suite is their proof instead of a Playwright test.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Scenario
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/accounts-payable-consolidation/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Scenario;

use OCA\Shillinq\Tests\Unit\Service\Support\RegisterSchema;
use PHPUnit\Framework\TestCase;

/**
 * One test per accounts-payable-consolidation scenario the register decides.
 */
final class AccountsPayableConsolidationScenariosTest extends TestCase {

	/**
	 * A payee with the required fields.
	 *
	 * @param string $number The vendor number.
	 * @param string $type   The payee type.
	 *
	 * @return array<string,mixed>
	 */
	private static function payee(string $number, string $type): array {
		return [
			'vendorNumber' => $number,
			'name' => 'Payee ' . $number,
			'payeeType' => $type,
			'paymentTermDays' => 30,
			'administrationId' => 'adm-1',
			'lifecycleState' => 'active',
		];
	}//end payee()

	/**
	 * Scenario: Payee distinguishes a freelancer from a supplier.
	 *
	 * @return void
	 */
	public function testPayeeDistinguishesAFreelancerFromASupplier(): void {
		self::assertSame([], RegisterSchema::errors(slug: 'Payee', object: self::payee(number: 'V-001', type: 'freelancer')));
		self::assertSame([], RegisterSchema::errors(slug: 'Payee', object: self::payee(number: 'V-002', type: 'supplier')));
		self::assertNotSame([], RegisterSchema::errors(slug: 'Payee', object: self::payee(number: 'V-003', type: 'alien')));
	}//end testPayeeDistinguishesAFreelancerFromASupplier()

	/**
	 * Scenario: No VendorFinancialProfile source remains.
	 *
	 * No register file defines the schema, so the merged register has none.
	 *
	 * @return void
	 */
	public function testNoVendorFinancialProfileSourceRemains(): void {
		$settings = dirname(__DIR__, 3) . '/lib/Settings';
		$files    = array_merge([$settings . '/shillinq_register.json'], (array)glob($settings . '/register.d/*.json'));
		foreach ($files as $file) {
			$decoded = json_decode((string)file_get_contents($file), true);
			self::assertIsArray($decoded, $file);
			self::assertArrayNotHasKey('VendorFinancialProfile', (array)($decoded['components']['schemas'] ?? []), $file);
		}
	}//end testNoVendorFinancialProfileSourceRemains()

	/**
	 * Scenario: The payee keeps the financial fields and links its contact by reference.
	 *
	 * The vendor spec once named a VendorFinancialProfile keyed by `contactsUid`; the register
	 * carries the behaviour on Payee, which links the contact through `contactRef`.
	 *
	 * @return void
	 */
	public function testPayeeKeepsTheFinancialFieldsAndLinksItsContactByReference(): void {
		$schema     = RegisterSchema::schema(slug: 'Payee');
		$properties = (array)($schema['properties'] ?? []);

		foreach (['paymentTermDays', 'bankAccount', 'creditLimit', 'apBalance', 'paymentBlocked', 'dunningPolicyRef', 'contactRef'] as $field) {
			self::assertArrayHasKey($field, $properties, $field);
		}

		self::assertArrayNotHasKey('contactsUid', $properties);
		self::assertSame('string', $properties['contactRef']['type'] ?? null);
		self::assertTrue((bool)($properties['contactRef']['nullable'] ?? false));
		self::assertSame(['active', 'blocked', 'archived'], array_keys((array)($schema['x-openregister-lifecycle']['states'] ?? [])));
	}//end testPayeeKeepsTheFinancialFieldsAndLinksItsContactByReference()

	/**
	 * Scenario: The Payees page is bound to the Payee schema.
	 *
	 * @return void
	 */
	public function testThePayeesPageIsBoundToThePayeeSchema(): void {
		$fragment = json_decode((string)file_get_contents(dirname(__DIR__, 3) . '/src/manifest.d/bookkeeping-accounts-payable-core.json'), true);
		self::assertIsArray($fragment);
		$pages = array_values(array_filter((array)($fragment['pages'] ?? []), static fn (array $page): bool => ($page['id'] ?? '') === 'Payees'));

		self::assertCount(1, $pages);
		self::assertSame('Payee', $pages[0]['config']['schema'] ?? null);
		self::assertSame('/bookkeeping/payees', $pages[0]['route'] ?? null);
	}//end testThePayeesPageIsBoundToThePayeeSchema()

	/**
	 * Scenario: The product catalogue page reads pipelinq's products through an endpoint, not a register schema.
	 *
	 * @return void
	 */
	public function testTheProductCataloguePageReadsProductsThroughAnEndpoint(): void {
		$fragment = json_decode((string)file_get_contents(dirname(__DIR__, 3) . '/src/manifest.d/inventory-product-catalog.json'), true);
		self::assertIsArray($fragment);
		$pages = array_values(array_filter((array)($fragment['pages'] ?? []), static fn (array $page): bool => ($page['id'] ?? '') === 'ProductCatalog'));

		self::assertCount(1, $pages);
		self::assertSame('/inventory/products', $pages[0]['route'] ?? null);
		self::assertSame('endpoint', $pages[0]['config']['entitySource'] ?? null);
		self::assertSame('/apps/shillinq/api/inventory/products', $pages[0]['config']['sourceConfig']['url'] ?? null);
		self::assertArrayNotHasKey('schema', (array)$pages[0]['config']);
	}//end testTheProductCataloguePageReadsProductsThroughAnEndpoint()

	/**
	 * Scenario: PaymentRun carries payment lines referencing payees and AP invoices.
	 *
	 * @return void
	 */
	public function testPaymentRunCarriesPaymentLinesReferencingPayeesAndApInvoices(): void {
		$schema = RegisterSchema::schema(slug: 'PaymentRun');
		$lines  = $schema['properties']['paymentLines'];

		self::assertSame('array', $lines['type']);
		self::assertSame(['payeeId', 'creditorIban', 'amount', 'apTransactionRef'], $lines['items']['required']);
		self::assertArrayHasKey('remittanceInfo', $lines['items']['properties']);
		self::assertContains('totalAmount', $schema['required']);
		self::assertSame('number', $schema['properties']['totalAmount']['type']);
	}//end testPaymentRunCarriesPaymentLinesReferencingPayeesAndApInvoices()
}//end class
