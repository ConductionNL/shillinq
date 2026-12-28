<?php

/**
 * Unit tests for the cancellation reasons report: the aggregation the register declares and the Reports page that
 * charts it, both reading the flat fields the cancellation action writes.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Settings
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/recurring-invoicing/spec.md
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters

namespace OCA\Shillinq\Tests\Unit\Settings;

use PHPUnit\Framework\TestCase;

/**
 * Reads the sales-cancellation register fragment and its manifest fragment.
 */
final class CancellationReasonsReportTest extends TestCase {

	/**
	 * The RecurringInvoiceProfile schema of the register fragment.
	 *
	 * @return array<string, mixed>
	 */
	private static function profileSchema(): array {
		$path = dirname(__DIR__, 3) . '/lib/Settings/register.d/sales-cancellation.json';
		$data = json_decode((string) file_get_contents($path), true);

		return $data['components']['schemas']['RecurringInvoiceProfile'];

	}//end profileSchema()

	/**
	 * The page the manifest fragment declares for the report.
	 *
	 * @return array<string, mixed>
	 */
	private static function reportPage(): array {
		$path = dirname(__DIR__, 3) . '/src/manifest.d/sales-cancellation.json';
		$data = json_decode((string) file_get_contents($path), true);

		return $data['pages'][0];

	}//end reportPage()

	/**
	 * The aggregation counts ended subscriptions and sums their lost monthly amount per quarter and reason code.
	 *
	 * @return void
	 */
	public function testTheAggregationGroupsEndedSubscriptionsByQuarterAndReason(): void {
		$schema      = self::profileSchema();
		$aggregation = $schema['x-openregister-aggregations']['cancellationReasons'];

		self::assertSame(['status' => 'ended'], $aggregation['filter']);
		self::assertSame(['cancellationQuarter', 'cancellationReasonCode'], $aggregation['groupBy']);
		self::assertSame(
			[
				['metric' => 'count', 'field' => 'id', 'as' => 'endedCount'],
				['metric' => 'sum', 'field' => 'cancellationMonthlyAmount', 'as' => 'lostMonthlyAmount'],
			],
			$aggregation['metrics']
		);

		foreach (['cancellationQuarter', 'cancellationReasonCode', 'cancellationMonthlyAmount'] as $field) {
			self::assertArrayHasKey($field, $schema['properties'], $field . ' is a declared property to group or sum on');
		}

	}//end testTheAggregationGroupsEndedSubscriptionsByQuarterAndReason()

	/**
	 * The Reports page charts the ended subscriptions per quarter and the lost amount per reason, and lists them.
	 *
	 * @return void
	 */
	public function testTheReportPageChartsTheSameFields(): void {
		$page = self::reportPage();
		self::assertSame('/reports/cancellation-reasons', $page['route']);

		$widgets = [];
		foreach ($page['config']['widgets'] as $widget) {
			$widgets[$widget['id']] = $widget['content'];
		}

		$perQuarter = $widgets['per-quarter']['dataSource'];
		self::assertSame(['status' => 'ended'], $perQuarter['filter']);
		self::assertSame(['groupBy' => 'cancellationQuarter', 'metric' => 'count'], $perQuarter['aggregate']);

		$lost = $widgets['lost-per-reason']['dataSource'];
		self::assertSame(['status' => 'ended'], $lost['filter']);
		self::assertSame(
			['groupBy' => 'cancellationReasonCode', 'metric' => 'sum', 'sumField' => 'cancellationMonthlyAmount'],
			$lost['aggregate']
		);

		$columns = array_column($widgets['ended']['columns'], 'key');
		self::assertSame(['name', 'cancellationQuarter', 'cancellationReasonCode', 'cancellationMonthlyAmount'], $columns);

	}//end testTheReportPageChartsTheSameFields()

}//end class
