<?php

/**
 * The declared Reporting & Compliance page carries one Generate card per catalogue report.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Reporting
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/declarative-pages-g12-reporting-compliance-overview/specs/declarative-pages/spec.md
 */

// SPDX-FileCopyrightText: 2027 Conduction B.V. <info@conduction.nl>.
// SPDX-License-Identifier: EUPL-1.2

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Reporting;

use OCA\Shillinq\Reporting\ReportCatalogue;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;

/**
 * The catalogue is code and the page is manifest config, so this test keeps the two equal:
 * a report added to ReportCatalogue::all() without a card would not be reachable from the page.
 */
#[CoversNothing]
final class ReportingOverviewCardsParityTest extends TestCase {

	/**
	 * The page's cards that open the Generate dialog, keyed by report id.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private static function generateCards(): array {
		$path = dirname(__DIR__, 3) . '/src/manifest.d/reporting-compliance.json';
		$fragment = json_decode((string)file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);
		$cards = [];
		foreach ($fragment['pages'] as $page) {
			if ($page['id'] !== 'ReportingComplianceOverview') {
				continue;
			}

			foreach ($page['config']['cards'] as $card) {
				if (isset($card['query']['generate']) === true) {
					$cards[$card['query']['generate']] = $card;
				}
			}
		}

		return $cards;

	}//end generateCards()

	/**
	 * Every catalogue report has exactly one card, and every card names a catalogue report.
	 *
	 * @return void
	 */
	public function testEveryCatalogueReportHasOneGenerateCard(): void {
		$ids = array_column(ReportCatalogue::all(), 'id');
		$cards = self::generateCards();

		sort($ids);
		$cardIds = array_keys($cards);
		sort($cardIds);
		self::assertSame(expected: $ids, actual: $cardIds);

	}//end testEveryCatalogueReportHasOneGenerateCard()

	/**
	 * A card opens the generated reports page, under its report's own category, which the page captions.
	 *
	 * @return void
	 */
	public function testEachCardOpensTheGeneratedReportsUnderItsCategory(): void {
		$cards = self::generateCards();
		foreach (ReportCatalogue::all() as $report) {
			$card = $cards[$report['id']];
			self::assertSame(expected: 'GeneratedReportsIndex', actual: $card['route']);
			self::assertSame(expected: $report['category'], actual: $card['category']);
			self::assertSame(expected: $report['label'], actual: $card['label']);
			self::assertArrayHasKey(key: $report['category'], array: ReportCatalogue::CATEGORIES);
		}

	}//end testEachCardOpensTheGeneratedReportsUnderItsCategory()

}//end class
