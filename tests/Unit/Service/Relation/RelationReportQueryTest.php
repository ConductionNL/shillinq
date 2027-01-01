<?php

/**
 * Unit tests for RelationReportQuery.
 *
 * The query says what one both-sides relation read asks for: the
 * administration, the readable sides and the invoice-date range.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Service\Relation
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Service\Relation;

use OCA\Shillinq\Service\Relation\RelationReportQuery;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The constructor values, the defaults and the date-range test.
 *
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 */
#[CoversClass(RelationReportQuery::class)]
final class RelationReportQueryTest extends TestCase {

	/**
	 * A new query lists the invoices and has no range yet.
	 *
	 * @return void
	 */
	public function testANewQueryListsInvoicesWithoutARange(): void {
		$query = new RelationReportQuery(administrationId: 'adm-1', sides: ['sent' => true, 'received' => false]);

		self::assertSame('adm-1', $query->administrationId);
		self::assertSame(['sent' => true, 'received' => false], $query->sides);
		self::assertSame('', $query->from);
		self::assertSame('', $query->to);
		self::assertTrue($query->withRows);
	}//end testANewQueryListsInvoicesWithoutARange()

	/**
	 * The administration and the sides cannot be changed after construction.
	 *
	 * @return void
	 */
	public function testTheAdministrationIsReadonly(): void {
		$query = new RelationReportQuery(administrationId: 'adm-1', sides: ['sent' => true, 'received' => true]);

		$this->expectException(\Error::class);
		$query->administrationId = 'adm-2';
	}//end testTheAdministrationIsReadonly()

	/**
	 * Both ends of the range are inside it, and a date with a time is read by its day.
	 *
	 * @return void
	 */
	public function testTheRangeIncludesBothEndsAndReadsTheDay(): void {
		$query       = new RelationReportQuery(administrationId: 'adm-1', sides: ['sent' => true, 'received' => true]);
		$query->from = '2026-01-01';
		$query->to   = '2026-12-31';

		self::assertTrue($query->inRange('2026-01-01'));
		self::assertTrue($query->inRange('2026-12-31'));
		self::assertTrue($query->inRange('2026-06-15T23:59:59+00:00'));
	}//end testTheRangeIncludesBothEndsAndReadsTheDay()

	/**
	 * A date before, after or missing is outside the range.
	 *
	 * @return void
	 */
	public function testDatesOutsideOrMissingAreNotInRange(): void {
		$query       = new RelationReportQuery(administrationId: 'adm-1', sides: ['sent' => true, 'received' => true]);
		$query->from = '2026-01-01';
		$query->to   = '2026-12-31';

		self::assertFalse($query->inRange('2025-12-31'));
		self::assertFalse($query->inRange('2027-01-01'));
		self::assertFalse($query->inRange(''));
		self::assertFalse($query->inRange(null));
	}//end testDatesOutsideOrMissingAreNotInRange()

	/**
	 * Without a range set, no dated invoice is inside it.
	 *
	 * @return void
	 */
	public function testAnUnsetRangeMatchesNoDate(): void {
		$query = new RelationReportQuery(administrationId: 'adm-1', sides: ['sent' => true, 'received' => true]);

		self::assertFalse($query->inRange('2026-06-15'));
	}//end testAnUnsetRangeMatchesNoDate()
}//end class
