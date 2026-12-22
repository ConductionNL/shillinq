<?php

/**
 * GrnLineReceiptTest — a GRN line paired with its PO line.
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

use OCA\Shillinq\Service\GrnLineReceipt;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Covers OCA\Shillinq\Service\GrnLineReceipt.
 */
#[CoversClass(GrnLineReceipt::class)]
final class GrnLineReceiptTest extends TestCase {

	/**
	 * The referenced PO line id is trimmed.
	 *
	 * @return void
	 */
	public function testPoLineIdIsTrimmed(): void {
		$receipt = new GrnLineReceipt(grnLine: ['poLineId' => '  po-1 '], poLine: ['id' => 'po-1']);

		self::assertSame(expected: 'po-1', actual: $receipt->poLineId());
		self::assertSame(expected: ['id' => 'po-1'], actual: $receipt->poLine);
	}//end testPoLineIdIsTrimmed()

	/**
	 * A GRN line without PO reference yields an empty id.
	 *
	 * @return void
	 */
	public function testPoLineIdDefaultsToEmpty(): void {
		self::assertSame(expected: '', actual: (new GrnLineReceipt(grnLine: [], poLine: []))->poLineId());
	}//end testPoLineIdDefaultsToEmpty()

	/**
	 * The GRN line id comes from id, else @self.id, else empty.
	 *
	 * @return void
	 */
	public function testGrnLineIdPrefersIdThenSelf(): void {
		self::assertSame(expected: 'g-1', actual: (new GrnLineReceipt(grnLine: ['id' => 'g-1', '@self' => ['id' => 'x']], poLine: []))->grnLineId());
		self::assertSame(expected: 'g-2', actual: (new GrnLineReceipt(grnLine: ['@self' => ['id' => 'g-2']], poLine: []))->grnLineId());
		self::assertSame(expected: '', actual: (new GrnLineReceipt(grnLine: [], poLine: []))->grnLineId());
	}//end testGrnLineIdPrefersIdThenSelf()
}//end class
