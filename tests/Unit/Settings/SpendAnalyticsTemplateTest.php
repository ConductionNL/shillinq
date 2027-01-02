<?php

/**
 * The spend-analytics report template names only properties its source schemas declare.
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
 * @spec openspec/changes/spend-analytics-engine-template/specs/spend-analytics/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Settings;

use PHPUnit\Framework\TestCase;

/**
 * A section that groups or filters on a property its schema lacks counts nothing or fails, so every
 * name in the shipped template must be a declared property.
 */
class SpendAnalyticsTemplateTest extends TestCase {
	use ShippedRegisterAuthorization;

	/**
	 * Every section's group, field and filter keys are declared on the section's schema.
	 *
	 * @return void
	 */
	public function testEverySectionNamesDeclaredProperties(): void {
		$path     = dirname(__DIR__, 3) . '/lib/Settings/register.d/30-spend-analytics-template.json';
		$template = json_decode((string) file_get_contents($path), true)['objects'][0];
		$schemas  = $this->shippedSchemas();

		self::assertSame('spend-analytics', $template['slug']);
		self::assertCount(4, $template['sections']);
		foreach ($template['sections'] as $section) {
			self::assertArrayHasKey($section['schema'], $schemas, $section['key'] . ': unknown schema');
			$properties = $schemas[$section['schema']]['properties'] ?? [];
			$names      = array_merge([$section['groupBy'], $section['field']], array_keys($section['filters']));
			foreach ($names as $name) {
				self::assertArrayHasKey($name, $properties, $section['key'] . ': ' . $name . ' is not declared on ' . $section['schema']);
			}
		}

	}//end testEverySectionNamesDeclaredProperties()

	/**
	 * The sections keep the selection the old service made: committed invoice states, and the debit lines of the payables sub-ledger.
	 *
	 * @return void
	 */
	public function testSectionsKeepTheSelectionOfTheOldReport(): void {
		$path     = dirname(__DIR__, 3) . '/lib/Settings/register.d/30-spend-analytics-template.json';
		$sections = json_decode((string) file_get_contents($path), true)['objects'][0]['sections'];

		self::assertSame(['issued', 'partially-paid', 'overdue', 'disputed', 'paid'], $sections[0]['filters']['state']['in']);
		self::assertSame(['vendorId', 'totalAmount'], [$sections[0]['groupBy'], $sections[0]['field']]);
		self::assertSame(['accountNumber', 'costCenterCode', 'periodId'], [$sections[1]['groupBy'], $sections[2]['groupBy'], $sections[3]['groupBy']]);
		foreach ([1, 2, 3] as $position) {
			self::assertSame('GLLine', $sections[$position]['schema']);
			self::assertSame('amount', $sections[$position]['field']);
			self::assertSame('debit', $sections[$position]['filters']['side']);
			self::assertSame('ap', $sections[$position]['filters']['subLedgerType']);
		}

	}//end testSectionsKeepTheSelectionOfTheOldReport()
}//end class
