<?php

declare(strict_types=1);

/**
 * The cash flow statement as a report template for OpenRegister's engine.
 *
 * The template replaces CashFlowCalculator (shillinq#4287). This test checks
 * that the shipped seed object has the shape the engine reads and that its
 * sections select on the line's own stamped cashFlowCategory. The figures
 * parity test against CashFlowCalculator follows in the same change.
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
 * @spec openspec/changes/cash-flow-statement-template/specs/bookkeeping-financial-statements/spec.md#requirement-the-cash-flow-statement-is-a-report-template-on-the-engine-req-rcf-005
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

namespace OCA\Shillinq\Tests\Unit\Settings;

use OCA\Shillinq\Service\Ledger\GlLineResultStamps;
use PHPUnit\Framework\TestCase;

/**
 * The shipped cash flow statement template.
 */
final class CashFlowStatementReportTemplateTest extends TestCase {

	/**
	 * The register fragment that ships the template.
	 */
	private const FRAGMENT = __DIR__ . '/../../../lib/Settings/register.d/reporting-statement-cash-flow-statement.json';

	/**
	 * The fragment, decoded.
	 *
	 * @return array<string, mixed>
	 */
	private static function fragment(): array {
		return json_decode((string)file_get_contents(self::FRAGMENT), true, 512, JSON_THROW_ON_ERROR);

	}//end fragment()

	/**
	 * The template is a report-templates seed object owned by shillinq, over the counting ledger lines.
	 *
	 * @return void
	 */
	public function testTheTemplateIsShippedForTheEngine(): void {
		$template = self::fragment()['components']['objects'][0];

		self::assertSame('report-templates', $template['@self']['register']);
		self::assertSame('report-templates', $template['@self']['schema']);
		self::assertSame('statement-cash-flow-statement', $template['slug']);
		self::assertSame('statement-cash-flow-statement', $template['@self']['slug']);
		self::assertSame('shillinq', $template['app']);
		self::assertSame('GLLine', $template['dataSource']['schema']);
		self::assertSame('none', $template['dateField']);
		self::assertSame(['administrationId', 'from', 'to'], array_column($template['parameters'], 'name'));
		self::assertSame(['$param' => 'administrationId'], $template['dataSource']['filters']['administrationId']);
		self::assertTrue($template['dataSource']['filters']['countsInResult']);

	}//end testTheTemplateIsShippedForTheEngine()

	/**
	 * Every section the old statement shows is there, selected on the line's own category, never through a relation.
	 *
	 * @return void
	 */
	public function testTheSectionsSelectOnTheStampedCategory(): void {
		$sections = array_column(self::fragment()['components']['objects'][0]['sections'], null, 'key');

		self::assertSame(
			['result', 'depreciation', 'operating', 'investing', 'financing', 'unclassified', 'cashChange', 'difference', 'openingCash'],
			array_keys($sections)
		);
		self::assertSame('working-capital', $sections['operating']['filters']['cashFlowCategory']);
		self::assertSame('fixed-assets', $sections['investing']['filters']['cashFlowCategory']);
		self::assertSame(['in' => ['financing', 'equity']], $sections['financing']['filters']['cashFlowCategory']);
		self::assertSame(GlLineResultStamps::UNCLASSIFIED, $sections['unclassified']['filters']['cashFlowCategory']);
		self::assertSame(GlLineResultStamps::DEPRECIATION, $sections['depreciation']['filters']['cashFlowCategory']);
		self::assertSame('-SUM(signedAmount)', $sections['cashChange']['expression']);
		self::assertSame(['lt' => ['$param' => 'from']], $sections['openingCash']['filters']['transactionId.postingDate']);
		foreach ($sections as $key => $section) {
			self::assertArrayNotHasKey('accountRef.cashFlowCategory', ($section['filters'] ?? []), $key);
		}

	}//end testTheSectionsSelectOnTheStampedCategory()

	/**
	 * Every category the stamp can write is one the GLLine property allows.
	 *
	 * @return void
	 */
	public function testTheLinePropertyAllowsEveryStampedCategory(): void {
		$enum = self::fragment()['components']['schemas']['GLLine']['properties']['cashFlowCategory']['enum'];

		foreach (array_merge(GlLineResultStamps::CASH_FLOW_CATEGORIES, [GlLineResultStamps::UNCLASSIFIED, GlLineResultStamps::DEPRECIATION]) as $category) {
			self::assertContains($category, $enum);
		}

	}//end testTheLinePropertyAllowsEveryStampedCategory()
}//end class
