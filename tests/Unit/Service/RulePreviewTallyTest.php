<?php

/**
 * RulePreviewTallyTest — the tally of one bank-rule preview.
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

use OCA\Shillinq\Service\RulePreviewTally;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Covers OCA\Shillinq\Service\RulePreviewTally.
 */
#[CoversClass(RulePreviewTally::class)]
final class RulePreviewTallyTest extends TestCase {

	/**
	 * A tally with nothing recorded reports no matches.
	 *
	 * @return void
	 */
	public function testEmptyTally(): void {
		self::assertSame(
			expected: ['matchedLineIds' => [], 'matchedCount' => 0, 'totalEvaluated' => 4, 'sample' => [], 'predicateBreakdown' => []],
			actual: (new RulePreviewTally())->result(totalEvaluated: 4)
		);
	}//end testEmptyTally()

	/**
	 * Matched ids, samples and per-predicate pass counts are tallied.
	 *
	 * @return void
	 */
	public function testRecordsMatchesAndPredicateCounts(): void {
		$tally = new RulePreviewTally();
		$tally->record(line: ['id' => 'l-1'], result: ['matches' => true, 'breakdown' => [0 => true, 1 => true]]);
		$tally->record(line: ['uuid' => 'u-2'], result: ['matches' => false, 'breakdown' => [0 => true, 1 => false]]);
		$tally->record(line: [], result: ['matches' => true, 'breakdown' => [0 => false, 1 => false]]);
		$result = $tally->result(totalEvaluated: 3);

		self::assertSame(expected: ['l-1', ''], actual: $result['matchedLineIds']);
		self::assertSame(expected: 2, actual: $result['matchedCount']);
		self::assertSame(expected: [['id' => 'l-1'], []], actual: $result['sample']);
		self::assertSame(expected: [0 => 2, 1 => 1], actual: $result['predicateBreakdown']);
	}//end testRecordsMatchesAndPredicateCounts()

	/**
	 * The sample keeps at most 20 lines while every match is counted.
	 *
	 * @return void
	 */
	public function testSampleIsCappedAtTwenty(): void {
		$tally = new RulePreviewTally();
		for ($i = 0; $i < 25; $i++) {
			$tally->record(line: ['id' => 'l-' . $i], result: ['matches' => true, 'breakdown' => []]);
		}

		$result = $tally->result(totalEvaluated: 25);

		self::assertSame(expected: 25, actual: $result['matchedCount']);
		self::assertCount(expectedCount: 20, haystack: $result['sample']);
		self::assertSame(expected: ['id' => 'l-19'], actual: $result['sample'][19]);
	}//end testSampleIsCappedAtTwenty()
}//end class
