<?php

/**
 * Unit tests for the tax-digipoort-filing register fragment.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-11-30-tax-digipoort-filing/tasks.md#task-1.1
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Service;

use OCA\Shillinq\Service\Sbr\XbrlInstanceWriter;
use OCA\Shillinq\Service\Sbr\XbrlTaxonomyLookup;
use OCA\Shillinq\Service\SettingsService;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

/**
 * The fragment adds the filing fields and the OB entry point additively: on
 * the merged register the instance, the return and the taxonomy carry the new
 * optional properties, the entry point list gains belastingdienst-ob once,
 * and nothing that was there changes.
 */
final class TaxDigipoortFilingFragmentTest extends TestCase {

	/**
	 * The settings directory.
	 */
	private const SETTINGS = __DIR__ . '/../../../lib/Settings/';

	/**
	 * Invoke the private static SettingsService::deepMergeConfig().
	 *
	 * @param array<mixed> $base    Base config.
	 * @param array<mixed> $overlay Fragment.
	 *
	 * @return array<mixed> Merged config.
	 */
	private function merge(array $base, array $overlay): array {
		$m = new ReflectionMethod(SettingsService::class, 'deepMergeConfig');
		$m->setAccessible(true);
		return $m->invoke(null, $base, $overlay);
	}//end merge()

	/**
	 * Decode one settings file.
	 *
	 * @param string $file The file under lib/Settings.
	 *
	 * @return array<mixed>
	 */
	private function decode(string $file): array {
		$data = json_decode((string)file_get_contents(self::SETTINGS . $file), true);
		self::assertIsArray($data, $file . ' is valid JSON');
		return $data;
	}//end decode()

	/**
	 * The register with the fragments that declare the three schemas, before this one.
	 *
	 * @return array<mixed>
	 */
	private function before(): array {
		$merged = $this->decode('shillinq_register.json');
		foreach (['register.d/bookkeeping-sbr-xbrl-reporting.json', 'register.d/add-shillinq-sbr-xbrl-reporting.json', 'register.d/bookkeeping-vat-btw-filing.json'] as $file) {
			$merged = $this->merge($merged, $this->decode($file));
		}

		return $merged;
	}//end before()

	public function testTheFilingFieldsAreOnTheMergedSchemasAndOptional(): void {
		$before = $this->before();
		$after  = $this->merge($before, $this->decode('register.d/tax-digipoort-filing.json'));
		$schemas = $after['components']['schemas'];

		self::assertSame(['vat-return', 'kvk-deponering'], $schemas['XbrlInstance']['properties']['filingType']['enum']);
		self::assertSame('string', $schemas['XbrlInstance']['properties']['sourceReturnId']['type']);
		self::assertSame('string', $schemas['BtwAangifte']['properties']['xbrlInstanceId']['type']);
		self::assertSame(['type' => 'string'], $schemas['XBRLTaxonomy']['properties']['entryPoints']['items']);

		foreach (['XbrlInstance', 'BtwAangifte', 'XBRLTaxonomy'] as $schema) {
			self::assertSame(
				($before['components']['schemas'][$schema]['required'] ?? []),
				($schemas[$schema]['required'] ?? []),
				$schema . ' requires nothing new, so existing rows keep validating'
			);
		}
	}//end testTheFilingFieldsAreOnTheMergedSchemasAndOptional()

	public function testTheEntryPointListGainsTheObEntryPointOnceAndKeepsTheRest(): void {
		$before = $this->before()['components']['schemas']['XbrlInstance']['properties']['entryPoint'];
		$after  = $this->merge($this->before(), $this->decode('register.d/tax-digipoort-filing.json'))['components']['schemas']['XbrlInstance']['properties']['entryPoint'];

		self::assertNotContains('belastingdienst-ob', $before['enum']);
		self::assertSame(array_merge($before['enum'], ['belastingdienst-ob']), $after['enum']);
		self::assertContains('kvk-jaarrekening', $after['enum']);
		self::assertSame(array_diff_key($before, ['enum' => 1]), array_diff_key($after, ['enum' => 1]));
	}//end testTheEntryPointListGainsTheObEntryPointOnceAndKeepsTheRest()

