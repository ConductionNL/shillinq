<?php

/**
 * GRIRFanOutTallyTest — posted results, skipped results and nulls are counted apart.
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

use OCA\Shillinq\Service\GRIRFanOutTally;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Covers OCA\Shillinq\Service\GRIRFanOutTally.
 */
#[CoversClass(GRIRFanOutTally::class)]
final class GRIRFanOutTallyTest extends TestCase {

	/**
	 * An empty tally reports zero posted, zero skipped and no results.
	 *
	 * @return void
	 */
	public function testEmptyEnvelope(): void {
		self::assertSame(
			expected: ['posted' => 0, 'skipped' => 0, 'results' => []],
			actual: (new GRIRFanOutTally())->envelope()
		);
	}//end testEmptyEnvelope()

	/**
	 * Only a strict true posted flag counts as posted; null is skipped without a result.
	 *
	 * @return void
	 */
	public function testCountsPostedSkippedAndNull(): void {
		$tally = new GRIRFanOutTally();
		$tally->count(result: ['posted' => true, 'id' => 'a']);
		$tally->count(result: ['posted' => false, 'id' => 'b']);
		$tally->count(result: ['posted' => 1, 'id' => 'c']);
		$tally->count(result: ['id' => 'd']);
		$tally->count(result: null);

		$envelope = $tally->envelope();

		self::assertSame(expected: 1, actual: $envelope['posted']);
		self::assertSame(expected: 4, actual: $envelope['skipped']);
		self::assertSame(expected: ['a', 'b', 'c', 'd'], actual: array_column($envelope['results'], 'id'));
	}//end testCountsPostedSkippedAndNull()
}//end class
