<?php

/**
 * CutoffRunTest — every field starts empty.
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

use OCA\Shillinq\Service\CutoffRun;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Covers OCA\Shillinq\Service\CutoffRun.
 */
#[CoversClass(CutoffRun::class)]
final class CutoffRunTest extends TestCase {

	/**
	 * A new cut-off run has empty ids and empty tallies.
	 *
	 * @return void
	 */
	public function testStartsEmpty(): void {
		$run = new CutoffRun();

		self::assertSame(expected: '', actual: $run->administrationId);
		self::assertSame(expected: '', actual: $run->periodEnd);
		self::assertSame(expected: [], actual: $run->billedByContract);
		self::assertSame(expected: [], actual: $run->recognised);
		self::assertSame(expected: [], actual: $run->allocated);
	}//end testStartsEmpty()
}//end class
