<?php

/**
 * Scenario tests for the accounts-receivable schema validation scenarios.
 *
 * Each test validates the payload a scenario names against the real merged
 * register schema, so a schema change that breaks the scenario fails here.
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
 * @spec openspec/specs/bookkeeping-accounts-receivable-core/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Scenario;

use OCA\Shillinq\Tests\Unit\Service\Support\RegisterSchema;
use PHPUnit\Framework\TestCase;

/**
 * Proves the customer, invoice and dunning record schemas accept what their specs name and refuse an object without it.
 */
class AccountsReceivableSchemaScenariosTest extends TestCase {

	/**
	 * The minimal CustomerMaster of the spec.
	 *
	 * @return array<string,mixed>
	 */
	private function customer(): array {
		return [
			'customerId'       => 'DEB-0001',
			'legalName'        => 'Klant B.V.',
			'email'            => 'facturen@klant.nl',
			'administrationId' => 'adm-1',
			'lifecycleState'   => 'active',
		];
	}//end customer()

	/**
	 * A draft ARInvoice with the required fields only.
	 *
	 * @return array<string,mixed>
	 */
	private function invoice(): array {
		return [
			'customerId'       => '11111111-1111-4111-8111-111111111111',
			'administrationId' => 'adm-1',
			'invoiceDate'      => '2026-06-01',
			'dueDate'          => '2026-07-01',
			'grossAmount'      => 121.0,
			'netAmount'        => 100.0,
			'currency'         => 'EUR',
			'periodId'         => '2026-06',
			'lifecycleState'   => 'draft',
		];
	}//end invoice()

	/**
	 * Scenario: Schema validator accepts a minimal CustomerMaster.
	 *
	 * @spec openspec/specs/bookkeeping-accounts-receivable-core/spec.md#scenario-schema-validator-accepts-a-minimal-customermaster
	 *
	 * @return void
	 */
	public function testAMinimalCustomerMasterIsAccepted(): void {
		self::assertSame([], RegisterSchema::errors(slug: 'CustomerMaster', object: $this->customer()));

		$withoutEmail = $this->customer();
		unset($withoutEmail['email']);
		self::assertNotSame([], RegisterSchema::errors(slug: 'CustomerMaster', object: $withoutEmail), 'a customer without its required email is refused');
	}//end testAMinimalCustomerMasterIsAccepted()

	/**
	 * Scenario: Schema validator accepts a minimal ARInvoice.
	 *
	 * @spec openspec/specs/bookkeeping-accounts-receivable-core/spec.md#scenario-schema-validator-accepts-a-minimal-arinvoice
	 * @spec openspec/specs/bookkeeping-accounts-receivable-core/spec.md#scenario-existing-invoices-remain-valid-without-the-new-field
	 *
	 * @return void
	 */
	public function testAMinimalDraftInvoiceIsAcceptedWithoutADeliveryStatus(): void {
		self::assertSame([], RegisterSchema::errors(slug: 'ARInvoice', object: $this->invoice()));

		$withoutPeriod = $this->invoice();
		unset($withoutPeriod['periodId']);
		self::assertNotSame([], RegisterSchema::errors(slug: 'ARInvoice', object: $withoutPeriod), 'an invoice without its required period is refused');
	}//end testAMinimalDraftInvoiceIsAcceptedWithoutADeliveryStatus()

	/**
	 * Scenario: Schema validator accepts an ARInvoice with a delivery status.
	 *
	 * @spec openspec/specs/bookkeeping-accounts-receivable-core/spec.md#scenario-schema-validator-accepts-an-arinvoice-with-a-delivery-status
	 *
	 * @return void
	 */
	public function testAnInvoiceWithADeliveryStatusIsAccepted(): void {
		$queued = ['deliveryStatus' => 'queued', 'transmissionId' => 'urn:uuid:00000000-0000-0000-0000-000000000000'] + $this->invoice();
		self::assertSame([], RegisterSchema::errors(slug: 'ARInvoice', object: $queued));

		$unknown = ['deliveryStatus' => 'teleported'] + $this->invoice();
		self::assertNotSame([], RegisterSchema::errors(slug: 'ARInvoice', object: $unknown), 'a delivery status the schema does not know is refused');
	}//end testAnInvoiceWithADeliveryStatusIsAccepted()

	/**
	 * Scenario: Schema validator accepts a minimal DunningRecord.
	 *
	 * @spec openspec/specs/bookkeeping-accounts-receivable-core/spec.md#scenario-schema-validator-accepts-a-minimal-dunningrecord
	 *
	 * @return void
	 */
	public function testAMinimalDunningRecordIsAccepted(): void {
		$record = [
			'dunningId'        => 'DUN-0001',
			'arInvoiceId'      => 'INV-0001',
			'dunningLevel'     => 'reminder1',
			'issuedDate'       => '2026-07-15',
			'dueDate'          => '2026-07-29',
			'amount'           => 121.0,
			'administrationId' => 'adm-1',
			'status'           => 'pending',
		];
		self::assertSame([], RegisterSchema::errors(slug: 'DunningRecord', object: $record));

		self::assertNotSame([], RegisterSchema::errors(slug: 'DunningRecord', object: ['dunningLevel' => 'shouting'] + $record), 'an unknown dunning level is refused');
	}//end testAMinimalDunningRecordIsAccepted()
}//end class
