<?php

/**
 * PoolActivationWindowTest — a pool activation window keeps its scope and period.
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

use OCA\Shillinq\Lifecycle\PoolActivationWindow;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Covers OCA\Shillinq\Lifecycle\PoolActivationWindow.
 */
#[CoversClass(PoolActivationWindow::class)]
final class PoolActivationWindowTest extends TestCase {

	/**
	 * The constructed values are kept.
	 *
	 * @return void
	 */
	public function testKeepsScopeAndPeriod(): void {
		$window = new PoolActivationWindow(selfId: 'p-1', clientId: 'c-1', projectId: '', start: '2026-01-01', end: '2026-12-31');

		self::assertSame(expected: 'p-1', actual: $window->selfId);
		self::assertSame(expected: 'c-1', actual: $window->clientId);
		self::assertSame(expected: '', actual: $window->projectId);
		self::assertSame(expected: '2026-01-01', actual: $window->start);
		self::assertSame(expected: '2026-12-31', actual: $window->end);
	}//end testKeepsScopeAndPeriod()
}//end class
