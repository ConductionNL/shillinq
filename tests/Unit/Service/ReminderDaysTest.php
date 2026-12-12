<?php

/**
 * Tests for ReminderDays.
 *
 * @spec openspec/changes/archive/2026-11-29-admin-settings-tabs/specs/app-administration/spec.md#requirement-the-admin-page-is-one-shell-with-tabs
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Service;

use InvalidArgumentException;
use OCA\Shillinq\Service\ReminderDays;
use PHPUnit\Framework\TestCase;

/**
 * The reminder days: parsed, normalised, defaulted.
 *
 * @spec openspec/changes/archive/2026-11-29-admin-settings-tabs/specs/app-administration/spec.md#requirement-the-admin-page-is-one-shell-with-tabs
 */
final class ReminderDaysTest extends TestCase {
	/**
	 * Empty or broken stored values fall back to 7 and 1; a good list is read largest first.
	 *
	 * @return void
	 */
	public function testStoredValuesFallBackToTheDefault(): void {
		self::assertSame(expected: [7, 1], actual: (new ReminderDays())->fromStored(value: ''));
		self::assertSame(expected: [7, 1], actual: (new ReminderDays())->fromStored(value: 'shillinq'));
		self::assertSame(expected: [30, 14, 2], actual: (new ReminderDays())->fromStored(value: '2,30,14'));
	}//end testStoredValuesFallBackToTheDefault()

	/**
	 * A typed list is normalised; empty stays empty.
	 *
	 * @return void
	 */
	public function testNormaliseSortsAndDeduplicates(): void {
		self::assertSame(expected: '14,7,1', actual: (new ReminderDays())->normalise(value: '1, 7 ,14,1'));
		self::assertSame(expected: '', actual: (new ReminderDays())->normalise(value: '  '));
		self::assertSame(expected: '366,1', actual: (new ReminderDays())->normalise(value: '1,366'));
	}//end testNormaliseSortsAndDeduplicates()

	/**
	 * Zero, negatives, fractions, too large and too many are refused.
	 *
	 * @return void
	 */
	public function testNormaliseRefusesWhatIsNotADay(): void {
		foreach (['0', '-1', '1.5', '367', '7,', 'a', implode(',', range(1, 11))] as $value) {
			try {
				(new ReminderDays())->normalise(value: $value);
				self::fail(message: 'accepted ' . $value);
			} catch (InvalidArgumentException $e) {
				self::assertNotSame(expected: '', actual: $e->getMessage());
			}
		}
	}//end testNormaliseRefusesWhatIsNotADay()
}//end class
