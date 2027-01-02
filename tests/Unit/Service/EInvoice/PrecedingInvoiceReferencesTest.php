<?php

/**
 * Unit tests for PrecedingInvoiceReferences.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Service\EInvoice
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/bookkeeping-accounts-receivable-core/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Service\EInvoice;

use OCA\Shillinq\Service\EInvoice\PrecedingInvoiceReferences;
use PHPUnit\Framework\TestCase;

/**
 * Only references with a number are read, trimmed, in stored order.
 *
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 */
final class PrecedingInvoiceReferencesTest extends TestCase {
	/**
	 * Malformed and numberless entries are skipped; a missing date is empty.
	 *
	 * @return void
	 */
	public function testOnlyNumberedReferencesAreRead(): void {
		$invoice = ['precedingInvoiceReferences' => [
			['reference' => ' 2026-0030 ', 'issueDate' => ' 2026-05-01 '],
			'not a record',
			['reference' => '   ', 'issueDate' => '2026-04-01'],
			['issueDate' => '2026-03-01'],
			['reference' => '2026-0031'],
		]];

		self::assertSame(
			[
				['number' => '2026-0030', 'issueDate' => '2026-05-01'],
				['number' => '2026-0031', 'issueDate' => ''],
			],
			(new PrecedingInvoiceReferences())->forInvoice(arInvoice: $invoice)
		);
	}//end testOnlyNumberedReferencesAreRead()

	/**
	 * An invoice without references, or with a non-list value, has none.
	 *
	 * @return void
	 */
	public function testNoReferencesGivesAnEmptyList(): void {
		$references = new PrecedingInvoiceReferences();

		self::assertSame([], $references->forInvoice(arInvoice: []));
		self::assertSame([], $references->forInvoice(arInvoice: ['precedingInvoiceReferences' => null]));
	}//end testNoReferencesGivesAnEmptyList()
}//end class
