<?php

/**
 * shillinq's spend part of the Zuiddrecht example set gives the management
 * board's "Spending per department" chart supplier invoices to sum per
 * department.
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
 * Reads the shipped example-set part from disk and checks it against the
 * SupplierInvoice schema.
 */
class ExampleSetSpendPerDepartmentTest extends TestCase {

	private const PART = __DIR__ . '/../../../lib/Settings/example-sets/zuiddrecht.d/40-spend-per-department.json';

	private const SCHEMAS = __DIR__ . '/../../../lib/Settings/register.d/bookkeeping-purchase-order-3way-01-schemas-and-registers.json';

	/**
	 * The part, decoded.
	 *
	 * @return array<string, mixed> The part
	 */
	private static function part(): array {
		self::assertFileExists(filename: self::PART);

		return json_decode((string)file_get_contents(self::PART), true, 512, JSON_THROW_ON_ERROR);
	}//end part()

	/**
	 * A part may only add lists; its own objects are its only content.
	 *
	 * @return void
	 */
	public function testThePartOnlyAddsObjects(): void {
		$isContent = static fn (string $key): bool => $key !== 'set' && str_starts_with($key, '$') === false;
		$content   = array_filter(self::part(), $isContent, ARRAY_FILTER_USE_KEY);

		$this->assertSame(expected: ['objects'], actual: array_keys($content));
		$this->assertTrue(condition: array_is_list($content['objects']));
	}//end testThePartOnlyAddsObjects()

	/**
	 * Every invoice is a valid SupplierInvoice of the default administration
	 * with a department and an amount that adds up.
	 *
	 * @return void
	 */
	public function testEveryInvoiceIsCompleteAndAddsUp(): void {
		$schema   = json_decode((string)file_get_contents(self::SCHEMAS), true)['components']['schemas']['SupplierInvoice'];
		$required = $schema['required'];
		$states   = array_keys($schema['x-openregister-lifecycle']['states']);
		$keys     = [];

		foreach (self::part()['objects'] as $object) {
			$keys[] = $object['key'];
			$data   = $object['data'];
			$this->assertSame(expected: 'shillinq', actual: $object['register']);
			$this->assertSame(expected: 'SupplierInvoice', actual: $object['schema']);
			$this->assertSame(expected: [], actual: array_values(array_diff($required, array_keys($data))), message: $object['key']);
			$this->assertSame(expected: [], actual: array_values(array_diff(array_keys($data), array_keys($schema['properties']))), message: $object['key']);
			$this->assertContains(needle: $data['statusCode'], haystack: $states);
			$this->assertSame(expected: 'ADM-001', actual: $data['administrationId']);
			$this->assertNotSame(expected: '', actual: trim((string)$data['costCenter']));
			$this->assertIsInt(actual: $data['totalExclVat']);
			$this->assertSame(expected: $data['totalExclVat'] + $data['totalVat'], actual: $data['totalInclVat'], message: $object['key']);
		}

		$this->assertSame(expected: count($keys), actual: count(array_unique($keys)));
	}//end testEveryInvoiceIsCompleteAndAddsUp()

	/**
	 * The chart compares departments, so the spend covers several, each
	 * summed from its invoices.
	 *
	 * @return void
	 */
	public function testTheSpendCoversSeveralDepartments(): void {
		$perDepartment = [];
		foreach (self::part()['objects'] as $object) {
			$department = $object['data']['costCenter'];
			$perDepartment[$department] = ($perDepartment[$department] ?? 0) + $object['data']['totalExclVat'];
		}

		$this->assertGreaterThanOrEqual(expected: 5, actual: count($perDepartment));
		$this->assertSame(expected: 28170000, actual: $perDepartment['Sociaal domein']);
	}//end testTheSpendCoversSeveralDepartments()
}//end class
