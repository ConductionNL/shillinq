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
 * @spec openspec/changes/emu-balance-report-template/specs/bookkeeping-emu-reporting/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

// phpcs:disable CustomSniffs.Functions.NamedParameters

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Settings;

use OCA\Shillinq\Support\Cents;
use PHPUnit\Framework\TestCase;

/**
 * The `emu-balance-report` template gives the same ten CBS rows as the
 * removed EmuReportingService::renderCbsTussenregels() on the same fixture.
 * That method's computation is kept below as oldRows(), unchanged, so the
 * parity stays checkable after the app's own report code is gone.
 *
 * The test reads each metric section of the template and evaluates its
 * expression on the fixture objects in the only forms the template uses:
 * `0`, `SUM(field)` over the EMU report, and a difference of conditional sums
 * `SUM(amount, type='..' AND direction='..')` over the adjustments.
 *
 * @coversNothing
 */
final class EmuBalanceReportTemplateTest extends TestCase {

	private const TEMPLATE = __DIR__.'/../../../lib/Settings/register.d/emu-balance-report-template.json';

	private const SCHEMAS = __DIR__.'/../../../lib/Settings/register.d/bookkeeping-emu-reporting.json';

	/**
	 * The EMU report of the fixture.
	 *
	 * @var array<string, float>
	 */
	private const REPORT = [
		'municipalAccountingBalanceRevenueExpenses' => 4200000.0,
		'emuBalanceCalculated'                      => -2300000.0,
	];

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
	 * Adjustments of every type and direction, with amounts that do not cancel.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private static function adjustments(): array {
		$types = self::read(self::SCHEMAS)['components']['schemas']['EMUAdjustment']['properties']['type']['enum'];
		$rows  = [];
		foreach ($types as $i => $type) {
			$rows[] = ['type' => $type, 'direction' => 'balance-increasing', 'amount' => (1000.0 * ($i + 1)) + 0.25];
			$rows[] = ['type' => $type, 'direction' => 'balance-decreasing', 'amount' => (300.0 * ($i + 1)) + 0.1];
			$rows[] = ['type' => $type, 'direction' => 'balance-neutral', 'amount' => 77.0];
		}

		return $rows;
	}

	/**
	 * The ten rows the removed EmuReportingService::renderCbsTussenregels()
	 * returned, computed as it did: amounts summed per type in cents, a
	 * balance-decreasing adjustment negative and a balance-neutral one zero.
	 *
	 * @param float                            $bbvNetResult The BBV balance of income and expenses.
	 * @param array<int, array<string, mixed>> $adjustments  The EMU adjustments.
	 * @param float                            $emuBalance   The calculated EMU balance.
	 *
	 * @return array<int, array{rule: int, amount: float}>
	 */
	private static function oldRows(float $bbvNetResult, array $adjustments, float $emuBalance): array {
		$cents = [];
		foreach ($adjustments as $adjustment) {
			$amount    = Cents::fromEuros(amount: ($adjustment['amount'] ?? 0));
			$direction = (string)($adjustment['direction'] ?? 'balance-neutral');
			if ($direction === 'balance-decreasing') {
				$amount = -1 * $amount;
			} elseif ($direction === 'balance-neutral') {
				$amount = 0;
			}

			$type         = (string)($adjustment['type'] ?? '');
			$cents[$type] = (($cents[$type] ?? 0) + $amount);
		}

		$sum = static fn (string $type): float => (float)(($cents[$type] ?? 0) / 100);

		$amounts = [
			$bbvNetResult,
			$sum('elimination-withdrawal-reserve'),
			(-1.0 * $sum('addition-gross-investment')),
			0.0,
			$sum('elimination-book-profit-divestment'),
			$sum('elimination-depreciation'),
			$sum('elimination-provision-contribution'),
			0.0,
			$sum('elimination-book-profit-divestment'),
			$emuBalance,
		];
		$rows    = [];
		foreach ($amounts as $i => $amount) {
			$rows[] = ['rule' => ($i + 1), 'amount' => round($amount, 2)];
		}

		return $rows;
	}

