<?php

/**
 * DisposalJournalRunTest — the asset and disposal are kept; amounts start at zero.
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

use OCA\Shillinq\Service\DisposalJournalRun;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Covers OCA\Shillinq\Service\DisposalJournalRun.
 */
#[CoversClass(DisposalJournalRun::class)]
final class DisposalJournalRunTest extends TestCase {

	/**
	 * A new run keeps asset and disposal and starts with empty texts and zero amounts.
	 *
	 * @return void
	 */
	public function testKeepsInputsAndStartsAtZero(): void {
		$run = new DisposalJournalRun(asset: ['id' => 'ast-1'], disposal: ['id' => 'dsp-1']);

		self::assertSame(expected: ['id' => 'ast-1'], actual: $run->asset);
		self::assertSame(expected: ['id' => 'dsp-1'], actual: $run->disposal);
		self::assertSame(expected: [], actual: $run->accounts);
		self::assertSame(expected: '', actual: $run->disposalDate);
		self::assertSame(expected: '', actual: $run->treatment);
		self::assertSame(expected: 0.0, actual: $run->bookValue);
		self::assertSame(expected: 0, actual: $run->costCents);
		self::assertSame(expected: 0, actual: $run->proceedsCents);
		self::assertSame(expected: 0, actual: $run->accumDepCents);
		self::assertSame(expected: 0, actual: $run->gainCents);
		self::assertSame(expected: 0, actual: $run->lossCents);
	}//end testKeepsInputsAndStartsAtZero()
}//end class
