<?php

/**
 * StockLocationKeyTest — when a stock location key is incomplete and what a failure log carries.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/inventory-stock-movement-ledger/tasks.md#task-9
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Service;

use OCA\Shillinq\Service\StockLocationKey;
use PHPUnit\Framework\TestCase;

/**
 * Covers OCA\Shillinq\Service\StockLocationKey.
 */
final class StockLocationKeyTest extends TestCase {

	public function testAKeyWithAdministrationLocationAndSkuIsComplete(): void {
		$key      = new StockLocationKey('adm-1', 'loc-1');
		$key->sku = 'SKU-1';

		$this->assertFalse($key->isIncomplete());
	}

	public function testAKeyMissingAnyPartIsIncomplete(): void {
		$noSku = new StockLocationKey('adm-1', 'loc-1');
		$this->assertTrue($noSku->isIncomplete());

		$noLocation      = new StockLocationKey('adm-1', '');
		$noLocation->sku = 'SKU-1';
		$this->assertTrue($noLocation->isIncomplete());

		$noAdministration      = new StockLocationKey('', 'loc-1');
		$noAdministration->sku = 'SKU-1';
		$this->assertTrue($noAdministration->isIncomplete());
	}

	public function testTheFailureContextNamesTheKeyAndTheError(): void {
		$key      = new StockLocationKey('adm-1', 'loc-1');
		$key->sku = 'SKU-1';

		$this->assertSame(
			['administrationId' => 'adm-1', 'locationId' => 'loc-1', 'sku' => 'SKU-1', 'exception' => 'boom'],
			$key->failureContext(new \RuntimeException('boom'))
		);
	}
}
