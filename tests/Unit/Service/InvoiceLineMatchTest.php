<?php

/**
 * InvoiceLineMatchTest — a three-way match record for one invoice line.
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

use OCA\Shillinq\Service\InvoiceLineMatch;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Covers OCA\Shillinq\Service\InvoiceLineMatch.
 */
#[CoversClass(InvoiceLineMatch::class)]
final class InvoiceLineMatchTest extends TestCase {

	/**
	 * A new match keeps its scope and starts empty.
	 *
	 * @return void
	 */
	public function testDefaultsAndScope(): void {
		$match = new InvoiceLineMatch(administrationId: 'adm-1', invoiceId: 'inv-1');

		self::assertSame(expected: 'adm-1', actual: $match->administrationId);
		self::assertSame(expected: 'inv-1', actual: $match->invoiceId);
		self::assertSame(expected: 0, actual: $match->invoiceLineNumber);
		self::assertSame(expected: [], actual: $match->candidate);
		self::assertNull(actual: $match->disambiguationChoice);
		self::assertSame(expected: '', actual: $match->matchStatus);
	}//end testDefaultsAndScope()

	/**
	 * A non-empty candidate id is returned as a one-element list.
	 *
	 * @return void
	 */
	public function testPresentIdsListsANonEmptyId(): void {
		$match = new InvoiceLineMatch(administrationId: 'adm-1', invoiceId: 'inv-1');
		$match->candidate = ['poId' => 'po-1', 'grnId' => 7];

		self::assertSame(expected: ['po-1'], actual: $match->presentIds(key: 'poId'));
		self::assertSame(expected: ['7'], actual: $match->presentIds(key: 'grnId'));
	}//end testPresentIdsListsANonEmptyId()

	/**
	 * A missing, empty or null candidate id yields an empty list.
	 *
	 * @return void
	 */
	public function testPresentIdsIsEmptyForMissingOrEmptyId(): void {
		$match = new InvoiceLineMatch(administrationId: 'adm-1', invoiceId: 'inv-1');
		$match->candidate = ['poId' => '', 'grnId' => null];

		self::assertSame(expected: [], actual: $match->presentIds(key: 'poId'));
		self::assertSame(expected: [], actual: $match->presentIds(key: 'grnId'));
		self::assertSame(expected: [], actual: $match->presentIds(key: 'other'));
	}//end testPresentIdsIsEmptyForMissingOrEmptyId()
}//end class
