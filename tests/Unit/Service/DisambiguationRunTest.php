<?php

/**
 * DisambiguationRunTest — the administration and invoice are kept; the choice starts empty.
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

use OCA\Shillinq\Service\DisambiguationRun;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Covers OCA\Shillinq\Service\DisambiguationRun.
 */
#[CoversClass(DisambiguationRun::class)]
final class DisambiguationRunTest extends TestCase {

	/**
	 * A new run keeps its ids and has no candidates or choice yet.
	 *
	 * @return void
	 */
	public function testKeepsIdsAndStartsWithoutAChoice(): void {
		$run = new DisambiguationRun(administrationId: 'adm-1', invoiceId: 'inv-1');

		self::assertSame(expected: 'adm-1', actual: $run->administrationId);
		self::assertSame(expected: 'inv-1', actual: $run->invoiceId);
		self::assertSame(expected: 0, actual: $run->invoiceLineNumber);
		self::assertSame(expected: '', actual: $run->chosenPoLineId);
		self::assertSame(expected: '', actual: $run->chosenGrnLineId);
		self::assertSame(expected: [], actual: $run->candidates);
		self::assertNull(actual: $run->chosen);
		self::assertSame(expected: [], actual: $run->rejectedPoLineIds);
	}//end testKeepsIdsAndStartsWithoutAChoice()
}//end class
