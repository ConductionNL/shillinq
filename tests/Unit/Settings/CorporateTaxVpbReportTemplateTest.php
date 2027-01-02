<?php

/**
 * The corporate tax (Vpb) report templates give the figures the removed TaxReportCalculator gave.
 *
 * The fragment's sections and its `taxableIncomeEffect` calculation are evaluated
 * here with the operators of OpenRegister's CalculationEvaluator (if, eq, lit, prop,
 * abs, -) and the engine's filter semantics (equal, or one of a list). OpenRegister is
 * not a composer dependency of this app, so the engine itself is not loaded.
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
 * @spec openspec/changes/corporate-tax-vpb-report-template/specs/bookkeeping-vpb-corporate-tax/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Settings;

use PHPUnit\Framework\TestCase;

/**
 * The shipped templates against the figures the removed calculator produced on this fixture.
 *
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 */
final class CorporateTaxVpbReportTemplateTest extends TestCase {

	private const FRAGMENT = __DIR__ . '/../../../lib/Settings/register.d/reporting-corporate-tax-vpb.json';

	/**
	 * Fixture lines: every bucket, an ordinary asset line, and an elimination line.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private static function lines(): array {
		$base = ['administrationId' => 'a1', 'periodId' => '2026-Q1', 'fiscalYearId' => 'fy26', 'eliminationFlag' => false];
		$rows = [
			['accountNumber' => '8000', 'accountName' => 'Sales', 'accountType' => 'revenue', 'taxTreatment' => 'normal', 'amount' => 1000.10],
			['accountNumber' => '8000', 'accountName' => 'Sales', 'accountType' => 'revenue', 'taxTreatment' => 'deductible', 'amount' => 200],
			['accountNumber' => '4000', 'accountName' => 'Rent', 'accountType' => 'expenses', 'taxTreatment' => 'normal', 'amount' => 300.25],
			['accountNumber' => '4100', 'accountName' => 'Gifts', 'accountType' => 'expenses', 'taxTreatment' => 'nonDeductible', 'amount' => 50],
			['accountNumber' => '8100', 'accountName' => 'Dividend', 'accountType' => 'revenue', 'taxTreatment' => 'special', 'amount' => 75.5],
			['accountNumber' => '1000', 'accountName' => 'Bank', 'accountType' => 'assets', 'taxTreatment' => 'normal', 'amount' => 999],
			['accountNumber' => '8000', 'accountName' => 'Sales', 'accountType' => 'revenue', 'taxTreatment' => 'normal',
				'amount' => 40, 'eliminationFlag' => true],
			['accountNumber' => '8000', 'accountName' => 'Sales', 'accountType' => 'revenue', 'taxTreatment' => 'normal',
				'amount' => 10, 'administrationId' => 'other'],
		];

		return array_map(static fn (array $row): array => $row + $base, $rows);

	}//end lines()

	/**
	 * One of the fragment's templates.
	 *
	 * @param int $index The template's place in the fragment.
	 *
	 * @return array<string, mixed>
	 */
	private static function template(int $index = 0): array {
		$fragment = json_decode((string)file_get_contents(self::FRAGMENT), true, 512, JSON_THROW_ON_ERROR);

		return $fragment['components']['objects'][$index];

	}//end template()

	/**
	 * Lines the template's data source reads for a quarter of administration a1.
	 *
	 * @param array<string, mixed> $template The template.
	 * @param string               $param    The period parameter's name.
	 * @param string               $value    Its value.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private static function source(array $template, string $param, string $value): array {
		$params = ['administrationId' => 'a1', $param => $value];
		$filters = [];
		foreach ($template['dataSource']['filters'] as $field => $filter) {
			$filters[$field] = $filter;
			if (is_array($filter) === true && isset($filter['$param']) === true) {
				$filters[$field] = $params[$filter['$param']];
			}
		}

		return self::matching(lines: self::lines(), filters: $filters);

	}//end source()

	/**
	 * Lines whose fields equal, or are one of, the filter values.
	 *
	 * @param array<int, array<string, mixed>> $lines   The lines.
	 * @param array<string, mixed>             $filters The filters.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private static function matching(array $lines, array $filters): array {
		return array_values(
			array_filter(
				$lines,
				static function (array $line) use ($filters): bool {
					foreach ($filters as $field => $want) {
						$have = ($line[$field] ?? null);
						$allowed = [$want];
						if (is_array($want) === true) {
							$allowed = $want;
						}

						if (in_array($have, $allowed, true) === false) {
							return false;
						}
					}

					return true;
				}
			)
		);

	}//end matching()

	/**
	 * CalculationEvaluator's operators used by the declared expression.
	 *
	 * @param mixed                $node The expression node.
	 * @param array<string, mixed> $line The line.
	 *
	 * @return mixed
	 */
	private static function evaluate(mixed $node, array $line): mixed {
		$operator = array_key_first($node);
		$args     = $node[$operator];

		return match ($operator) {
			'lit' => $args,
			'prop' => ($line[$args] ?? null),
			'eq' => self::operand(args: $args, index: 0, line: $line) === self::operand(args: $args, index: 1, line: $line),
			'abs' => abs((float)self::operand(args: $args, index: 0, line: $line)),
			'-' => (float)self::operand(args: $args, index: 0, line: $line) - (float)self::operand(args: $args, index: 1, line: $line),
			'if' => self::operand(args: $args, index: self::branch(args: $args, line: $line), line: $line),
			default => self::fail('Operator ' . $operator . ' is not modelled by this test.'),
		};

	}//end evaluate()

