<?php

/**
 * Unit tests for the profit and loss statement report template fragment.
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
 * @spec openspec/changes/profit-and-loss-on-the-engine/specs/bookkeeping-financial-statements/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Settings;

use PHPUnit\Framework\TestCase;

/**
 * The template `statement-profit-and-loss-statement` reads the lines the result stamp marks and splits them
 * into revenue and expenses the way the old StatementCalculator did.
 */
final class ProfitAndLossTemplateTest extends TestCase {

	/**
	 * The template object as shipped in the fragment.
	 *
	 * @return array<string, mixed>
	 */
	private function template(): array {
		$path     = __DIR__ . '/../../../lib/Settings/register.d/report-template-profit-and-loss-statement.json';
		$fragment = json_decode((string) file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);
		$objects  = $fragment['components']['objects'];
		$this->assertCount(1, $objects);

		return $objects[0];
	}//end template()

	/**
	 * A section of the template by its key.
	 *
	 * @param string $key The section key.
	 *
	 * @return array<string, mixed>
	 */
	private function section(string $key): array {
		foreach ($this->template()['sections'] as $section) {
			if ($section['key'] === $key) {
				return $section;
			}
		}

		$this->fail('No section ' . $key);
	}//end section()

	/**
	 * The template is a seed of the engine's report-templates register, owned by shillinq.
	 *
	 * @return void
	 */
	public function testTemplateIsAShillinqSeedOfTheReportTemplatesRegister(): void {
		$template = $this->template();

		$this->assertSame('report-templates', $template['@self']['register']);
		$this->assertSame('report-templates', $template['@self']['schema']);
		$this->assertSame('statement-profit-and-loss-statement', $template['@self']['slug']);
		$this->assertSame('statement-profit-and-loss-statement', $template['slug']);
		$this->assertSame('shillinq', $template['app']);
	}//end testTemplateIsAShillinqSeedOfTheReportTemplatesRegister()

	/**
	 * Only posted result lines of one administration count, dated on the line's own posting date.
	 *
	 * @return void
	 */
	public function testTemplateReadsTheResultLinesOfOneAdministration(): void {
		$template = $this->template();

		$this->assertSame(['shillinq', 'GLLine'], [$template['dataSource']['register'], $template['dataSource']['schema']]);
		$this->assertSame(
			['administrationId' => ['$param' => 'administrationId'], 'countsInResult' => true, 'accountClass' => 'pnl'],
			$template['dataSource']['filters']
		);
		$this->assertSame('postingDate', $template['dateField']);
		$this->assertSame([['name' => 'administrationId', 'type' => 'string', 'required' => true]], $template['parameters']);
	}//end testTemplateReadsTheResultLinesOfOneAdministration()

	/**
	 * Revenue sums the credit-positive amount per account; expenses sum its negation, so costs show positive.
	 *
	 * @return void
	 */
	public function testRevenueAndExpensesSplitOnTheStampedResultSection(): void {
		$revenue  = $this->section('revenue');
		$expenses = $this->section('expenses');

		$this->assertSame(['resultSection' => 'revenue'], $revenue['filters']);
		$this->assertSame(['sum', 'signedAmount'], [$revenue['metric'], $revenue['field']]);
		$this->assertSame(['accountType' => 'revenue'], $revenue['rollUp']['filters']);
		$this->assertSame(['resultSection' => 'expense'], $expenses['filters']);
		$this->assertSame(['accountType' => 'expenses'], $expenses['rollUp']['filters']);
		$this->assertSame(['sumexpr', '0 - signedAmount'], [$expenses['metric'], $expenses['expression']]);

		foreach ([$revenue, $expenses] as $section) {
			$this->assertSame('grouped', $section['type']);
			$this->assertSame('accountNumber', $section['groupBy']);
			$this->assertSame('Account', $section['rollUp']['schema']);
			$this->assertSame(['accountNumber', 'parentAccountNumber', 'name'], [$section['rollUp']['key'], $section['rollUp']['parent'], $section['rollUp']['label']]);
			$this->assertTrue($section['compareWithPreviousPeriod']);
			$this->assertTrue($section['compareWithPreviousYear']);
		}
	}//end testRevenueAndExpensesSplitOnTheStampedResultSection()

	/**
	 * The result sums the signed amount over every result line: revenue minus expenses.
	 *
	 * @return void
	 */
	public function testResultIsTheSignedSumOverBothSides(): void {
		$result = $this->section('result');

		$this->assertSame('total', $result['type']);
		$this->assertSame(['sum', 'signedAmount'], [$result['metric'], $result['field']]);
		$this->assertArrayNotHasKey('filters', $result);
	}//end testResultIsTheSignedSumOverBothSides()
}//end class
