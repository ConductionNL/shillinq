<?php

/**
 * Scenario test: a user finds every report on one page.
 *
 * The overview shows one card per catalogue entry under the categories in
 * catalogue order, so the catalogue itself must be one list: every entry is
 * complete, every id appears once, and every category has at least one entry.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Reporting
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/reporting-report-library/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Reporting;

use OCA\Shillinq\Reporting\ReportCatalogue;
use PHPUnit\Framework\TestCase;

/**
 * The report catalogue is the single, complete list the overview renders.
 *
 * @covers \OCA\Shillinq\Reporting\ReportCatalogue
 */
class ReportCatalogueScenarioTest extends TestCase {

	/**
	 * Every entry carries the fields the overview card needs, and a document
	 * report names its template.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/reporting-report-library/spec.md#scenario-a-user-finds-every-report-on-one-page
	 */
	public function testEveryEntryCarriesTheFieldsTheCardNeeds(): void {
		foreach (ReportCatalogue::all() as $entry) {
			foreach (['id', 'label', 'category', 'kind', 'formats', 'description'] as $field) {
				self::assertArrayHasKey($field, $entry, 'entry is missing ' . $field);
			}

			self::assertContains($entry['kind'], ['data', 'document'], $entry['id']);
			self::assertNotEmpty($entry['formats'], $entry['id']);
			self::assertNotSame('', trim((string) $entry['label']), $entry['id']);
			if ($entry['kind'] === 'document') {
				self::assertNotEmpty($entry['templateId'], $entry['id'] . ' is a document report without a template');
			}
		}

	}//end testEveryEntryCarriesTheFieldsTheCardNeeds()

	/**
	 * Each report appears once, under a category the page knows, and every
	 * category on the page has at least one card.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/reporting-report-library/spec.md#scenario-a-user-finds-every-report-on-one-page
	 */
	public function testEveryReportIsListedOnceUnderAKnownCategory(): void {
		$ids        = [];
		$categories = [];
		foreach (ReportCatalogue::all() as $entry) {
			$ids[]        = $entry['id'];
			$categories[] = $entry['category'];
			self::assertArrayHasKey($entry['category'], ReportCatalogue::CATEGORIES, $entry['id']);
		}

		self::assertSame($ids, array_values(array_unique($ids)), 'a report id is listed twice');
		foreach (array_keys(ReportCatalogue::CATEGORIES) as $categoryId) {
			self::assertContains($categoryId, $categories, 'category ' . $categoryId . ' has no report');
		}

	}//end testEveryReportIsListedOnceUnderAKnownCategory()

	/**
	 * The categories come in the order the spec names: tax filings, statements,
	 * ledger and balances, audit files, public sector, compliance.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/reporting-report-library/spec.md#scenario-a-user-finds-every-report-on-one-page
	 */
	public function testTheSixCategoriesComeInTheSpecifiedOrder(): void {
		self::assertSame(
			['tax', 'statements', 'ledger', 'audit-file', 'public-sector', 'compliance'],
			array_keys(ReportCatalogue::CATEGORIES)
		);

	}//end testTheSixCategoriesComeInTheSpecifiedOrder()

}//end class
