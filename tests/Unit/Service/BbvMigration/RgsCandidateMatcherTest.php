<?php

/**
 * RgsCandidateMatcherTest — best RGS-decentraal candidate for an account.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Service\BbvMigration
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Service\BbvMigration;

use OCA\Shillinq\Service\BbvMigration\RgsCandidateMatcher;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Covers OCA\Shillinq\Service\BbvMigration\RgsCandidateMatcher.
 */
#[CoversClass(RgsCandidateMatcher::class)]
final class RgsCandidateMatcherTest extends TestCase {

	/**
	 * An exact referentienummer scores 100 and stops the search.
	 *
	 * @return void
	 */
	public function testExactReferentienummerWins(): void {
		$matcher = new RgsCandidateMatcher(
			rgsRows: [
				['rgsCode' => '4000', 'referentienummer' => 'X'],
				['referentienummer' => 'R1', 'id' => 'a'],
				['referentienummer' => 'R1', 'id' => 'b'],
			],
			threshold: 60
		);
		$best = $matcher->best(accountRow: ['referentienummer' => 'R1', 'code' => '4000']);

		self::assertSame(expected: 100, actual: $best['confidence']);
		self::assertSame(expected: 'exact-referentienummer', actual: $best['reason']);
		self::assertSame(expected: 'a', actual: $best['row']['id']);
	}//end testExactReferentienummerWins()

	/**
	 * A decentraal code beats a plain RGS code; accountNumber stands in for code.
	 *
	 * @return void
	 */
	public function testCodeRulesInWeightOrder(): void {
		$matcher = new RgsCandidateMatcher(
			rgsRows: [['rgsCode' => '4000', 'id' => 'plain'], ['rgsDecentraalCode' => '4000', 'id' => 'dec']],
			threshold: 60
		);

		$best = $matcher->best(accountRow: ['accountNumber' => '4000']);
		self::assertSame(expected: 95, actual: $best['confidence']);
		self::assertSame(expected: 'exact-rgsDecentraalCode', actual: $best['reason']);
		self::assertSame(expected: 'dec', actual: $best['row']['id']);

		$plain = (new RgsCandidateMatcher(rgsRows: [['rgsCode' => '4000']], threshold: 60))->best(accountRow: ['code' => '4000']);
		self::assertSame(expected: 80, actual: $plain['confidence']);
		self::assertSame(expected: 'exact-rgsCode', actual: $plain['reason']);
	}//end testCodeRulesInWeightOrder()

	/**
	 * A similar name scores 70% of its similarity.
	 *
	 * @return void
	 */
	public function testFuzzyNameMatch(): void {
		$matcher = new RgsCandidateMatcher(rgsRows: [['omschrijvingKort' => 'Huur']], threshold: 50);
		$best = $matcher->best(accountRow: ['name' => 'HUUR']);

		self::assertSame(expected: 70, actual: $best['confidence']);
		self::assertSame(expected: 'fuzzy-name-match-100%', actual: $best['reason']);
	}//end testFuzzyNameMatch()

	/**
	 * A score below the threshold, a dissimilar name or no name yields null.
	 *
	 * @return void
	 */
	public function testBelowThresholdOrDissimilarIsNull(): void {
		self::assertNull(actual: (new RgsCandidateMatcher(rgsRows: [['name' => 'Huur']], threshold: 71))->best(accountRow: ['name' => 'Huur']));
		self::assertNull(actual: (new RgsCandidateMatcher(rgsRows: [['name' => 'Kas']], threshold: 0))->best(accountRow: ['name' => 'Omzet hoog tarief']));
		self::assertNull(actual: (new RgsCandidateMatcher(rgsRows: [['name' => 'Kas']], threshold: 0))->best(accountRow: []));
		self::assertNull(actual: (new RgsCandidateMatcher(rgsRows: [], threshold: 0))->best(accountRow: ['name' => 'Kas']));
	}//end testBelowThresholdOrDissimilarIsNull()

	/**
	 * Of two equal scores the first candidate is kept.
	 *
	 * @return void
	 */
	public function testFirstCandidateWinsATie(): void {
		$matcher = new RgsCandidateMatcher(rgsRows: [['rgsCode' => '1', 'id' => 'first'], ['rgsCode' => '1', 'id' => 'second']], threshold: 0);

		self::assertSame(expected: 'first', actual: $matcher->best(accountRow: ['code' => '1'])['row']['id']);
	}//end testFirstCandidateWinsATie()
}//end class