	public function testTheFragmentAddsPropertiesTheGuardsAndTheHandOff(): void {
		$fragment = $this->decode('register.d/tax-digipoort-filing.json');
		$schemas  = $fragment['components']['schemas'];

		self::assertSame(
			expected: ['XBRLTaxonomy', 'XBRLTaxonomy'],
			actual: array_map(static fn (array $o): string => $o['@self']['schema'], $fragment['objects'])
		);
		self::assertSame(['XbrlInstance', 'BtwAangifte', 'XBRLTaxonomy'], array_keys($schemas));
		self::assertSame(['properties', 'x-openregister-lifecycle'], array_keys($schemas['XbrlInstance']));
		self::assertSame(['transitions', 'states'], array_keys($schemas['XbrlInstance']['x-openregister-lifecycle']));
		self::assertSame(['validate', 'submit', 'deliver', 'retract'], array_keys($schemas['XbrlInstance']['x-openregister-lifecycle']['transitions']));
		self::assertSame(['properties', 'x-openregister-lifecycle'], array_keys($schemas['BtwAangifte']));
		self::assertSame(['submit', 'deliver', 'retract'], array_keys($schemas['BtwAangifte']['x-openregister-lifecycle']['transitions']));
		self::assertSame(['properties'], array_keys($schemas['XBRLTaxonomy']));
		}//end testTheFragmentAddsPropertiesTheGuardsAndTheHandOff()

	public function testTheMergedValidateTransitionKeepsItsStatesAndGainsTheGuard(): void {
		$before = $this->before()['components']['schemas']['XbrlInstance']['x-openregister-lifecycle']['transitions']['validate'];
		$after  = $this->merge($this->before(), $this->decode('register.d/tax-digipoort-filing.json'))['components']['schemas']['XbrlInstance']['x-openregister-lifecycle']['transitions']['validate'];

		self::assertArrayNotHasKey('requires', $before);
		self::assertSame($before + ['requires' => 'OCA\\Shillinq\\Guard\\XbrlInstanceValidationGuard::requireValidInstance'], $after);
	}//end testTheMergedValidateTransitionKeepsItsStatesAndGainsTheGuard()

	public function testTheTaxonomyCarriesWhatTheGuardReads(): void {
		$properties = $this->decode('register.d/tax-digipoort-filing.json')['components']['schemas']['XBRLTaxonomy']['properties'];

		self::assertSame('object', $properties['requiredConcepts']['type']);
		self::assertSame('array', $properties['summations']['type']);
		self::assertTrue($properties['requiredConcepts']['nullable']);
		self::assertTrue($properties['summations']['nullable']);
	}//end testTheTaxonomyCarriesWhatTheGuardReads()

	public function testSubmitHandsOffAndOnlyTheDeliveryReportMakesItSubmitted(): void {
		$before = $this->before()['components']['schemas']['XbrlInstance'];
		$after  = $this->merge($this->before(), $this->decode('register.d/tax-digipoort-filing.json'))['components']['schemas']['XbrlInstance'];
		$t      = $after['x-openregister-lifecycle']['transitions'];

		self::assertSame(array_merge($before['properties']['state']['enum'], ['handed-off']), $after['properties']['state']['enum']);
		self::assertArrayHasKey('handed-off', $after['x-openregister-lifecycle']['states']);
		self::assertSame(['validated', 'handed-off', 'operator'], [$t['submit']['from'], $t['submit']['to'], $t['submit']['trigger']]);
		self::assertSame(['OCA\\Shillinq\\Lifecycle\\Action\\HandToDigipoortAction'], array_column($t['submit']['actions'], 'action'));
		self::assertSame(['handed-off', 'submitted', 'inbound'], [$t['deliver']['from'], $t['deliver']['to'], $t['deliver']['trigger']]);
		self::assertSame('OCA\\Shillinq\\Guard\\XbrlDeliveryGuard::requireDeliveryReference', $t['deliver']['requires']);
		self::assertSame(['handed-off', 'validated', 'inbound'], [$t['retract']['from'], $t['retract']['to'], $t['retract']['trigger']]);
		self::assertSame($before['x-openregister-lifecycle']['transitions']['accept'], $t['accept']);
		self::assertSame($before['x-openregister-lifecycle']['transitions']['reject'], $t['reject']);
		foreach ([$t['submit']['actions'][0]['action'], 'OCA\\Shillinq\\Guard\\XbrlDeliveryGuard'] as $class) {
			self::assertTrue(class_exists($class), $class . ' exists');
		}
	}//end testSubmitHandsOffAndOnlyTheDeliveryReportMakesItSubmitted()

