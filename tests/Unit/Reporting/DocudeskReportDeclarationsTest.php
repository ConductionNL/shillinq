<?php

/**
 * The document reports are declared for docudesk, and composer holds no local word-processing library.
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
 * @spec openspec/specs/reports-via-docudesk/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Reporting;

use PHPUnit\Framework\TestCase;

/**
 * Reads composer.json and lib/Settings/docudesk-templates.json.
 */
class DocudeskReportDeclarationsTest extends TestCase {

	/**
	 * The four document reports each have a docudesk template declaration that documents its block vocabulary.
	 *
	 * The balance sheet is rendered by the report engine (balance-sheet-on-the-engine), so it has none.
	 *
	 * @return void
	 */
	public function testEachDocumentReportDeclaresItsBlockVocabulary(): void {
		$path      = dirname(__DIR__, 3) . '/lib/Settings/docudesk-templates.json';
		$decoded   = json_decode((string)file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);
		$templates = [];
		foreach ($decoded['templates'] as $template) {
			$templates[$template['templateId']] = $template;
		}

		$expected = [
			'shillinq-winst-verlies' => 'profit-loss',
			'shillinq-jaarrekening' => 'annual-accounts',
			'shillinq-management-letter' => 'management-letter',
			'shillinq-bbv-jaarstukken' => 'bbv-jaarstukken',
		];
		foreach ($expected as $templateId => $reportType) {
			self::assertArrayHasKey($templateId, $templates);
			self::assertSame($reportType, $templates[$templateId]['reportCatalogueId'] ?? null, $templateId);
			self::assertSame('shillinq', $templates[$templateId]['register'] ?? null, $templateId);
			self::assertNotEmpty($templates[$templateId]['blockVocabulary'] ?? null, $templateId . ' block vocabulary');
		}

		self::assertArrayNotHasKey('shillinq-balans', $templates);
	}//end testEachDocumentReportDeclaresItsBlockVocabulary()

	/**
	 * Rendering is docudesk's, so composer requires no word-processing library of its own.
	 *
	 * @return void
	 */
	public function testComposerCarriesNoPhpWordDependency(): void {
		$composer = json_decode((string)file_get_contents(dirname(__DIR__, 3) . '/composer.json'), true, 512, JSON_THROW_ON_ERROR);
		self::assertNotEmpty($composer['require'] ?? [], 'composer.json is read, so an empty answer would prove nothing');
		foreach (['require', 'require-dev'] as $section) {
			self::assertArrayNotHasKey('phpoffice/phpword', (array)($composer[$section] ?? []), $section);
		}
	}//end testComposerCarriesNoPhpWordDependency()
}//end class
