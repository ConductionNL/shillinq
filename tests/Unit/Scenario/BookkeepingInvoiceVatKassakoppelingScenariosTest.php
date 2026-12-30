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

	/**
	 * Scenario: May 2026 totals.
	 *
	 * The declared `vatByPeriod` aggregation is evaluated over the scenario's records: only
	 * `issued` records count, so the `paid` record does not count twice.
	 *
	 * @return void
	 */
	public function testMay2026Totals(): void {
		$aggregation = RegisterSchema::schema(slug: 'VATAuditRecord')['x-openregister-aggregations']['vatByPeriod'];
		self::assertSame(['administrationId', 'settlementPeriod'], $aggregation['groupBy']);

		$records = [
			[
				'administrationId' => 'adm-1',
				'settlementPeriod' => '2026-05',
				'lifecycleEvent' => 'issued',
				'invoiceNumber' => 'INV-1',
				'lineAmount' => 100.00,
				'vatRate' => 21,
				'vatAmount' => 21.00,
			],
			[
				'administrationId' => 'adm-1',
				'settlementPeriod' => '2026-05',
				'lifecycleEvent' => 'issued',
				'invoiceNumber' => 'INV-2',
				'lineAmount' => 200.00,
				'vatRate' => 9,
				'vatAmount' => 18.00,
			],
			[
				'administrationId' => 'adm-1',
				'settlementPeriod' => '2026-05',
				'lifecycleEvent' => 'issued',
				'invoiceNumber' => 'INV-3',
				'lineAmount' => 300.00,
				'vatRate' => 0,
				'vatAmount' => 0.00,
			],
			[
				'administrationId' => 'adm-1',
				'settlementPeriod' => '2026-05',
				'lifecycleEvent' => 'paid',
				'invoiceNumber' => 'INV-1',
				'lineAmount' => 100.00,
				'vatRate' => 21,
				'vatAmount' => 21.00,
			],
			[
				'administrationId' => 'adm-1',
				'settlementPeriod' => '2026-06',
				'lifecycleEvent' => 'issued',
				'invoiceNumber' => 'INV-4',
				'lineAmount' => 50.00,
				'vatRate' => 21,
				'vatAmount' => 10.50,
			],
		];

		$totals = $this->aggregate(aggregation: $aggregation, records: $records, administration: 'adm-1', period: '2026-05');

		self::assertEqualsWithDelta(600.00, $totals['totalNetAmount'], 0.001);
		self::assertEqualsWithDelta(21.00, $totals['totalVAT21'], 0.001);
		self::assertEqualsWithDelta(18.00, $totals['totalVAT9'], 0.001);
		self::assertEqualsWithDelta(0.00, $totals['totalVAT6'], 0.001);
		self::assertEqualsWithDelta(0.00, $totals['totalVAT0'], 0.001);
		self::assertEqualsWithDelta(639.00, $totals['totalGrossAmount'], 0.001);
		self::assertSame(3, $totals['invoiceCount']);
		self::assertSame(3, $totals['recordCount']);
	}//end testMay2026Totals()

	/**
	 * Scenario: A bookkeeper opens one period.
	 *
	 * The manifest declares the VAT by Period index under Taxes with the eight columns, whose
	 * rows open the VAT Reconciliation detail page with its four sidebar tabs.
	 *
	 * @return void
	 */
	public function testABookkeeperOpensOnePeriod(): void {
		$manifest = json_decode((string)file_get_contents(dirname(__DIR__, 3) . '/src/manifest.json'), true, flags: JSON_THROW_ON_ERROR);
		$pages    = [];
		foreach ($manifest['pages'] as $page) {
			$pages[$page['id']] = $page;
		}

		$index = $pages['VATByPeriod'];
		self::assertSame('index', $index['type']);
		self::assertSame('/belastingen/vat-by-period', $index['route']);
		self::assertSame('settlementPeriod', $index['config']['groupBy']);
		self::assertSame(
			['settlementPeriod', 'totalNetAmount', 'totalVAT21', 'totalVAT9', 'totalVAT6', 'totalVAT0', 'totalGrossAmount', 'invoiceCount'],
			array_column($index['config']['columns'], 'key')
		);
		self::assertSame('VATReconciliation', $index['config']['detailRoute']);

		$detail = $pages['VATReconciliation'];
		self::assertSame('detail', $detail['type']);
		self::assertSame('/belastingen/vat-by-period/:settlementPeriod', $detail['route']);
		self::assertSame('VATByPeriod', $detail['config']['indexRoute']);
		self::assertSame('settlementPeriod', $detail['config']['filterParam']);
		self::assertSame(
			['VAT Audit Records', 'GL Account Balances', 'Ready for Filing', 'Audit Trail'],
			array_column($detail['config']['sidebarProps']['tabs'], 'label')
		);

		$taxChildren = [];
		foreach ($manifest['menu'] as $entry) {
			if ($entry['id'] === 'Taxes') {
				$taxChildren = array_column($entry['children'], 'route');
			}
		}

		self::assertContains('VATByPeriod', $taxChildren);
		self::assertNotContains('VATByPeriod', array_column($manifest['menu'], 'route'));
	}//end testABookkeeperOpensOnePeriod()

	/**
	 * Evaluate a declared aggregation over records for one administration and period.
	 *
	 * Understands the forms the register declares: SUM(field), SUM(field WHERE other=value),
	 * COUNT(DISTINCT field), COUNT(*) and a sum of earlier results.
	 *
	 * @param array<string, mixed>             $aggregation    The x-openregister-aggregations entry.
	 * @param array<int, array<string, mixed>> $records        The records.
	 * @param string                           $administration The administration to read.
	 * @param string                           $period         The settlement period to read.
	 *
	 * @return array<string, float|int> The computed values.
	 */
	private function aggregate(array $aggregation, array $records, string $administration, string $period): array {
		$rows = array_values(
			array_filter(
				$records,
				static function (array $record) use ($aggregation, $administration, $period): bool {
					foreach ($aggregation['filter'] as $field => $value) {
						if ($record[$field] !== $value) {
							return false;
						}
					}

					return $record['administrationId'] === $administration && $record['settlementPeriod'] === $period;
				}
			)
		);

		$result = [];
		foreach ($aggregation['compute'] as $name => $expression) {
			if (preg_match('/^SUM\((\w+) WHERE (\w+)=(\d+)\)$/', $expression, $m) === 1) {
				$result[$name] = array_sum(array_column(array_filter($rows, static fn (array $r): bool => (string)$r[$m[2]] === $m[3]), $m[1]));
			} elseif (preg_match('/^SUM\((\w+)\)$/', $expression, $m) === 1) {
				$result[$name] = array_sum(array_column($rows, $m[1]));
			} elseif (preg_match('/^COUNT\(DISTINCT (\w+)\)$/', $expression, $m) === 1) {
				$result[$name] = count(array_unique(array_column($rows, $m[1])));
			} elseif ($expression === 'COUNT(*)') {
				$result[$name] = count($rows);
			} else {
				$result[$name] = array_sum(array_map(static fn (string $term): float|int => $result[trim($term)], explode('+', $expression)));
			}
		}

		return $result;
	}//end aggregate()
}//end class
