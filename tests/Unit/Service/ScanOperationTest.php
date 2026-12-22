<?php

/**
 * ScanOperationTest — a mobile-scan operation and its payload accessors.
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
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Service;

use OCA\Shillinq\Service\ScanOperation;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Covers OCA\Shillinq\Service\ScanOperation.
 */
#[CoversClass(ScanOperation::class)]
final class ScanOperationTest extends TestCase {

	/**
	 * Each accessor reads its trimmed payload value.
	 *
	 * @return void
	 */
	public function testReadsTrimmedPayloadValues(): void {
		$op = new ScanOperation(
			payload: ['type' => 'transfer', 'transactionId' => ' t-1 ', 'sku' => ' SKU ', 'location' => ' A1 ', 'toLocation' => ' B2 ', 'quantity' => '2.5'],
			userId: 'alice',
			administrationId: 'adm-1',
			now: '2026-01-01T00:00:00Z',
		);

		self::assertSame(expected: 'transfer', actual: $op->type());
		self::assertSame(expected: 't-1', actual: $op->transactionId());
		self::assertSame(expected: 'SKU', actual: $op->sku());
		self::assertSame(expected: 'A1', actual: $op->location());
		self::assertSame(expected: 'B2', actual: $op->toLocation());
		self::assertSame(expected: 2.5, actual: $op->quantity());
		self::assertSame(expected: 'alice', actual: $op->userId);
		self::assertSame(expected: 'adm-1', actual: $op->administrationId);
		self::assertSame(expected: '2026-01-01T00:00:00Z', actual: $op->now);
	}//end testReadsTrimmedPayloadValues()

	/**
	 * An empty payload yields empty strings and quantity 0.
	 *
	 * @return void
	 */
	public function testEmptyPayloadDefaults(): void {
		$op = new ScanOperation(payload: [], userId: 'alice', administrationId: 'adm-1', now: 'now');

		self::assertSame(expected: '', actual: $op->type());
		self::assertSame(expected: '', actual: $op->transactionId());
		self::assertSame(expected: '', actual: $op->sku());
		self::assertSame(expected: '', actual: $op->location());
		self::assertSame(expected: '', actual: $op->toLocation());
		self::assertSame(expected: 0.0, actual: $op->quantity());
	}//end testEmptyPayloadDefaults()
}//end class
