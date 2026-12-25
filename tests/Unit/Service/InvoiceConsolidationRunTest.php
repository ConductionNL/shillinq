<?php

/**
 * InvoiceConsolidationRunTest — the result envelope leads with the invoice line number.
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

use OCA\Shillinq\Service\InvoiceConsolidationRun;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Covers OCA\Shillinq\Service\InvoiceConsolidationRun.
 */
#[CoversClass(InvoiceConsolidationRun::class)]
final class InvoiceConsolidationRunTest extends TestCase {

	/**
	 * A new run keeps its ids and starts with no invoice and line number zero.
	 *
	 * @return void
	 */
	public function testStartsEmpty(): void {
		$run = new InvoiceConsolidationRun(administrationId: 'adm-1', invoiceId: 'inv-1');

		self::assertSame(expected: 'adm-1', actual: $run->administrationId);
		self::assertSame(expected: 'inv-1', actual: $run->invoiceId);
		self::assertSame(expected: [], actual: $run->invoice);
		self::assertSame(expected: 0, actual: $run->lineNumber);
	}//end testStartsEmpty()

	/**
	 * The result puts the current line number first and keeps the outcome fields.
	 *
	 * @return void
	 */
	public function testResultPrependsTheLineNumber(): void {
		$run             = new InvoiceConsolidationRun(administrationId: 'adm-1', invoiceId: 'inv-1');
		$run->lineNumber = 3;

		self::assertSame(
			expected: ['invoiceLineNumber' => 3, 'matched' => true],
			actual: $run->result(outcome: ['matched' => true])
		);
	}//end testResultPrependsTheLineNumber()

	/**
	 * The run's own line number wins over one in the outcome.
	 *
	 * @return void
	 */
	public function testResultLineNumberWinsOverTheOutcome(): void {
		$run             = new InvoiceConsolidationRun(administrationId: 'adm-1', invoiceId: 'inv-1');
		$run->lineNumber = 5;

		self::assertSame(
			expected: ['invoiceLineNumber' => 5],
			actual: $run->result(outcome: ['invoiceLineNumber' => 9])
		);
	}//end testResultLineNumberWinsOverTheOutcome()
}//end class
