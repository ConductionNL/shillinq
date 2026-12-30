<?php

/**
 * Unit tests for BunqSyncResult.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Service\External\Bunq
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

namespace OCA\Shillinq\Tests\Unit\Service\External\Bunq;

use OCA\Shillinq\Service\External\Bunq\BunqSyncResult;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The result value-object carries what it was built with.
 */
#[CoversClass(\OCA\Shillinq\Service\External\Bunq\BunqSyncResult::class)]
final class BunqSyncResultTest extends TestCase {

	/**
	 * Every field reads back; extras default to empty.
	 *
	 * @return void
	 */
	public function testCarriesItsFields(): void {
		$result = new BunqSyncResult(syncStatus: 'SYNCED', connectionReference: 'conn-1', transactionCount: 4, dormant: false, extras: ['scaUrl' => 'u']);
		self::assertSame('SYNCED', $result->syncStatus);
		self::assertSame('conn-1', $result->connectionReference);
		self::assertSame(4, $result->transactionCount);
		self::assertFalse($result->dormant);
		self::assertSame(['scaUrl' => 'u'], $result->extras);
		self::assertSame([], (new BunqSyncResult(syncStatus: 'SYNC_DEFERRED', connectionReference: 'c', transactionCount: 0, dormant: true))->extras);

	}//end testCarriesItsFields()
}//end class
