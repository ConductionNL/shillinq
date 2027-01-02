<?php

/**
 * @category Tests
 * @package  OCA\Shillinq\Tests\Unit\Settings
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/bookkeeping-rekenkamer-audit-pack/spec.md#requirement-the-audit-pack-documents-resolve-to-docudesk-templates-req-rek-004
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

// phpcs:disable CustomSniffs.Functions.NamedParameters

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Settings;

use OCA\Shillinq\Service\CouncilExportService;
use OCA\Shillinq\Service\TransactionSampleService;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;

/**
 * The three rekenkamer audit-pack documents (NIVRA-bestand, steekproef,
 * ledenraadpleging) resolve to entries in docudesk-templates.json, and the
 * entries name the data the endpoints behind them return (REQ-REK-004).
 */
#[CoversNothing]
final class AuditPackTemplatesTest extends TestCase {

	private const REGISTRY = __DIR__.'/../../../lib/Settings/docudesk-templates.json';

	private const AGGREGATIONS = __DIR__.'/../../../lib/Settings/register.d/add-shillinq-rekenkamer-audit-pack.json';

	/**
	 * Decode a JSON file.
	 *
	 * @param string $file The file.
	 *
	 * @return array<string, mixed>
	 */
	private static function read(string $file): array {
		return json_decode((string)file_get_contents($file), true, 512, JSON_THROW_ON_ERROR);
	}

	/**
	 * The registry entry with the given templateId; exactly one must exist.
	 *
	 * @param string $templateId The template id.
	 *
	 * @return array<string, mixed>
	 */
	private static function template(string $templateId): array {
		$found = array_values(
			array_filter(
				self::read(self::REGISTRY)['templates'],
				static fn (array $t): bool => ($t['templateId'] ?? '') === $templateId
			)
		);
		self::assertCount(1, $found, 'exactly one '.$templateId.' template');

		return $found[0];
	}

	/**
	 * The audit-pack aggregations, keyed by name.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private static function aggregations(): array {
		$out = [];
		foreach (self::read(self::AGGREGATIONS)['components']['schemas'] ?? [] as $schema) {
			foreach ($schema['x-openregister-aggregations'] ?? [] as $name => $aggregation) {
				$out[$name] = $aggregation;
			}
		}

		return $out;
	}

	/**
	 * Every audit-pack aggregation's shillinq/<id> template is a registry
	 * entry with namespace shillinq, category <id>, and points back at it.
	 *
	 * @return void
	 */
	public function testEveryAggregationTemplateResolves(): void {
		$aggregations = self::aggregations();
		self::assertSame(['nivraBericht', 'ledenraadpleging'], array_keys($aggregations));

		foreach ($aggregations as $name => $aggregation) {
			self::assertMatchesRegularExpression('#^shillinq/[a-z0-9-]+$#', $aggregation['template'] ?? '', $name);
			$templateId = substr($aggregation['template'], strlen('shillinq/'));
			$template   = self::template($templateId);

			self::assertSame('shillinq', $template['namespace'], $templateId);
			self::assertSame($templateId, $template['category'], $templateId);
			self::assertSame($name, $template['aggregation'], $templateId);
			self::assertNotEmpty($template['dataSource'], $templateId);
		}
	}

	/**
	 * The NIVRA-bestand is the XAF auditfile the reporting catalogue writes.
	 *
	 * @return void
	 */
	public function testNivraBestandIsTheXafExport(): void {
		$template = self::template('nivra-bestand-xml');

		self::assertSame('xml', $template['format']);
		self::assertSame('xaf', $template['reportCatalogueId']);
		self::assertSame('GET /api/administrations/{id}/export', $template['dataSource']);
		self::assertFileExists(__DIR__.'/../../../lib/Reporting/Generator/'.$template['renderedBy'].'.php');
	}

	/**
	 * The steekproef working paper names the keys TransactionSampleService
	 * returns, so a template author knows what to render.
	 *
	 * @return void
	 */
	public function testSteekproefNamesTheSampleData(): void {
		$template = self::template('steekproef-werkpapier');

		self::assertArrayNotHasKey('aggregation', $template, 'the sample comes from TransactionSampleService, not an aggregation');
		self::assertSame('GET /api/audit/sample', $template['dataSource']);
		self::assertSame(
			['administrationId', 'periodId', 'sampleSize', 'seed', 'seedHash', 'population', 'results'],
			$template['dataKeys']
		);
		$rows = TransactionSampleService::draw([['id' => 'tx-1', 'lines' => []]], 1, 'seed');
		self::assertSame(array_keys($rows[0]), $template['rowKeys']);
	}

	/**
	 * The council report names the keys CouncilExportService returns, which
	 * arrive already redacted.
	 *
	 * @return void
	 */
	public function testRaadsledenExportNamesTheRedactedData(): void {
		$template = self::template('raadsleden-export');
		$redacted = CouncilExportService::redact(
			[['id' => 'tx-1', 'description' => 'Salaris Jan Bakker maart 2026', 'sourceReference' => 'PAY-0042']],
			[['transactionId' => 'tx-1', 'lineNumber' => 1, 'accountNumber' => '4000', 'side' => 'debit', 'amount' => 3200.10]]
		);

		self::assertSame(array_merge(['administrationId', 'periodId'], array_keys($redacted)), $template['dataKeys']);
		self::assertSame(array_keys($redacted['transactions'][0]), $template['rowKeys']);
		self::assertStringNotContainsString('Jan Bakker', (string)json_encode($redacted));
	}
}
