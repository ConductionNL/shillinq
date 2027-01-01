<?php

/**
 * LedgerGroupMembersTest — members come from ranges and inclusions, minus exclusions.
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

use OCA\Shillinq\Service\LedgerGroupMembers;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Covers OCA\Shillinq\Service\LedgerGroupMembers.
 */
#[CoversClass(LedgerGroupMembers::class)]
final class LedgerGroupMembersTest extends TestCase {

	/**
	 * Accounts inside any range are members, in input order, as strings.
	 *
	 * @return void
	 */
	public function testResolvesRangeMembers(): void {
		$group = new LedgerGroupMembers(ledgerGroup: ['accountRanges' => [['from' => '1000', 'to' => '1099'], ['from' => 8000, 'to' => 8999]]]);

		self::assertSame(
			expected: ['1000', '8500', '1099'],
			actual: $group->resolve(accountNumbers: ['1000', '0999', '8500', '1100', '1099', 'abc'])
		);
	}//end testResolvesRangeMembers()

	/**
	 * A group over 1000-1099 that excludes 1050 has every account in that
	 * range as a member except 1050, and nothing outside it.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/budget-core-schema/spec.md#req-bcs-004
	 */
	public function testARangeGroupHonoursAnExplicitExclude(): void {
		$group = new LedgerGroupMembers(
			ledgerGroup: [
				'accountRanges' => [['from' => '1000', 'to' => '1099']],
				'excludedAccountNumbers' => ['1050'],
			]
		);

		self::assertSame(
			expected: ['1000', '1049', '1051', '1099'],
			actual: $group->resolve(accountNumbers: ['0999', '1000', '1049', '1050', '1051', '1099', '1100'])
		);
	}//end testARangeGroupHonoursAnExplicitExclude()

	/**
	 * Included accounts are added after range members, excluded ones are dropped, blanks ignored.
	 *
	 * @return void
	 */
	public function testIncludesAndExcludes(): void {
		$group = new LedgerGroupMembers(
			ledgerGroup: [
				'accountRanges' => [['from' => '1000', 'to' => '1099']],
				'includedAccountNumbers' => ['4000', 1050, '', '7000'],
				'excludedAccountNumbers' => [1050, '7000'],
			]
		);

		self::assertSame(expected: ['1000', '4000'], actual: $group->resolve(accountNumbers: ['1000', '1050', '']));
	}//end testIncludesAndExcludes()

	/**
	 * A range-based group keeps every account in 1000-1099 except the explicitly excluded 1050.
	 *
	 * @spec openspec/specs/budget-core-schema/spec.md
	 *
	 * @return void
	 */
	public function testRangeGroupHonoursExplicitExclude(): void {
		$accounts = [];
		for ($number = 990; $number <= 1110; $number++) {
			$accounts[] = (string) $number;
		}

		$group = new LedgerGroupMembers(
			ledgerGroup: [
				'accountRanges' => [['from' => '1000', 'to' => '1099']],
				'excludedAccountNumbers' => ['1050'],
			]
		);

		$members = $group->resolve(accountNumbers: $accounts);

		self::assertCount(expectedCount: 99, haystack: $members);
		self::assertNotContains(needle: '1050', haystack: $members);
		self::assertContains(needle: '1000', haystack: $members);
		self::assertContains(needle: '1099', haystack: $members);
		self::assertNotContains(needle: '999', haystack: $members);
		self::assertNotContains(needle: '1100', haystack: $members);
	}//end testRangeGroupHonoursExplicitExclude()

	/**
	 * Duplicates collapse to one member.
	 *
	 * @return void
	 */
	public function testDeduplicates(): void {
		$group = new LedgerGroupMembers(ledgerGroup: ['accountRanges' => [['from' => '1', 'to' => '9']], 'includedAccountNumbers' => ['5']]);

		self::assertSame(expected: ['5'], actual: $group->resolve(accountNumbers: ['5', '5']));
	}//end testDeduplicates()

	/**
	 * Range checks reject non-numeric accounts and malformed ranges, and include both bounds.
	 *
	 * @return void
	 */
	public function testInAnyRange(): void {
		$group = new LedgerGroupMembers(
			ledgerGroup: ['accountRanges' => [['from' => '100', 'to' => '200'], ['from' => 'x', 'to' => '999'], ['to' => '999']]]
		);

		self::assertTrue(condition: $group->inAnyRange(accountNumber: '100'));
		self::assertTrue(condition: $group->inAnyRange(accountNumber: '200'));
		self::assertFalse(condition: $group->inAnyRange(accountNumber: '201'));
		self::assertFalse(condition: $group->inAnyRange(accountNumber: '500'));
		self::assertFalse(condition: $group->inAnyRange(accountNumber: '1x'));
	}//end testInAnyRange()

	/**
	 * Missing or non-list group fields mean no members.
	 *
	 * @return void
	 */
	public function testEmptyOrMalformedGroup(): void {
		self::assertSame(expected: [], actual: (new LedgerGroupMembers(ledgerGroup: []))->resolve(accountNumbers: ['1000']));
		self::assertSame(
			expected: [],
			actual: (new LedgerGroupMembers(ledgerGroup: ['accountRanges' => 'all', 'includedAccountNumbers' => 'none']))->resolve(accountNumbers: ['1000'])
		);
	}//end testEmptyOrMalformedGroup()
}//end class