	/**
	 * One operand of an operator, evaluated.
	 *
	 * @param array<int, mixed>    $args  The operands.
	 * @param int                  $index Which one.
	 * @param array<string, mixed> $line  The line.
	 *
	 * @return mixed
	 */
	private static function operand(array $args, int $index, array $line): mixed {
		return self::evaluate(node: $args[$index], line: $line);

	}//end operand()

	/**
	 * Which operand of an `if` applies: the second when the condition holds, else the third.
	 *
	 * @param array<int, mixed>    $args The operands.
	 * @param array<string, mixed> $line The line.
	 *
	 * @return int
	 */
	private static function branch(array $args, array $line): int {
		if (self::operand(args: $args, index: 0, line: $line) === true) {
			return 1;
		}

		return 2;

	}//end branch()

	/**
	 * Every section of the template evaluated on the selected lines.
	 *
	 * @param array<string, mixed>             $template The template.
	 * @param array<int, array<string, mixed>> $lines    The selected lines.
	 *
	 * @return array<string, mixed>
	 */
	private static function render(array $template, array $lines): array {
		$fragment = json_decode((string)file_get_contents(self::FRAGMENT), true, 512, JSON_THROW_ON_ERROR);
		$effect   = $fragment['components']['schemas']['GLLine']['x-openregister-calculations']['taxableIncomeEffect']['expression'];
		$lines    = array_map(static fn (array $line): array => $line + ['taxableIncomeEffect' => self::evaluate(node: $effect, line: $line)], $lines);

		$figures = [];
		foreach ($template['sections'] as $section) {
			$figures[$section['key']] = self::section(section: $section, rows: self::matching(lines: $lines, filters: ($section['filters'] ?? [])));
		}

		return $figures;

	}//end render()

	/**
	 * One section over its rows: a sum, or a sum per group.
	 *
	 * @param array<string, mixed>             $section The section.
	 * @param array<int, array<string, mixed>> $rows    The rows it counts.
	 *
	 * @return mixed
	 */
	private static function section(array $section, array $rows): mixed {
		if ($section['type'] === 'total') {
			return array_sum(array_column($rows, $section['field']));
		}

		$groups = [];
		foreach ($rows as $row) {
			$key          = (string)$row[$section['groupBy']];
			$groups[$key] = (($groups[$key] ?? 0.0) + (float)$row[$section['field']]);
		}

		ksort($groups, SORT_STRING);

		return $groups;

	}//end section()

	/**
	 * Both templates are report-templates objects over GLLine with their period parameter.
	 *
	 * @return void
	 */
	public function testTheTemplatesAreShippedForTheEngine(): void {
		foreach ([0 => ['corporate-tax-vpb-report', 'periodId'], 1 => ['corporate-tax-vpb-annual-report', 'fiscalYearId']] as $index => [$slug, $param]) {
			$template = self::template(index: $index);
			self::assertSame('report-templates', $template['@self']['schema']);
			self::assertSame($slug, $template['slug']);
			self::assertSame($slug, $template['@self']['slug']);
			self::assertSame('GLLine', $template['dataSource']['schema']);
			self::assertSame(['administrationId', $param], array_column($template['parameters'], 'name'));
			self::assertSame(['$param' => $param], $template['dataSource']['filters'][$param]);
			self::assertFalse($template['dataSource']['filters']['eliminationFlag']);
			self::assertContains('csv', $template['formats']);
		}

	}//end testTheTemplatesAreShippedForTheEngine()

	/**
	 * The buckets, net taxable income and the amount per account equal the removed calculator's.
	 *
	 * @return void
	 */
	public function testTheTemplateGivesTheOldFigures(): void {
		$template = self::template();
		$new      = self::render(template: $template, lines: self::source(template: $template, param: 'periodId', value: '2026-Q1'));

		// Recorded from TaxReportCalculator::aggregate() (removed in this change) on the
		// a1 lines of the fixture without the elimination line and the other administration.
		$old = [
			'revenue' => 1200.1,
			'operatingExpenses' => 300.25,
			'nonOperating' => 50.0,
			'specialDeductions' => 75.5,
			'netTaxableIncome' => 874.35,
			'accounts' => ['1000' => 999.0, '4000' => 300.25, '4100' => 50.0, '8000' => 1200.1, '8100' => 75.5],
		];

		foreach ($old as $key => $expected) {
			self::assertEqualsWithDelta($expected, $new[$key], 0.001, $key);
		}

	}//end testTheTemplateGivesTheOldFigures()

	/**
	 * The annual template selects on the fiscal year.
	 *
	 * @return void
	 */
	public function testTheAnnualTemplateReadsTheWholeFiscalYear(): void {
		$template = self::template(index: 1);
		$new      = self::render(template: $template, lines: self::source(template: $template, param: 'fiscalYearId', value: 'fy26'));

		self::assertEqualsWithDelta(1200.10, $new['revenue'], 0.001);
		self::assertSame([], self::source(template: $template, param: 'fiscalYearId', value: 'fy25'));

	}//end testTheAnnualTemplateReadsTheWholeFiscalYear()
}//end class
