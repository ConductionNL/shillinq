<?php

/**
 * IcpInvoicePdfTest — the ICP invoice PDF request starts with empty records and logs its scope.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Controller
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Controller;

use OCA\Shillinq\Controller\IcpInvoicePdf;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * Covers OCA\Shillinq\Controller\IcpInvoicePdf.
 */
#[CoversClass(IcpInvoicePdf::class)]
final class IcpInvoicePdfTest extends TestCase {

	/**
	 * Invoice and administration are kept; records start empty.
	 *
	 * @return void
	 */
	public function testConstructedValuesAndDefaults(): void {
		$pdf = new IcpInvoicePdf(invoiceId: 'inv-1', administrationId: 'adm-1');

		self::assertSame(expected: 'inv-1', actual: $pdf->invoiceId);
		self::assertSame(expected: 'adm-1', actual: $pdf->administrationId);
		self::assertSame(expected: ['invoice' => null, 'customer' => [], 'seller' => []], actual: $pdf->records);
	}//end testConstructedValuesAndDefaults()

	/**
	 * The log context names administration, invoice and the failure message.
	 *
	 * @return void
	 */
	public function testLogContextNamesTheScopeAndTheFailure(): void {
		$pdf = new IcpInvoicePdf(invoiceId: 'inv-1', administrationId: 'adm-1');

		self::assertSame(
			expected: ['administrationId' => 'adm-1', 'invoiceId' => 'inv-1', 'exception' => 'boom'],
			actual: $pdf->logContext(failure: new RuntimeException('boom'))
		);
	}//end testLogContextNamesTheScopeAndTheFailure()
}//end class
