<?php

/**
 * Scenario tests for the bookkeeping-invoice-vat-kassakoppeling spec.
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
 * @spec openspec/specs/bookkeeping-invoice-vat-kassakoppeling/spec.md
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
 * One test per bookkeeping-invoice-vat-kassakoppeling scenario the register decides.
 */
final class BookkeepingInvoiceVatKassakoppelingScenariosTest extends TestCase {

	/**
	 * Scenario: A line without a category is a product line.
	 *
	 * @return void
	 */
	public function testALineWithoutACategoryIsAProductLine(): void {
		$property = RegisterSchema::schema(slug: 'InvoiceLine')['properties']['serviceCategory'];

		self::assertSame('product', $property['default']);
		self::assertSame(['product', 'service', 'exempt'], $property['enum']);
	}//end testALineWithoutACategoryIsAProductLine()

	/**
	 * Scenario: A controller records an exception with its reason.
	 *
	 * The override is accepted with its reason, only a controller or admin may
	 * create it, a bookkeeper may only read it, and nobody may change or delete it.
	 *
	 * @return void
	 */
	public function testAControllerRecordsAnExceptionWithItsReason(): void {
		$override = [
			'administrationId' => 'adm-1',
			'serviceCategory' => 'service',
			'vatRate' => 21,
			'reason' => 'Special consulting agreement per contract X-2026',
			'createdAt' => '2026-05-12T09:30:00+00:00',
			'createdBy' => 'controller-1',
		];
		self::assertSame([], RegisterSchema::errors(slug: 'ServiceCategoryOverride', object: $override));

		$schema        = RegisterSchema::schema(slug: 'ServiceCategoryOverride');
		$authorization = $schema['authorization'];
		self::assertContains('shillinq_controller', $authorization['create']);
		self::assertNotContains('shillinq_bookkeeper', $authorization['create']);
		self::assertContains('shillinq_bookkeeper', $authorization['read']);
		self::assertArrayNotHasKey('update', $authorization);
		self::assertArrayNotHasKey('delete', $authorization);
		self::assertTrue($schema['x-openregister-audit-trail']['enabled']);

		// The reason is required: an override without one is refused.
		unset($override['reason']);
		self::assertNotSame([], RegisterSchema::errors(slug: 'ServiceCategoryOverride', object: $override));
	}//end testAControllerRecordsAnExceptionWithItsReason()

	/**
	 * Scenario: A stored record cannot be changed.
	 *
	 * No role is granted update or delete on a VATAuditRecord, and the schema is audit-trailed.
	 *
	 * @return void
	 */
	public function testAStoredRecordCannotBeChanged(): void {
		$schema        = RegisterSchema::schema(slug: 'VATAuditRecord');
		$authorization = $schema['authorization'];

		self::assertContains('shillinq_bookkeeper', $authorization['create']);
		self::assertContains('shillinq_auditor', $authorization['read']);
		self::assertArrayNotHasKey('update', $authorization);
		self::assertArrayNotHasKey('delete', $authorization);
		self::assertTrue($schema['x-openregister-audit-trail']['enabled']);
	}//end testAStoredRecordCannotBeChanged()
}//end class
