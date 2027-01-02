<?php

/**
 * The five report templates shillinq declares for its documents app.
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
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Reporting;

use PHPUnit\Framework\TestCase;

/**
 * lib/Settings/docudesk-templates.json declares each report template and the blocks it must render.
 */
class DocudeskTemplateDeclarationsTest extends TestCase {

	/**
	 * The template ids the four document reports select. The balance sheet is
	 * rendered by the report engine (balance-sheet-on-the-engine) and has none.
	 *
	 * @var list<string>
	 */
	private const REPORT_TEMPLATES = [
		'shillinq-winst-verlies',
		'shillinq-jaarrekening',
		'shillinq-management-letter',
		'shillinq-bbv-jaarstukken',
	];

	/**
	 * The declared templates, keyed by template id.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private function declared(): array {
		$file = __DIR__ . '/../../../lib/Settings/docudesk-templates.json';
		$json = json_decode((string)file_get_contents($file), true);
		self::assertIsArray($json);

		$byId = [];
		foreach ($json['templates'] as $template) {
			$byId[(string)$template['templateId']] = $template;
		}

		return $byId;
	}//end declared()

	/**
	 * Each report template is declared once and says which report blocks it renders.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/reports-via-docudesk/spec.md#scenario-five-new-declarations-exist-and-document-the-block-vocabulary
	 */
	public function testEveryReportTemplateIsDeclaredWithItsBlockVocabulary(): void {
		$declared = $this->declared();

		foreach (self::REPORT_TEMPLATES as $templateId) {
			self::assertArrayHasKey($templateId, $declared, $templateId . ' is not declared');
			$vocabulary = $declared[$templateId]['blockVocabulary'] ?? null;
			self::assertNotEmpty($vocabulary, $templateId . ' does not say which blocks it renders');
			self::assertSame('shillinq', $declared[$templateId]['register']);
		}


	}//end testEveryReportTemplateIsDeclaredWithItsBlockVocabulary()

	/**
	 * A declaration does not claim the documents app already holds the template.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/reports-via-docudesk/spec.md#scenario-no-fabricated-docudesk-template-objects-are-claimed-to-exist
	 */
	public function testNoDeclarationClaimsTheTemplateObjectExists(): void {
		$declared = $this->declared();

		foreach (self::REPORT_TEMPLATES as $templateId) {
			self::assertStringContainsString(
				'NOT yet a live docudesk Template object',
				(string)$declared[$templateId]['description'],
				$templateId . ' must say its template object is not created yet'
			);
		}

	}//end testNoDeclarationClaimsTheTemplateObjectExists()
}//end class
