<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Standards;

use OCA\Shillinq\Standards\RuleCatalogue;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Unit tests for the versioned static RuleCatalogue (the operative bookkeeping
 * rule corpus loaded from lib/Standards/rules/*.json).
 */
#[CoversClass(\OCA\Shillinq\Standards\RuleCatalogue::class)]
class RuleCatalogueTest extends TestCase {

	/**
	 * Reset the memoised cache before each test.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		RuleCatalogue::reset();

	}//end setUp()

	/**
	 * The catalogue is versioned and substantively populated.
	 *
	 * @return void
	 */
	public function testVersionedAndSubstantive(): void {
		$this->assertNotEmpty(RuleCatalogue::version());
		// Wave 1 shipped 700+ rules; guard against an accidental empty/broken load.
		$this->assertGreaterThan(500, RuleCatalogue::count());

	}//end testVersionedAndSubstantive()

	/**
	 * The count is the merged total of the rules in every domain file, so a
	 * file that stops loading shows in the number (bookkeeping-rules).
	 *
	 * @return void
	 */
	public function testTheCountIsTheMergedTotalOfEveryDomainFile(): void {
		$files = glob(dirname(__DIR__, 3) . '/lib/Standards/rules/*.json');
		$this->assertGreaterThan(1, count($files));

		$total = 0;
		foreach ($files as $file) {
			$decoded = json_decode((string)file_get_contents($file), true);
			$this->assertNotEmpty($decoded['rules'], basename($file) . ' carries rules');
			$total += count($decoded['rules']);
		}

		$this->assertSame($total, RuleCatalogue::count());
		$this->assertMatchesRegularExpression('/\d/', RuleCatalogue::version());

	}//end testTheCountIsTheMergedTotalOfEveryDomainFile()

	/**
	 * Every loaded rule is well-formed (required keys, known severity) and ids
	 * are globally unique across all domain files.
	 *
	 * @return void
	 */
	public function testEveryRuleWellFormedAndIdsUnique(): void {
		$required = ['id', 'domain', 'jurisdiction', 'framework', 'source', 'statement', 'severity'];
		$severities = ['mandatory', 'conditional', 'recommended'];

		$ids = [];
		foreach (RuleCatalogue::all() as $rule) {
			foreach ($required as $key) {
				$this->assertArrayHasKey($key, $rule);
				$this->assertNotSame('', $rule[$key]);
			}

			$this->assertContains($rule['severity'], $severities, 'unexpected severity: ' . $rule['severity']);
			$this->assertIsBool($rule['machineCheckable'] ?? null, 'machineCheckable must be boolean for ' . $rule['id']);
			$ids[] = $rule['id'];
		}

		$this->assertSame(count($ids), count(array_unique($ids)), 'rule ids must be globally unique');

	}//end testEveryRuleWellFormedAndIdsUnique()

	/**
	 * Domain / framework filters return matching, non-empty subsets.
	 *
	 * @return void
	 */
	public function testDomainAndFrameworkFilters(): void {
		$invoicing = RuleCatalogue::byDomain('invoicing');
		$this->assertNotEmpty($invoicing);
		foreach ($invoicing as $rule) {
			$this->assertSame('invoicing', $rule['domain']);
		}

		$en16931 = RuleCatalogue::byFramework('en-16931');
		$this->assertNotEmpty($en16931);
		foreach ($en16931 as $rule) {
			$this->assertSame('en-16931', $rule['framework']);
		}

	}//end testDomainAndFrameworkFilters()

	/**
	 * Jurisdiction resolution includes EU-wide + global rules for an EU member
	 * but EU-wide rules do not leak into a US query.
	 *
	 * @return void
	 */
	public function testJurisdictionResolution(): void {
		$nl = RuleCatalogue::byJurisdiction('NL');
		$nlJuris = array_unique(array_column($nl, 'jurisdiction'));
		$this->assertContains('EU', $nlJuris);
		$this->assertContains('global', $nlJuris);
		$this->assertContains('NL', $nlJuris);
		$this->assertSame([], array_values(array_diff($nlJuris, ['NL', 'EU', 'global'])), 'an NL query returns NL, EU-wide and global rules only');
		$this->assertSame(count($nl), count(array_unique(array_column($nl, 'id'))), 'ids are unique');

		$us = RuleCatalogue::byJurisdiction('US');
		$usJuris = array_unique(array_column($us, 'jurisdiction'));
		$this->assertNotContains('EU', $usJuris, 'EU-wide rules must not leak into a US query');

	}//end testJurisdictionResolution()

	/**
	 * machineCheckable() is a non-empty subset of all rules.
	 *
	 * @return void
	 */
	public function testMachineCheckableSubset(): void {
		$checkable = RuleCatalogue::machineCheckable();
		$this->assertNotEmpty($checkable);
		$this->assertLessThanOrEqual(RuleCatalogue::count(), count($checkable));
		foreach ($checkable as $rule) {
			$this->assertTrue($rule['machineCheckable']);
		}

	}//end testMachineCheckableSubset()

	/**
	 * A rule whose exact citation could not be confirmed ends its statement with
	 * `(verify)` (before the closing full stop, if any) and keeps the best-known source;
	 * the marker never sits mid-text.
	 *
	 * @return void
	 */
	public function testAnUnverifiedCitationIsFlaggedAndKeepsItsBestKnownSource(): void {
		$flagged = [];
		foreach (RuleCatalogue::all() as $rule) {
			if (str_contains($rule['statement'], '(verify)') === false) {
				continue;
			}

			$flagged[] = $rule['id'];
			$this->assertMatchesRegularExpression('/\\(verify\\)\\.?$/', rtrim($rule['statement']), $rule['id'] . ': the flag closes the statement');
			$this->assertSame(1, substr_count($rule['statement'], '(verify)'), $rule['id'] . ': flagged once');
			$this->assertNotSame('', trim((string)$rule['source']), $rule['id'] . ': a flagged rule keeps its best-known source');
		}

		$this->assertNotEmpty($flagged, 'the corpus carries flagged rules, so the flag is exercised');

	}//end testAnUnverifiedCitationIsFlaggedAndKeepsItsBestKnownSource()

	/**
	 * The corpus adds no menu item and no page: the app has the one dashboard
	 * navigation, and no route, manifest page or controller names the catalogue.
	 *
	 * @return void
	 */
	public function testTheCorpusAddsNoNavigationOrPage(): void {
		$root = dirname(__DIR__, 3);

		$info = simplexml_load_file($root . '/appinfo/info.xml');
		$this->assertNotFalse($info);
		$ids = [];
		foreach ($info->navigations->navigation as $navigation) {
			$ids[] = (string)$navigation->id;
		}

		$this->assertSame(['shillinq'], $ids, 'one app navigation, none for the rule corpus');

		foreach (['/appinfo/routes.php', '/src/manifest.json'] as $file) {
			$this->assertDoesNotMatchRegularExpression('/rule[-_ ]?catalogue|standards\/rules/i', (string)file_get_contents($root . $file), $file . ' names no corpus page');
		}

		foreach ((array)glob($root . '/lib/Controller/*.php') as $controller) {
			$this->assertStringNotContainsString('RuleCatalogue', (string)file_get_contents($controller), basename($controller) . ' does not serve the corpus');
		}

	}//end testTheCorpusAddsNoNavigationOrPage()

}//end class
