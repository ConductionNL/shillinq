<?php

/**
 * RecurringInvoicePeriodTest — the profile is kept; the period starts empty at sequence one.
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

use OCA\Shillinq\Service\RecurringInvoicePeriod;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Covers OCA\Shillinq\Service\RecurringInvoicePeriod.
 */
#[CoversClass(RecurringInvoicePeriod::class)]
final class RecurringInvoicePeriodTest extends TestCase {

	/**
	 * A new period keeps its profile and starts with empty dates at sequence one.
	 *
	 * @return void
	 */
	public function testKeepsProfileAndStartsAtSequenceOne(): void {
		$period = new RecurringInvoicePeriod(profile: ['frequency' => 'monthly'], profileId: 'prf-1');

		self::assertSame(expected: ['frequency' => 'monthly'], actual: $period->profile);
		self::assertSame(expected: 'prf-1', actual: $period->profileId);
		self::assertSame(expected: '', actual: $period->billingPeriod);
		self::assertSame(expected: '', actual: $period->periodStart);
		self::assertSame(expected: '', actual: $period->issueDate);
		self::assertSame(expected: '', actual: $period->dueDate);
		self::assertSame(expected: '', actual: $period->language);
		self::assertSame(expected: 1, actual: $period->sequence);
	}//end testKeepsProfileAndStartsAtSequenceOne()
}//end class
