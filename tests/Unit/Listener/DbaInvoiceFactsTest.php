<?php

/**
 * DbaInvoiceFactsTest — the assignment, invoice, amount and hours are kept as given.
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

use OCA\Shillinq\Listener\DbaInvoiceFacts;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Covers OCA\Shillinq\Listener\DbaInvoiceFacts.
 */
#[CoversClass(DbaInvoiceFacts::class)]
final class DbaInvoiceFactsTest extends TestCase {

	/**
	 * The constructed facts are kept unchanged, with their exact types.
	 *
	 * @return void
	 */
	public function testKeepsTheInvoiceFacts(): void {
		$facts = new DbaInvoiceFacts(
			assignmentId: 'asg-1',
			administrationId: 'adm-1',
			invoiceId: 'inv-1',
			amountCents: 125000,
			hours: 12.5,
		);

		self::assertSame(expected: 'asg-1', actual: $facts->assignmentId);
		self::assertSame(expected: 'adm-1', actual: $facts->administrationId);
		self::assertSame(expected: 'inv-1', actual: $facts->invoiceId);
		self::assertSame(expected: 125000, actual: $facts->amountCents);
		self::assertSame(expected: 12.5, actual: $facts->hours);
	}//end testKeepsTheInvoiceFacts()
}//end class
