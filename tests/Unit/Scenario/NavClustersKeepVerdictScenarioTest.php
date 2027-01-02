<?php

/**
 * NavClustersKeepVerdictScenarioTest — a KEEP-verdict page pair stays two pages with distinct titles.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Scenario
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/nav-clusters/spec.md#scenario-a-keep-verdict-pair-is-not-merged
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Scenario;

use PHPUnit\Framework\TestCase;

/**
 * Reads the manifest fragments that register the two Contract index pages.
 */
final class NavClustersKeepVerdictScenarioTest extends TestCase {

	/**
	 * One registered page of a manifest fragment.
	 *
	 * @param string $fragment The fragment file name without extension.
	 * @param string $pageId   The page id.
	 *
	 * @return array<string, mixed>
	 */
	private function page(string $fragment, string $pageId): array {
		$path     = dirname(__DIR__, 3) . '/src/manifest.d/' . $fragment . '.json';
		$manifest = json_decode((string)file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);
		foreach ($manifest['pages'] as $page) {
			if ($page['id'] === $pageId) {
				return $page;
			}
		}

		self::fail('Page ' . $pageId . ' is not registered in ' . $fragment);
	}//end page()

	/**
	 * Both Contract pages stay registered, on different routes, and their titles no longer collide.
	 *
	 * @return void
	 */
	public function testBothPagesStayRegisteredWithDistinctTitles(): void {
		$procurement = $this->page('contract-lifecycle-management', 'Contracts');
		$revenue     = $this->page('bookkeeping-ifrs15-revenue', 'RevenueContracts');

		self::assertSame('index', $procurement['type']);
		self::assertSame('index', $revenue['type']);
		self::assertNotSame($procurement['route'], $revenue['route']);
		self::assertNotSame($procurement['title'], $revenue['title']);

	}//end testBothPagesStayRegisteredWithDistinctTitles()
}//end class
