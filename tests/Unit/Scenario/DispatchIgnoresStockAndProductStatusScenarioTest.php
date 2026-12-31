<?php

/**
 * The scenario "Inventory quarantine status claim is refused after verification" of the
 * consume-platform-abstractions spec: quarantine lives on the lot, and dispatch asks the lot guard
 * instead of reading a stock or product status.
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
 * @spec openspec/specs/consume-platform-abstractions/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Scenario;

use OCA\Shillinq\Tests\Unit\Service\Support\RegisterSchema;
use PHPUnit\Framework\TestCase;

/**
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 */
final class DispatchIgnoresStockAndProductStatusScenarioTest extends TestCase {

	private const DISPATCH_SERVICE = __DIR__ . '/../../../lib/Service/SalesDispatchStockIssueService.php';

	/**
	 * Scenario: Inventory quarantine status claim is refused after verification.
	 *
	 * The quarantine concept is a value of `InventoryLot.lotStatus`, and the dispatch service decides
	 * through the lot guard: its code reads neither a `status` nor a `lotStatus` field itself.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/consume-platform-abstractions/spec.md#scenario-inventory-quarantine-status-claim-is-refused-after-verification
	 */
	public function testQuarantineLivesOnTheLotAndDispatchReadsNoStatusField(): void {
		$lotStatus = RegisterSchema::schema(slug: 'InventoryLot')['properties']['lotStatus'];
		$this->assertContains('quarantined', $lotStatus['enum']);

		$source = (string) file_get_contents(self::DISPATCH_SERVICE);
		$this->assertStringContainsString('$this->lotGuard', $source, 'dispatch asks the lot guard');
		$statusRead = '/\[\s*[\'"](?:status|lotStatus)[\'"]\s*\]|->(?:status|lotStatus)\b/';
		$this->assertSame(0, preg_match($statusRead, $source), 'dispatch reads no status field itself');
	}//end testQuarantineLivesOnTheLotAndDispatchReadsNoStatusField()
}//end class
