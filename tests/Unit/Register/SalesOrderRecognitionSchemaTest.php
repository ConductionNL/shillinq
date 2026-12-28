<?php

/**
 * What the SalesOrder and SalesOrderLine schemas accept for recurring revenue recognition.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Register
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/recurring-revenue-recognition/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Register;

use OCA\Shillinq\Tests\Unit\Service\Support\RegisterSchema;
use PHPUnit\Framework\TestCase;

/**
 * Objects are validated against the merged register the way OpenRegister validates a save.
 */
final class SalesOrderRecognitionSchemaTest extends TestCase {

	/**
	 * A valid order.
	 *
	 * @param array<string, mixed> $overrides Fields to replace.
	 *
	 * @return array<string, mixed>
	 */
	private static function order(array $overrides=[]): array {
		return array_merge(
			[
				'orderId' => 'SO-1',
				'enterpriseId' => 'ent-1',
				'administrationId' => 'adm-1',
				'customerId' => 'cust-1',
				'orderDate' => '2026-01-01',
				'termStart' => '2026-01-01',
				'status' => 'active',
				'orderNumber' => 'SO-1',
				'customerReference' => 'PO-42',
				'currency' => 'EUR',
			],
			$overrides
		);
	}//end order()

	/**
	 * A valid line.
	 *
	 * @param array<string, mixed> $overrides Fields to replace.
	 *
	 * @return array<string, mixed>
	 */
	private static function line(array $overrides=[]): array {
		return array_merge(
			[
				'lineId' => 'L-1',
				'salesOrder' => '0f8fad5b-d9cb-469f-a165-70867728950e',
				'orderId' => 'SO-1',
				'administrationId' => 'adm-1',
				'nature' => 'RECURRING',
				'label' => 'Licence',
				'amount' => 12000,
				'recognitionMethod' => 'OVER_TIME',
				'frequency' => 'ANNUALLY',
			],
			$overrides
		);
	}//end line()

	/**
	 * The contract id is free text: no Contract object has to exist.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/recurring-revenue-recognition/spec.md#scenario-contractid-is-a-reference-not-a-relation-requiring-a-contract-object
	 */
	public function testContractIdIsAReferenceNotARelation(): void {
		$schema = RegisterSchema::schema(slug: 'SalesOrder');

		self::assertSame('string', $schema['properties']['contractId']['type']);
		self::assertArrayNotHasKey('$ref', $schema['properties']['contractId']);
		self::assertSame([], RegisterSchema::errors(slug: 'SalesOrder', object: self::order(['contractId' => 'CONTRACT-2026-0001'])));

	}//end testContractIdIsAReferenceNotARelation()

	/**
	 * An annual recurring line with no term of its own is valid; the order's term applies.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/recurring-revenue-recognition/spec.md#scenario-a-recurring-annual-line-inherits-the-order-term
	 */
	public function testARecurringAnnualLineInheritsTheOrderTerm(): void {
		$line = self::line(['termStart' => null, 'termEnd' => null]);
		$properties = RegisterSchema::schema(slug: 'SalesOrderLine')['properties'];

		self::assertSame([], RegisterSchema::errors(slug: 'SalesOrderLine', object: $line));
		self::assertTrue($properties['termStart']['nullable']);
		self::assertStringContainsString('inherits the parent SalesOrder', $properties['termStart']['description']);
		self::assertStringContainsString('inherits the parent SalesOrder', $properties['termEnd']['description']);

	}//end testARecurringAnnualLineInheritsTheOrderTerm()

	/**
	 * A one-off point-in-time line carries its recognition date, no frequency, and no monthly value.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/recurring-revenue-recognition/spec.md#scenario-a-one-off-point-in-time-line-requires-a-recognitiondate
	 */
	public function testAOneOffPointInTimeLineIsNotRecurring(): void {
		$line = self::line(
			['nature' => 'ONE_OFF', 'recognitionMethod' => 'POINT_IN_TIME', 'amount' => 5000, 'frequency' => null, 'recognitionDate' => '2026-03-15']
		);
		$schema = RegisterSchema::schema(slug: 'SalesOrderLine');

		self::assertSame([], RegisterSchema::errors(slug: 'SalesOrderLine', object: $line));
		self::assertTrue($schema['properties']['frequency']['nullable']);
		self::assertStringContainsString('Null for OVER_TIME', $schema['properties']['recognitionDate']['description']);
		self::assertStringContainsString('0 for ONE_OFF', $schema['x-openregister-calculations']['monthValue']['description']);

	}//end testAOneOffPointInTimeLineIsNotRecurring()
}//end class
