<?php

/**
 * Scenario tests for the bookkeeping-gr-consolidation spec.
 *
 * Each test reads the manifest the app ships and asserts the THEN of one spec scenario.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Scenario
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/bookkeeping-gr-consolidation/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Scenario;

use PHPUnit\Framework\TestCase;

/**
 * One test per bookkeeping-gr-consolidation scenario the manifest decides.
 */
final class BookkeepingGrConsolidationScenariosTest extends TestCase {

	/**
	 * Scenario: GR menu entries toggle with the feature flag (the ON half).
	 *
	 * The Participants, Allocation keys and Consolidated view entries sit under Bookkeeping and
	 * open index pages on the GR schemas, with detail pages for the first two.
	 *
	 * @return void
	 */
	public function testTheGrMenuEntriesAreAvailableUnderBookkeeping(): void {
		$manifest = json_decode((string)file_get_contents(dirname(__DIR__, 3) . '/src/manifest.json'), true, flags: JSON_THROW_ON_ERROR);

		$bookkeeping = [];
		foreach ($manifest['menu'] as $entry) {
			if ($entry['id'] === 'Bookkeeping') {
				$bookkeeping = array_column($entry['children'], 'route', 'id');
			}
		}

		$pages = [];
		foreach ($manifest['pages'] as $page) {
			$pages[$page['id']] = $page;
		}

		foreach (['GRDeelnemers' => 'GRDeelnemer', 'GRVerdeelsleutels' => 'GRVerdeelsleutel', 'GRConsolidated' => 'GLLine'] as $route => $schema) {
			self::assertSame($route, $bookkeeping[$route] ?? null, $route . ' is a Bookkeeping menu entry');
			self::assertSame('index', $pages[$route]['type']);
			self::assertSame($schema, $pages[$route]['config']['schema']);
		}

		self::assertSame('detail', $pages['GRDeelnemerDetail']['type']);
		self::assertSame('GRDeelnemer', $pages['GRDeelnemerDetail']['config']['schema']);
		self::assertSame('detail', $pages['GRVerdeelsleutelDetail']['type']);
		self::assertSame('GRVerdeelsleutel', $pages['GRVerdeelsleutelDetail']['config']['schema']);
	}//end testTheGrMenuEntriesAreAvailableUnderBookkeeping()
}//end class
