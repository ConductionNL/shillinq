<?php

/**
 * DunningRunCheckTest — the dunning run check keeps its run and register.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Lifecycle
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Lifecycle;

use OCA\Shillinq\Lifecycle\DunningRunCheck;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Covers OCA\Shillinq\Lifecycle\DunningRunCheck.
 */
#[CoversClass(DunningRunCheck::class)]
final class DunningRunCheckTest extends TestCase {

	/**
	 * The constructed run id and register are kept.
	 *
	 * @return void
	 */
	public function testKeepsRunAndRegister(): void {
		$check = new DunningRunCheck(runId: 'run-7', register: 'books');

		self::assertSame(expected: 'run-7', actual: $check->runId);
		self::assertSame(expected: 'books', actual: $check->register);
	}//end testKeepsRunAndRegister()
}//end class
