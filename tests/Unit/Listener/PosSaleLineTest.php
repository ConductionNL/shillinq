<?php

/**
 * PosSaleLineTest — one sold POS line and its audit reason.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Listener
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Listener;

use OCA\Shillinq\Listener\PosSaleLine;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Covers OCA\Shillinq\Listener\PosSaleLine.
 */
#[CoversClass(PosSaleLine::class)]
final class PosSaleLineTest extends TestCase {

	/**
	 * The constructed values are kept and the reason defaults to empty.
	 *
	 * @return void
	 */
	public function testKeepsValuesWithNoReason(): void {
		$line = new PosSaleLine(posTxnId: 'pos-1', administrationId: 'adm-1', lineIndex: 2, productRef: 'sku-1', quantity: 1.5);

		self::assertSame(expected: 'pos-1', actual: $line->posTxnId);
		self::assertSame(expected: 'adm-1', actual: $line->administrationId);
		self::assertSame(expected: 2, actual: $line->lineIndex);
		self::assertSame(expected: 'sku-1', actual: $line->productRef);
		self::assertSame(expected: 1.5, actual: $line->quantity);
		self::assertSame(expected: '', actual: $line->reason);
	}//end testKeepsValuesWithNoReason()

	/**
	 * Auditing returns a copy with the reason and everything else kept.
	 *
	 * @return void
	 */
	public function testBecauseReturnsAnAuditedCopy(): void {
		$line = new PosSaleLine(posTxnId: 'pos-1', administrationId: 'adm-1', lineIndex: 2, productRef: '', quantity: 3.0);
		$audited = $line->because(reason: 'no_product_ref');

		self::assertNotSame(expected: $line, actual: $audited);
		self::assertSame(expected: '', actual: $line->reason);
		self::assertSame(expected: 'no_product_ref', actual: $audited->reason);
		self::assertSame(expected: 'pos-1', actual: $audited->posTxnId);
		self::assertSame(expected: 'adm-1', actual: $audited->administrationId);
		self::assertSame(expected: 2, actual: $audited->lineIndex);
		self::assertSame(expected: '', actual: $audited->productRef);
		self::assertSame(expected: 3.0, actual: $audited->quantity);
	}//end testBecauseReturnsAnAuditedCopy()
}//end class
