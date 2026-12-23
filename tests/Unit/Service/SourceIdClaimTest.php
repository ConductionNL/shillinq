<?php

/**
 * SourceIdClaimTest — the source-id claim starts with no claimed ids.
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

use OCA\Shillinq\Service\SourceIdClaim;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Covers OCA\Shillinq\Service\SourceIdClaim.
 */
#[CoversClass(SourceIdClaim::class)]
final class SourceIdClaimTest extends TestCase {

	/**
	 * A new claim holds no time entries, no expenses and no excluded invoice.
	 *
	 * @return void
	 */
	public function testDefaultsAreEmpty(): void {
		$claim = new SourceIdClaim();

		self::assertSame(expected: [], actual: $claim->timeEntryIds);
		self::assertSame(expected: [], actual: $claim->expenseIds);
		self::assertNull(actual: $claim->excludeInvoiceId);
	}//end testDefaultsAreEmpty()

	/**
	 * Ids written to the claim are kept.
	 *
	 * @return void
	 */
	public function testValuesAreKept(): void {
		$claim = new SourceIdClaim();
		$claim->timeEntryIds = ['te-1'];
		$claim->expenseIds = ['ex-1'];
		$claim->excludeInvoiceId = 'inv-1';

		self::assertSame(expected: ['te-1'], actual: $claim->timeEntryIds);
		self::assertSame(expected: ['ex-1'], actual: $claim->expenseIds);
		self::assertSame(expected: 'inv-1', actual: $claim->excludeInvoiceId);
	}//end testValuesAreKept()
}//end class
