<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Service;

use OCA\Shillinq\Service\BudgetMonthFields;
use OCA\Shillinq\Service\LedgerGroupEntryKey;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Pins the budget line month fields and the LedgerGroup entry key.
 *
 *
 * @spec openspec/changes/budget-core-schema/specs/budget-core-schema/spec.md#req-bcs-008
 */
#[CoversClass(\OCA\Shillinq\Service\BudgetMonthFields::class)]
#[CoversClass(\OCA\Shillinq\Service\LedgerGroupEntryKey::class)]
final class BudgetMonthFieldsTest extends TestCase {

	/**
	 * Months 1-12 map to their field; anything else to January's.
	 *
	 * @return void
	 */
	public function testMonthField(): void {
		self::assertCount(12, BudgetMonthFields::FIELDS);
		self::assertSame('month01Amount', BudgetMonthFields::forMonth(1));
		self::assertSame('month07Amount', BudgetMonthFields::forMonth(7));
		self::assertSame('month12Amount', BudgetMonthFields::forMonth(12));
		self::assertSame('month01Amount', BudgetMonthFields::forMonth(0));
		self::assertSame('month01Amount', BudgetMonthFields::forMonth(13));

	}//end testMonthField()

	/**
	 * The id wins, the slug is the fallback, and nothing set (or no entry) is null.
	 *
	 * @return void
	 */
	public function testEntryKey(): void {
		self::assertSame('g-1', LedgerGroupEntryKey::fromEntry(['id' => 'g-1', 'slug' => 'personeel']));
		self::assertSame('personeel', LedgerGroupEntryKey::fromEntry(['id' => '', 'slug' => 'personeel']));
		self::assertNull(LedgerGroupEntryKey::fromEntry(['id' => '', 'slug' => '']));
		self::assertNull(LedgerGroupEntryKey::fromEntry([]));
		self::assertNull(LedgerGroupEntryKey::fromEntry(null));

	}//end testEntryKey()
}//end class
