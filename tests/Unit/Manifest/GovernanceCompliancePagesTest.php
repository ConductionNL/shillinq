<?php

/**
 * GovernanceCompliancePagesTest — the seven governance and compliance pages stay routable and the log pages read-only.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Manifest
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/governance-compliance-settings/spec.md
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Manifest;

use PHPUnit\Framework\TestCase;

/**
 * Reads src/manifest.json: the routes of the governance pages and the read-only shape of the log pages.
 */
final class GovernanceCompliancePagesTest extends TestCase {

	private const ROUTES = [
		'AllocationRules'              => '/bookkeeping/dimensions/allocation-rules',
		'BookkeepingAuditTrail'        => '/bookkeeping/audit-trail',
		'BookkeepingChangeHistory'     => '/bookkeeping/change-history',
		'BookkeepingActivityFeed'      => '/bookkeeping/activity-feed',
		'BookkeepingDestructionReport' => '/bookkeeping/destruction-report',
		'BookkeepingComplianceExport'  => '/bookkeeping/compliance-export',
		'Bewaartermijnen'              => '/administratie/bewaartermijnen',
	];

	/**
	 * The manifest pages by id.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private function pages(): array {
		$manifest = json_decode((string)file_get_contents(dirname(__DIR__, 3) . '/src/manifest.json'), true, 512, JSON_THROW_ON_ERROR);
		$byId     = [];
		foreach ($manifest['pages'] as $page) {
			$byId[$page['id']] = $page;
		}

		return $byId;
	}//end pages()

	/**
	 * Every governance page keeps its route, so a deep link still resolves.
	 *
	 * @return void
	 */
	public function testEveryGovernancePageKeepsItsRoute(): void {
		$pages = $this->pages();
		foreach (self::ROUTES as $id => $route) {
			$this->assertArrayHasKey($id, $pages, $id . ' is a manifest page');
			$this->assertSame($route, $pages[$id]['route'], $id . ' keeps its route');
		}
	}//end testEveryGovernancePageKeepsItsRoute()

	/**
	 * The log and export pages offer no write: log pages are read-only views and the export is a GET.
	 *
	 * @return void
	 */
	public function testTheLogAndExportPagesAreReadOnly(): void {
		$pages = $this->pages();
		foreach (['BookkeepingAuditTrail', 'BookkeepingChangeHistory', 'BookkeepingActivityFeed', 'BookkeepingDestructionReport'] as $id) {
			$this->assertSame('logs', $pages[$id]['type'], $id . ' is a log page, not an index with create or edit');
		}

		$export = $pages['BookkeepingComplianceExport'];
		$this->assertSame('form', $export['type']);
		$this->assertSame('GET', $export['config']['method'], 'the compliance export only reads');
	}//end testTheLogAndExportPagesAreReadOnly()
}//end class
