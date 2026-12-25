<?php

/**
 * DeadlineCategoryChangeTest — what a settings update asks for one deadline category.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Controller
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Controller;

use OCA\Shillinq\Controller\DeadlineCategoryChange;
use OCA\Shillinq\Kernel\Contracts\ComplianceDeadlineCalendarInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Covers OCA\Shillinq\Controller\DeadlineCategoryChange.
 */
#[CoversClass(DeadlineCategoryChange::class)]
final class DeadlineCategoryChangeTest extends TestCase {

	/**
	 * A known category reads the submitted toggle and lead days.
	 *
	 * @return void
	 */
	public function testReadsSubmittedToggleAndLeadDays(): void {
		$category = ComplianceDeadlineCalendarInterface::CATEGORIES[0];
		$change = DeadlineCategoryChange::fromEntry(category: $category, settings: ['enabled' => 0, 'leadDays' => '14']);

		self::assertNotNull(actual: $change);
		self::assertSame(expected: $category, actual: $change->category);
		self::assertFalse(condition: $change->enabled);
		self::assertSame(expected: 14, actual: $change->leadDays);
	}//end testReadsSubmittedToggleAndLeadDays()

	/**
	 * Values not submitted are null.
	 *
	 * @return void
	 */
	public function testUnsubmittedValuesAreNull(): void {
		$change = DeadlineCategoryChange::fromEntry(category: ComplianceDeadlineCalendarInterface::CATEGORIES[1], settings: []);

		self::assertNotNull(actual: $change);
		self::assertNull(actual: $change->enabled);
		self::assertNull(actual: $change->leadDays);
	}//end testUnsubmittedValuesAreNull()

	/**
	 * A non-string key, non-array settings or unknown category yields null.
	 *
	 * @return void
	 */
	public function testMalformedOrUnknownEntriesAreNull(): void {
		self::assertNull(actual: DeadlineCategoryChange::fromEntry(category: 3, settings: []));
		self::assertNull(actual: DeadlineCategoryChange::fromEntry(category: ComplianceDeadlineCalendarInterface::CATEGORIES[0], settings: 'x'));
		self::assertNull(actual: DeadlineCategoryChange::fromEntry(category: 'no-such-category', settings: []));
	}//end testMalformedOrUnknownEntriesAreNull()
}//end class
