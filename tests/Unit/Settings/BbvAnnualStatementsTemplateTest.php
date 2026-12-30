<?php
/**
 * The BBV annual statements template names only properties BbvStatement declares.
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
 * @spec openspec/changes/bbv-annual-statements-engine-template/specs/bookkeeping-bbv-compliance/spec.md#requirement-the-bbv-annual-statements-are-rendered-by-openregisters-report-engine
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Settings;

use PHPUnit\Framework\TestCase;

/**
 * A section that lists, groups or filters on a property BbvStatement lacks shows nothing, so every
 * top-level name in the shipped template must be declared on the schema.
 */
class BbvAnnualStatementsTemplateTest extends TestCase {
	use ShippedRegisterAuthorization;

	/**
	 * The template ships under its slug with one section per part of the statements.
	 *
	 * @return void
	 */
	public function testTheTemplateHasOneSectionPerPart(): void {
		$template = self::template();

		self::assertSame(expected: 'statement-bbv-annual-statements', actual: $template['slug']);
		self::assertSame(expected: 'BbvStatement', actual: $template['dataSource']['schema']);
		self::assertSame(
			expected: ['key-facts', 'programmes', 'general-items', 'paragraphs', 'task-fields', 'annual-accounts', 'fixed-assets'],
			actual: array_column(array: $template['sections'], column_key: 'key')
		);

	}//end testTheTemplateHasOneSectionPerPart()

	/**
	 * Every filter, list and column names a property BbvStatement declares.
	 *
	 * @return void
	 */
	public function testEverySectionNamesDeclaredProperties(): void {
		$template   = self::template();
		$properties = $this->shippedSchemas()['BbvStatement']['properties'] ?? [];
		$names      = array_keys($template['dataSource']['filters']);
		foreach ($template['sections'] as $section) {
			if (isset($section['items']) === true) {
				$names[] = $section['items'];
				continue;
			}

			foreach ($section['columns'] as $column) {
				$names[] = $column['field'];
			}
		}

		foreach ($names as $name) {
			$top = explode(separator: '.', string: $name)[0];
			self::assertArrayHasKey(key: $top, array: $properties, message: $name . ' is not declared on BbvStatement');
		}

	}//end testEverySectionNamesDeclaredProperties()

	/**
	 * The shipped template.
	 *
	 * @return array<string, mixed>
	 */
	private static function template(): array {
		$path = dirname(__DIR__, 3) . '/lib/Settings/register.d/30-bbv-annual-statements-template.json';

		return json_decode((string) file_get_contents($path), true)['objects'][0];

	}//end template()
}//end class
