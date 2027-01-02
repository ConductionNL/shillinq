<?php

/**
 * The balance sheet template counts every line up to the balance date.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Reporting\Statement
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/balance-sheet-on-the-engine/specs/bookkeeping-financial-statements/spec.md#scenario-lines-stored-in-an-earlier-year-count-on-the-balance-date
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Reporting\Statement;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;

/**
 * Holds the template statement-balance-sheet to the engine's cumulative period.
 *
 * The engine narrows each section by the request period on the template's
 * date field. Without `cumulative` that window is the whole period, so a line
 * posted before the fiscal year started would drop out of the balance sheet.
 */
#[CoversNothing]
class BalanceSheetTemplatePeriodTest extends TestCase {

	/**
	 * The template file.
	 */
	private const TEMPLATE = __DIR__ . '/../../../../lib/Settings/register.d/reporting-balance-sheet-template.json';

	/**
	 * The period caps only the upper end of the posting date.
	 *
	 * @return void
	 */
	public function testTheTemplateIsCumulativeOnThePostingDate(): void {
		$template = $this->template();

		self::assertSame(expected: 'postingDate', actual: $template['dateField'] ?? null);
		self::assertTrue(condition: ($template['cumulative'] ?? null) === true);

	}//end testTheTemplateIsCumulativeOnThePostingDate()

	/**
	 * No section switches the cumulative period off.
	 *
	 * @return void
	 */
	public function testNoSectionOptsOut(): void {
		foreach ($this->template()['sections'] as $section) {
			self::assertArrayNotHasKey(key: 'cumulative', array: $section, message: (string)$section['key']);
		}

	}//end testNoSectionOptsOut()

	/**
	 * The two result sections keep their own bounds on the posting date.
	 *
	 * @return void
	 */
	public function testTheResultSectionsKeepTheirOwnBounds(): void {
		$sections = array_column($this->template()['sections'], null, 'key');

		self::assertSame(
			expected: ['lt' => ['$param' => 'yearStart']],
			actual: $sections['result-earlier']['filters']['postingDate']
		);
		self::assertSame(
			expected: ['$param' => 'yearStart'],
			actual: $sections['result-running']['filters']['postingDate']['gte']
		);

	}//end testTheResultSectionsKeepTheirOwnBounds()

	/**
	 * The template object.
	 *
	 * @return array<string, mixed>
	 */
	private function template(): array {
		$json = json_decode((string)file_get_contents(self::TEMPLATE), true, 512, JSON_THROW_ON_ERROR);

		return $json['components']['objects'][0];

	}//end template()
}//end class
