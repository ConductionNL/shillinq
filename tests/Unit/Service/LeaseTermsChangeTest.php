<?php

/**
 * LeaseTermsChangeTest — a known approach is kept; anything else falls back to catch-up.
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

use OCA\Shillinq\Service\LeaseTermsChange;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Covers OCA\Shillinq\Service\LeaseTermsChange.
 */
#[CoversClass(LeaseTermsChange::class)]
final class LeaseTermsChangeTest extends TestCase {

	/**
	 * Each of the three known approaches is returned unchanged.
	 *
	 * @return void
	 */
	public function testKeepsAKnownApproach(): void {
		foreach (['catch-up-adjustment', 'prospective', 'separate-lease'] as $approach) {
			$change = new LeaseTermsChange(newTerms: ['rent' => 1000], approach: $approach);

			self::assertSame(expected: $approach, actual: $change->validApproach());
		}
	}//end testKeepsAKnownApproach()

	/**
	 * An unknown, empty or differently-cased approach falls back to catch-up adjustment.
	 *
	 * @return void
	 */
	public function testFallsBackToCatchUpForAnUnknownApproach(): void {
		foreach (['retrospective', '', 'Prospective'] as $approach) {
			$change = new LeaseTermsChange(newTerms: [], approach: $approach);

			self::assertSame(expected: 'catch-up-adjustment', actual: $change->validApproach());
		}
	}//end testFallsBackToCatchUpForAnUnknownApproach()

	/**
	 * The new terms and the raw approach are kept as given.
	 *
	 * @return void
	 */
	public function testKeepsTheNewTermsAndRawApproach(): void {
		$change = new LeaseTermsChange(newTerms: ['rent' => 1200], approach: 'other');

		self::assertSame(expected: ['rent' => 1200], actual: $change->newTerms);
		self::assertSame(expected: 'other', actual: $change->approach);
	}//end testKeepsTheNewTermsAndRawApproach()
}//end class
