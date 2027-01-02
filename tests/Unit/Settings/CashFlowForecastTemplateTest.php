<?php

/**
 * @category Tests
 * @package  OCA\Shillinq\Tests\Unit\Settings
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/cash-flow-forecast-template/specs/bookkeeping-cashflow-13wk/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

// phpcs:disable CustomSniffs.Functions.NamedParameters

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Settings;

use PHPUnit\Framework\TestCase;

/**
 * The `cash-flow-forecast` report template declares the same figures the
 * removed cash flow report code produced: the weeks in order, the five
 * customers with the largest summed open receivables, and the recurring costs.
 *
 * @coversNothing
 */
final class CashFlowForecastTemplateTest extends TestCase {

	private const TEMPLATE = __DIR__.'/../../../lib/Settings/register.d/cash-flow-forecast-template.json';

	private const SCHEMAS = __DIR__.'/../../../lib/Settings/register.d/zzp-cashflow-13wk.json';

	/**
	 * Decode a JSON file.
	 *
	 * @param string $file The file.
	 *
	 * @return array<string, mixed>
	 */
	private static function read(string $file): array {
		return json_decode((string)file_get_contents($file), true, 512, JSON_THROW_ON_ERROR);
	}

	/**
	 * The template object.
	 *
	 * @return array<string, mixed>
	 */
	private static function template(): array {
		$objects = self::read(self::TEMPLATE)['components']['objects'];
		self::assertCount(1, $objects);

		return $objects[0];
	}

	/**
	 * A section of the template by key.
	 *
	 * @param string $key The section key.
	 *
	 * @return array<string, mixed>
	 */
	private static function section(string $key): array {
		foreach (self::template()['sections'] as $section) {
			if ($section['key'] === $key) {
				return $section;
			}
		}

		self::fail('no section '.$key);
	}

	/**
	 * The property names a schema of the cash flow register declares.
	 *
	 * @param string $schema The schema name.
	 *
	 * @return list<string>
	 */
	private static function properties(string $schema): array {
		return array_keys(self::read(self::SCHEMAS)['components']['schemas'][$schema]['properties']);
	}

	/**
	 * The old export's top customers: open amounts summed per customer, the largest five.
	 *
	 * @param list<array<string, mixed>> $projections The receivables projections of one horizon.
	 *
	 * @return array<string, float>
	 */
	private static function oldTopCustomers(array $projections): array {
		$sums = [];
		foreach ($projections as $projection) {
			$sums[$projection['customerId']] = ($sums[$projection['customerId']] ?? 0.0) + $projection['outstandingAmount'];
		}

		arsort($sums);

		return array_slice($sums, 0, 5, true);
	}

	/**
	 * The template takes the horizon and the administration as required parameters.
	 *
	 * @return void
	 */
	public function testParametersAreRequired(): void {
		$parameters = [];
		foreach (self::template()['parameters'] as $parameter) {
			$parameters[$parameter['name']] = $parameter['required'];
		}

		$this->assertSame(['horizonId' => true, 'administrationId' => true], $parameters);
	}

	/**
	 * The weeks list reads the week schema's own fields, in week order, at most 13 rows.
	 *
	 * @return void
	 */
	public function testWeeksAreListedInOrder(): void {
		$weeks = self::section('weeks');

		$this->assertSame('rows', $weeks['type']);
		$this->assertSame(['field' => 'weekNumber', 'direction' => 'asc'], $weeks['sort']);
		$this->assertSame(13, $weeks['limit']);
		foreach ($weeks['columns'] as $column) {
			$this->assertContains($column['field'], self::properties('CashflowWeek'));
		}

		foreach (['totalInflows' => 'inflows_total', 'totalOutflows' => 'outflows_total', 'totalNetMovement' => 'netMovement'] as $key => $field) {
			$total = self::section($key);
			$this->assertSame(['total', 'sum', $field], [$total['type'], $total['metric'], $total['field']]);
			$this->assertContains($field, self::properties('CashflowWeek'));
		}
	}

