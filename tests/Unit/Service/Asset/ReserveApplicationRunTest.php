<?php

/**
 * ReserveApplicationRunTest — the asset and reserve are kept; amounts and texts start empty.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Service\Asset
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Service\Asset;

use OCA\Shillinq\Service\Asset\ReserveApplicationRun;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Covers OCA\Shillinq\Service\Asset\ReserveApplicationRun.
 */
#[CoversClass(ReserveApplicationRun::class)]
final class ReserveApplicationRunTest extends TestCase {

	/**
	 * A new run keeps the asset and reserve, with zero amounts and empty texts.
	 *
	 * @return void
	 */
	public function testKeepsAssetAndReserveAndStartsEmpty(): void {
		$run = new ReserveApplicationRun(asset: ['id' => 'ast-1'], reserve: ['id' => 'res-1']);

		self::assertSame(expected: ['id' => 'ast-1'], actual: $run->asset);
		self::assertSame(expected: ['id' => 'res-1'], actual: $run->reserve);
		self::assertSame(expected: 0, actual: $run->basis);
		self::assertSame(expected: 0, actual: $run->applied);
		self::assertSame(expected: '', actual: $run->text);
		self::assertSame(expected: '', actual: $run->date);
		self::assertSame(expected: '', actual: $run->journalId);
	}//end testKeepsAssetAndReserveAndStartsEmpty()
}//end class
