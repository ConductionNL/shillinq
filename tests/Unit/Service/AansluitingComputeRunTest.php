<?php

/**
 * AansluitingComputeRunTest — the reconciliation, period, definition and existing record are kept.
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

use OCA\Shillinq\Service\AansluitingComputeRun;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Covers OCA\Shillinq\Service\AansluitingComputeRun.
 */
#[CoversClass(AansluitingComputeRun::class)]
final class AansluitingComputeRunTest extends TestCase {

	/**
	 * The constructed values are kept unchanged, including an existing record.
	 *
	 * @return void
	 */
	public function testKeepsTheConstructedValues(): void {
		$run = new AansluitingComputeRun(
			reconciliationId: 'rec-1',
			periodId: '2026-Q1',
			definition: ['source' => 'GL'],
			existing: ['id' => 'old-1'],
		);

		self::assertSame(expected: 'rec-1', actual: $run->reconciliationId);
		self::assertSame(expected: '2026-Q1', actual: $run->periodId);
		self::assertSame(expected: ['source' => 'GL'], actual: $run->definition);
		self::assertSame(expected: ['id' => 'old-1'], actual: $run->existing);
	}//end testKeepsTheConstructedValues()

	/**
	 * A missing existing record stays null.
	 *
	 * @return void
	 */
	public function testAllowsNoExistingRecord(): void {
		$run = new AansluitingComputeRun(reconciliationId: 'rec-1', periodId: '2026-Q1', definition: [], existing: null);

		self::assertNull(actual: $run->existing);
	}//end testAllowsNoExistingRecord()
}//end class
