<?php

/**
 * RecognitionTermTest — start and end default to empty and keep assigned values.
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

use OCA\Shillinq\Service\RecognitionTerm;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Covers OCA\Shillinq\Service\RecognitionTerm.
 */
#[CoversClass(RecognitionTerm::class)]
final class RecognitionTermTest extends TestCase {

	/**
	 * A new term has an empty start and end.
	 *
	 * @return void
	 */
	public function testDefaultsToAnEmptyTerm(): void {
		$term = new RecognitionTerm();

		self::assertSame(expected: '', actual: $term->start);
		self::assertSame(expected: '', actual: $term->end);
	}//end testDefaultsToAnEmptyTerm()

	/**
	 * Assigned start and end dates are kept.
	 *
	 * @return void
	 */
	public function testKeepsAssignedDates(): void {
		$term        = new RecognitionTerm();
		$term->start = '2026-01-01';
		$term->end   = '2026-12-31';

		self::assertSame(expected: '2026-01-01', actual: $term->start);
		self::assertSame(expected: '2026-12-31', actual: $term->end);
	}//end testKeepsAssignedDates()
}//end class
