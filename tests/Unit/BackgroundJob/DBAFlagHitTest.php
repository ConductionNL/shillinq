<?php

/**
 * DBAFlagHitTest — a raised DBA flag keeps its type and details.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\BackgroundJob
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\BackgroundJob;

use OCA\Shillinq\BackgroundJob\DBAFlagHit;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Covers OCA\Shillinq\BackgroundJob\DBAFlagHit.
 */
#[CoversClass(DBAFlagHit::class)]
final class DBAFlagHitTest extends TestCase {

	/**
	 * The constructed type and details are kept.
	 *
	 * @return void
	 */
	public function testKeepsTypeAndDetails(): void {
		$hit = new DBAFlagHit(type: 'single_client', details: ['client' => 'c-1']);

		self::assertSame(expected: 'single_client', actual: $hit->type);
		self::assertSame(expected: ['client' => 'c-1'], actual: $hit->details);
	}//end testKeepsTypeAndDetails()
}//end class
