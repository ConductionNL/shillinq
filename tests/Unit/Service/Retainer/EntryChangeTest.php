<?php

/**
 * Unit tests for EntryChange.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Service\Retainer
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

namespace OCA\Shillinq\Tests\Unit\Service\Retainer;

use OCA\Shillinq\Service\Retainer\EntryChange;
use OCA\Shillinq\Service\Retainer\PrepaidDrawdownRules;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * A changed time entry: whether it draws down, its fields, its hours and why its drawdown is reversed.
 */
#[CoversClass(EntryChange::class)]
#[UsesClass(PrepaidDrawdownRules::class)]
final class EntryChangeTest extends TestCase {

	/**
	 * Rules that count an approved entry with positive `hours`.
	 *
	 * @return PrepaidDrawdownRules The rules.
	 */
	private static function rules(): PrepaidDrawdownRules {
		return new PrepaidDrawdownRules(
			schema: 'TimeEntry',
			app: 'planninq',
			when: ['status' => 'approved'],
			hoursField: 'hours',
			dateField: 'date',
			match: ['project' => 'projectId']
		);

	}//end rules()

	/**
	 * An approved entry with hours counts; a deleted one, an unapproved one or one without hours does not.
	 *
	 * @return void
	 */
	public function testCountsOnlyAnExistingEntryTheRulesCount(): void {
		self::assertTrue(condition: (new EntryChange(rules: self::rules(), entryId: 'e1', entry: ['status' => 'approved', 'hours' => 2]))->counts());
		self::assertFalse(condition: (new EntryChange(rules: self::rules(), entryId: 'e1', entry: null))->counts());
		self::assertFalse(condition: (new EntryChange(rules: self::rules(), entryId: 'e1', entry: ['status' => 'draft', 'hours' => 2]))->counts());
		self::assertFalse(condition: (new EntryChange(rules: self::rules(), entryId: 'e1', entry: ['status' => 'approved', 'hours' => 0]))->counts());

	}//end testCountsOnlyAnExistingEntryTheRulesCount()

	/**
	 * A field reads back trimmed, and as '' when it is absent or the entry is deleted.
	 *
	 * @return void
	 */
	public function testFieldIsTrimmedAndEmptyWhenMissing(): void {
		$change = new EntryChange(rules: self::rules(), entryId: 'e1', entry: ['project' => '  p-9 ', 'count' => 3]);

		self::assertSame(expected: 'p-9', actual: $change->field(field: 'project'));
		self::assertSame(expected: '3', actual: $change->field(field: 'count'));
		self::assertSame(expected: '', actual: $change->field(field: 'missing'));
		self::assertSame(expected: '', actual: (new EntryChange(rules: self::rules(), entryId: 'e1', entry: null))->field(field: 'project'));

	}//end testFieldIsTrimmedAndEmptyWhenMissing()

	/**
	 * The hours come from the rules' hours field, and are 0 when absent or deleted.
	 *
	 * @return void
	 */
	public function testHoursReadTheRulesHoursField(): void {
		$change = new EntryChange(rules: self::rules(), entryId: 'e1', entry: ['hours' => '1.5', 'minutes' => 90]);
		self::assertSame(expected: 1.5, actual: $change->hours());
		self::assertSame(expected: 0.0, actual: (new EntryChange(rules: self::rules(), entryId: 'e1', entry: ['minutes' => 90]))->hours());
		self::assertSame(expected: 0.0, actual: (new EntryChange(rules: self::rules(), entryId: 'e1', entry: null))->hours());

	}//end testHoursReadTheRulesHoursField()

	/**
	 * A deleted entry is reversed as deleted; an entry that still exists as no longer approved.
	 *
	 * @return void
	 */
	public function testReversalReasonNamesDeletionOrLostApproval(): void {
		self::assertSame(expected: 'time entry deleted', actual: (new EntryChange(rules: self::rules(), entryId: 'e1', entry: null))->reversalReason());
		self::assertSame(
			expected: 'time entry no longer approved',
			actual: (new EntryChange(rules: self::rules(), entryId: 'e1', entry: ['status' => 'draft']))->reversalReason()
		);

	}//end testReversalReasonNamesDeletionOrLostApproval()
}//end class