	/**
	 * The top customers are summed per customer and cut at five, as the old export did.
	 *
	 * @return void
	 */
	public function testTopCustomersMatchTheOldFigures(): void {
		$section = self::section('topCustomers');

		$this->assertSame('grouped', $section['type']);
		$this->assertSame('CashflowARProjection', $section['schema']);
		$this->assertSame(
			['groupBy' => 'customerId', 'metric' => 'sum', 'field' => 'outstandingAmount'],
			['groupBy' => $section['groupBy'], 'metric' => $section['metric'], 'field' => $section['field']]
		);
		$this->assertSame(['value', 'desc', 5, false], [$section['orderBy'], $section['direction'], $section['limit'], $section['other']]);
		$this->assertSame(['horizonId' => ['$param' => 'horizonId']], $section['filters']);
		foreach (['customerId', 'outstandingAmount', 'horizonId'] as $field) {
			$this->assertContains($field, self::properties('CashflowARProjection'));
		}

		// A customer with two projections counts once, with the sum, and the sixth customer drops out.
		$fixture = [
			['customerId' => 'c1', 'outstandingAmount' => 400.0],
			['customerId' => 'c2', 'outstandingAmount' => 700.0],
			['customerId' => 'c1', 'outstandingAmount' => 400.0],
			['customerId' => 'c3', 'outstandingAmount' => 90.0],
			['customerId' => 'c4', 'outstandingAmount' => 80.0],
			['customerId' => 'c5', 'outstandingAmount' => 70.0],
			['customerId' => 'c6', 'outstandingAmount' => 10.0],
		];
		$this->assertSame(['c1' => 800.0, 'c2' => 700.0, 'c3' => 90.0, 'c4' => 80.0, 'c5' => 70.0], self::oldTopCustomers($fixture));
	}

	/**
	 * The recurring costs are the administration's own rows.
	 *
	 * @return void
	 */
	public function testRecurringCostsAreTheAdministrationsRows(): void {
		$section = self::section('recurringCosts');

		$this->assertSame(['rows', 'CashflowRecurring'], [$section['type'], $section['schema']]);
		$this->assertSame(['administrationId' => ['$param' => 'administrationId']], $section['filters']);
		foreach ($section['columns'] as $column) {
			$this->assertContains($column['field'], self::properties('CashflowRecurring'));
		}
	}

	/**
	 * The Export PDF action sends the engine's generate body: every required
	 * template parameter inside `parameters`, read from the horizon itself.
	 *
	 * @return void
	 */
	public function testExportActionPassesTheTemplateParametersInTheEngineBody(): void {
		$manifest = self::read(__DIR__.'/../../../src/manifest.json');
		$action   = null;
		foreach ($manifest['pages'] as $page) {
			foreach (($page['config']['actions'] ?? []) as $candidate) {
				if (($candidate['id'] ?? '') === 'export-cashflow-pdf') {
					$action = $candidate;
					$this->assertSame('CashflowHorizonDetail', $page['id'], 'Export PDF sits on the horizon detail page');
				}
			}
		}

		$this->assertNotNull($action);
		$this->assertSame('/apps/openregister/api/reports/generate', $action['url']);
		$this->assertArrayNotHasKey('params', $action);
		$this->assertSame(
			[
				'templateId' => 'cash-flow-forecast',
				'format' => 'pdf',
				'dateRange' => ['from' => '@object.horizonStart', 'to' => '@object.horizonEnd'],
				'parameters' => ['horizonId' => '@object.horizonId', 'administrationId' => '@object.administrationId'],
			],
			$action['payload']
		);
		$this->assertArrayHasKey('dateRange', $action['payload'], 'the engine refuses a generate request without a reporting period');
		foreach (self::template()['parameters'] ?? [] as $parameter) {
			if (($parameter['required'] ?? false) === true) {
				$this->assertArrayHasKey($parameter['name'], $action['payload']['parameters']);
			}
		}
	}
}
