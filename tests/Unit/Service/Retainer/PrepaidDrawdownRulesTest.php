<?php

/**
 * Unit tests for PrepaidDrawdownRules.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Service\Retainer
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Service\Retainer;

use OCA\Shillinq\Service\Retainer\PrepaidDrawdownRules;
use PHPUnit\Framework\TestCase;

/**
 * Which source entries draw down a prepaid pool.
 */
final class PrepaidDrawdownRulesTest extends TestCase {

	/**
	 * The rules of a time entry that draws down only when it is billable and approved.
	 *
	 * @param array<string, string> $when The field values an entry must carry.
	 *
	 * @return PrepaidDrawdownRules
	 */
	private function rules(array $when = ['billable' => 'yes', 'status' => 'approved']): PrepaidDrawdownRules {
		return new PrepaidDrawdownRules(schema: 'TimeEntry', app: 'shillinq', when: $when, hoursField: 'hours', dateField: 'date', match: []);
	}//end rules()

	/**
	 * An entry with every required value and positive hours counts.
	 *
	 * @return void
	 */
	public function testAnEntryWithEveryRequiredValueAndHoursCounts(): void {
		self::assertTrue($this->rules()->counts(['billable' => 'yes', 'status' => 'approved', 'hours' => 2.5]));
		self::assertTrue($this->rules()->counts(['billable' => 'yes', 'status' => 'approved', 'hours' => '0.5']));
	}//end testAnEntryWithEveryRequiredValueAndHoursCounts()

	/**
	 * An entry that misses one required value, or carries another one, does not count.
	 *
	 * @return void
	 */
	public function testAnEntryMissingARequiredValueDoesNotCount(): void {
		self::assertFalse($this->rules()->counts(['billable' => 'no', 'status' => 'approved', 'hours' => 2]));
		self::assertFalse($this->rules()->counts(['billable' => 'yes', 'hours' => 2]));
		self::assertFalse($this->rules()->counts(['billable' => 'yes', 'status' => 'draft', 'hours' => 2]));
	}//end testAnEntryMissingARequiredValueDoesNotCount()

	/**
	 * Zero, negative, missing or non-numeric hours never draw down.
	 *
	 * @return void
	 */
	public function testAnEntryWithoutPositiveHoursDoesNotCount(): void {
		$entry = ['billable' => 'yes', 'status' => 'approved'];

		self::assertFalse($this->rules()->counts($entry + ['hours' => 0]));
		self::assertFalse($this->rules()->counts($entry + ['hours' => -1.5]));
		self::assertFalse($this->rules()->counts($entry));
		self::assertFalse($this->rules()->counts($entry + ['hours' => 'many']));
	}//end testAnEntryWithoutPositiveHoursDoesNotCount()

	/**
	 * Without required values every entry with positive hours counts, and the hours field is the configured one.
	 *
	 * @return void
	 */
	public function testWithoutRequiredValuesOnlyTheHoursDecide(): void {
		$rules = new PrepaidDrawdownRules(schema: 'TimeEntry', app: 'shillinq', when: [], hoursField: 'duration', dateField: 'date', match: []);

		self::assertTrue($rules->counts(['duration' => 1]));
		self::assertFalse($rules->counts(['hours' => 1]));
	}//end testWithoutRequiredValuesOnlyTheHoursDecide()
}//end class