	/**
	 * Evaluate one metric expression of the template on the fixture.
	 *
	 * @param array<string, mixed>             $section     The metric section.
	 * @param array<int, array<string, mixed>> $adjustments The EMU adjustments.
	 *
	 * @return float The figure, rounded to the section's decimals.
	 */
	private static function evaluate(array $section, array $adjustments): float {
		$expression = trim((string)$section['expression']);
		$decimals   = (int)($section['decimals'] ?? 1);
		if ($expression === '0') {
			return 0.0;
		}

		if (preg_match('/^SUM\((\w+)\)$/', $expression, $m) === 1) {
			self::assertSame('EMUReport', $section['schema'] ?? null, "{$section['key']} reads the EMU report");
			self::assertSame(['id' => ['$param' => 'reportId']], $section['filters'] ?? null);

			return round(self::REPORT[$m[1]], $decimals);
		}

		$sum   = "SUM\\(amount, type='([a-z-]+)' AND direction='(balance-[a-z]+)'\\)";
		$found = preg_match("/^$sum - $sum$/", $expression, $m);
		self::assertSame(1, $found, "{$section['key']}: unexpected expression $expression");
		self::assertArrayNotHasKey('schema', $section, "{$section['key']} reads the adjustments");

		$total = 0.0;
		foreach ([[$m[1], $m[2], 1.0], [$m[3], $m[4], -1.0]] as [$type, $direction, $sign]) {
			foreach ($adjustments as $adjustment) {
				if ($adjustment['type'] === $type && $adjustment['direction'] === $direction) {
					$total += ($sign * $adjustment['amount']);
				}
			}
		}

		return round($total, $decimals);
	}

	/**
	 * The template takes the report as a required parameter and reads its adjustments.
	 *
	 * @return void
	 */
	public function testTheReportIsARequiredParameter(): void {
		$template = self::template();
		self::assertSame('emu-balance-report', $template['slug']);
		self::assertSame('shillinq', $template['app']);
		self::assertSame([['name' => 'reportId', 'type' => 'string', 'required' => true]], $template['parameters']);
		self::assertSame('EMUAdjustment', $template['dataSource']['schema']);
		self::assertSame(['reportId' => ['$param' => 'reportId']], $template['dataSource']['filters']);
	}

	/**
	 * Every row equals the old code's row, in the same order.
	 *
	 * @return void
	 */
	public function testTheTenRowsEqualTheOldFigures(): void {
		$adjustments = self::adjustments();
		$old         = self::oldRows(
			self::REPORT['municipalAccountingBalanceRevenueExpenses'],
			$adjustments,
			self::REPORT['emuBalanceCalculated']
		);

		$sections = self::template()['sections'];
		self::assertCount(10, $sections);
		foreach ($sections as $i => $section) {
			self::assertSame('metric', $section['type']);
			self::assertSame(2, $section['decimals']);
			self::assertSame(
				$old[$i]['amount'],
				self::evaluate($section, $adjustments),
				"row {$old[$i]['rule']} ({$section['key']})"
			);
		}
	}

	/**
	 * The EMU return's export actions render this template for that return, in
	 * formats the template offers, with exactly its parameters.
	 *
	 * @return void
	 */
	public function testTheExportActionsRenderTheTemplateForTheReturn(): void {
		$manifest = self::read(__DIR__.'/../../../src/manifest.json');
		$pages    = array_column($manifest['pages'], null, 'id');
		self::assertArrayHasKey('EmuReportDetail', $pages);
		$page = $pages['EmuReportDetail'];
		self::assertSame('EMUReport', $page['config']['schema']);

		$template   = self::template();
		$parameters = array_column($template['parameters'], 'name');
		$actions    = $page['config']['actions'];
		self::assertCount(2, $actions);
		foreach ($actions as $action) {
			self::assertSame('POST', $action['method']);
			self::assertSame('/apps/openregister/api/reports/generate', $action['url']);
			self::assertSame('emu-balance-report', $action['payload']['templateId']);
			self::assertContains($action['payload']['format'], $template['formats']);
			self::assertSame(['reportId' => '@object.id'], $action['payload']['parameters']);
			self::assertSame($parameters, array_keys($action['payload']['parameters']));
		}
	}

	/**
	 * A balance-neutral adjustment changes no row.
	 *
	 * @return void
	 */
	public function testANeutralAdjustmentCountsForNothing(): void {
		$adjustments = [['type' => 'elimination-depreciation', 'direction' => 'balance-neutral', 'amount' => 500.0]];
		foreach (self::template()['sections'] as $section) {
			if (isset($section['schema']) === false) {
				self::assertSame(0.0, self::evaluate($section, $adjustments), $section['key']);
			}
		}
	}
}