	public function testSubmittingAReturnFilesItAndOnlyTheDeliveryReportMakesItSubmitted(): void {
		$before = $this->before()['components']['schemas']['BtwAangifte'];
		$after  = $this->merge($this->before(), $this->decode('register.d/tax-digipoort-filing.json'))['components']['schemas']['BtwAangifte'];
		$t      = $after['x-openregister-lifecycle']['transitions'];

		self::assertSame(array_merge($before['properties']['statusCode']['enum'], ['handed-off']), $after['properties']['statusCode']['enum']);
		self::assertSame('statusCode', $after['x-openregister-lifecycle']['field']);
		self::assertSame(['draft', 'handed-off', 'Indienen'], [$t['submit']['from'], $t['submit']['to'], $t['submit']['label']]);
		self::assertSame(['OCA\\Shillinq\\Lifecycle\\Action\\FileVatReturnAction'], array_column($t['submit']['actions'], 'action'));
		self::assertSame(['handed-off', 'submitted', 'inbound'], [$t['deliver']['from'], $t['deliver']['to'], $t['deliver']['trigger']]);
		self::assertSame('OCA\\Shillinq\\Guard\\XbrlDeliveryGuard::requireFilingReference', $t['deliver']['requires']);
		self::assertSame(['handed-off', 'draft'], [$t['retract']['from'], $t['retract']['to']]);
		self::assertSame($before['x-openregister-lifecycle']['transitions']['verify'], $t['verify']);
		self::assertSame($before['x-openregister-lifecycle']['transitions']['rebase'], $t['rebase']);
		self::assertTrue(class_exists($t['submit']['actions'][0]['action']));
	}//end testSubmittingAReturnFilesItAndOnlyTheDeliveryReportMakesItSubmitted()

	/**
	 * The seed NT20 records are what the builders pick: the OB record for a 2026
	 * quarter, the KvK record for financial year 2025, and neither outside its years.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-30-tax-digipoort-filing/tasks.md#task-1.1
	 */
	public function testTheSeedTaxonomyIsEffectiveForTheOb2026AndKvk2025Periods(): void {
		$rows = array_values(array_filter(
			$this->decode(file: 'register.d/tax-digipoort-filing.json')['objects'],
			static fn (array $o): bool => ($o['@self']['schema'] ?? '') === 'XBRLTaxonomy'
		));

		self::assertCount(expectedCount: 2, haystack: $rows);
		foreach ($rows as $row) {
			self::assertSame(expected: 'NT20', actual: $row['taxonomyVersion']);
			self::assertSame(expected: $row['@self']['slug'], actual: $row['taxonomyId']);
		}

		$ob = XbrlTaxonomyLookup::pick(rows: $rows, entryPoint: 'belastingdienst-ob', start: '2026-07-01', end: '2026-09-30');
		self::assertSame(expected: 'nt20-belastingdienst-ob-2026', actual: ($ob['taxonomyId'] ?? null));
		self::assertNull(actual: XbrlTaxonomyLookup::pick(rows: $rows, entryPoint: 'belastingdienst-ob', start: '2025-10-01', end: '2025-12-31'));
		self::assertNull(actual: XbrlTaxonomyLookup::pick(rows: $rows, entryPoint: 'belastingdienst-ob', start: '2027-01-01', end: '2027-03-31'));

		$kvk = XbrlTaxonomyLookup::pick(rows: $rows, entryPoint: 'kvk-jaarrekening', start: '2025-01-01', end: '2025-12-31');
		self::assertSame(expected: 'nt20-kvk-jaarrekening-2025', actual: ($kvk['taxonomyId'] ?? null));
		self::assertNull(actual: XbrlTaxonomyLookup::pick(rows: $rows, entryPoint: 'kvk-jaarrekening', start: '2026-01-01', end: '2026-12-31'));
		self::assertSame(
			expected: 'https://www.nltaxonomie.nl/nt20/kvk/20251210/entrypoints/kvk-rpt-jaarverantwoording-2025-nlgaap-klein.xsd',
			actual: XbrlInstanceWriter::schemaRef(taxonomy: $kvk, entryPoint: 'kvk-jaarrekening:small')
		);
		self::assertSame(
			expected: ['kvk-jaarrekening:micro', 'kvk-jaarrekening:small', 'kvk-jaarrekening:medium', 'kvk-jaarrekening:large'],
			actual: array_keys($kvk['schemaRefs'])
		);
	}//end testTheSeedTaxonomyIsEffectiveForTheOb2026AndKvk2025Periods()
}//end class
