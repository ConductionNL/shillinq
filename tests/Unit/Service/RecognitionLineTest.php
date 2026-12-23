<?php

/**
 * RecognitionLineTest — a recognition line holds a line and its term.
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

use OCA\Shillinq\Service\RecognitionLine;
use OCA\Shillinq\Service\RecognitionTerm;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Covers OCA\Shillinq\Service\RecognitionLine.
 */
#[CoversClass(RecognitionLine::class)]
final class RecognitionLineTest extends TestCase {

	/**
	 * A fresh line holds no SalesOrderLine.
	 *
	 * @return void
	 */
	public function testDefaultsToAnEmptyLine(): void {
		self::assertSame(expected: [], actual: (new RecognitionLine())->line);
	}//end testDefaultsToAnEmptyLine()

	/**
	 * An assigned line and term are kept.
	 *
	 * @return void
	 */
	public function testKeepsAssignedLineAndTerm(): void {
		$term = new RecognitionTerm();
		$term->start = '2026-01-01';
		$line = new RecognitionLine();
		$line->line = ['id' => 'l-1'];
		$line->term = $term;

		self::assertSame(expected: ['id' => 'l-1'], actual: $line->line);
		self::assertSame(expected: '2026-01-01', actual: $line->term->start);
	}//end testKeepsAssignedLineAndTerm()
}//end class
