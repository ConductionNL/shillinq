<?php

/**
 * HandoverScopeTest — the handover scope keeps its administration and period.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Controller
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Controller;

use OCA\Shillinq\Controller\HandoverScope;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Covers OCA\Shillinq\Controller\HandoverScope.
 */
#[CoversClass(HandoverScope::class)]
final class HandoverScopeTest extends TestCase {

	/**
	 * The administration and period passed in are kept as given.
	 *
	 * @return void
	 */
	public function testConstructedValuesAreKept(): void {
		$scope = new HandoverScope(administrationId: 'adm-1', period: '2026-11');

		self::assertSame(expected: 'adm-1', actual: $scope->administrationId);
		self::assertSame(expected: '2026-11', actual: $scope->period);
	}//end testConstructedValuesAreKept()
}//end class
