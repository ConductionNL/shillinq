<?php

/**
 * CancelAfterInvoiceCheckTest — the cancel-after-invoice check keeps its order, invoice and administration.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Lifecycle
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Lifecycle;

use OCA\Shillinq\Lifecycle\CancelAfterInvoiceCheck;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Covers OCA\Shillinq\Lifecycle\CancelAfterInvoiceCheck.
 */
#[CoversClass(CancelAfterInvoiceCheck::class)]
final class CancelAfterInvoiceCheckTest extends TestCase {

	/**
	 * The order, invoice and administration passed in are kept as given.
	 *
	 * @return void
	 */
	public function testConstructedValuesAreKept(): void {
		$check = new CancelAfterInvoiceCheck(orderId: 'so-1', invoiceId: 'inv-9', administrationId: 'adm-1');

		self::assertSame(expected: 'so-1', actual: $check->orderId);
		self::assertSame(expected: 'inv-9', actual: $check->invoiceId);
		self::assertSame(expected: 'adm-1', actual: $check->administrationId);
	}//end testConstructedValuesAreKept()
}//end class
