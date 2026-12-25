<?php

/**
 * OpenBalanceQueryTest — page arguments filter on the party and administration and page by 500.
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

use OCA\Shillinq\Lifecycle\OpenBalanceQuery;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Covers OCA\Shillinq\Lifecycle\OpenBalanceQuery.
 */
#[CoversClass(OpenBalanceQuery::class)]
final class OpenBalanceQueryTest extends TestCase {

	/**
	 * The first page filters on party and administration, starting at offset zero.
	 *
	 * @return void
	 */
	public function testFirstPageStartsAtZero(): void {
		$query = new OpenBalanceQuery(
			schema: 'ARInvoice',
			partyField: 'customerId',
			partyId: 'cus-1',
			adminId: 'adm-1',
			excluded: ['paid'],
		);

		self::assertSame(
			expected: [
				'filters' => ['customerId' => 'cus-1', 'administrationId' => 'adm-1'],
				'limit' => 500,
				'offset' => 0,
			],
			actual: $query->pageArgs(page: 1)
		);
	}//end testFirstPageStartsAtZero()

	/**
	 * Later pages advance the offset by the page size.
	 *
	 * @return void
	 */
	public function testLaterPagesAdvanceTheOffset(): void {
		$query = new OpenBalanceQuery(schema: 'APInvoice', partyField: 'supplierId', partyId: 'sup-1', adminId: 'adm-1', excluded: []);

		self::assertSame(expected: 1000, actual: $query->pageArgs(page: 3)['offset']);
		self::assertSame(expected: OpenBalanceQuery::PAGE_SIZE, actual: $query->pageArgs(page: 3)['limit']);
		self::assertSame(expected: 'APInvoice', actual: $query->schema);
		self::assertSame(expected: [], actual: $query->excluded);
	}//end testLaterPagesAdvanceTheOffset()
}//end class
