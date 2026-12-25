<?php

/**
 * DecisionConclusionTest — a decision conclusion keeps its outcome and reference and starts without consequence.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Service\Signing
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Service\Signing;

use OCA\Shillinq\Service\Signing\DecisionConclusion;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Covers OCA\Shillinq\Service\Signing\DecisionConclusion.
 */
#[CoversClass(DecisionConclusion::class)]
final class DecisionConclusionTest extends TestCase {

	/**
	 * Outcome and reference are kept; consequence and subject schema start empty.
	 *
	 * @return void
	 */
	public function testConstructedValuesAndDefaults(): void {
		$conclusion = new DecisionConclusion(outcome: 'approved', decisionRef: 'dec-1');

		self::assertSame(expected: 'approved', actual: $conclusion->outcome);
		self::assertSame(expected: 'dec-1', actual: $conclusion->decisionRef);
		self::assertNull(actual: $conclusion->consequence);
		self::assertSame(expected: '', actual: $conclusion->subjectSchema);
	}//end testConstructedValuesAndDefaults()
}//end class
