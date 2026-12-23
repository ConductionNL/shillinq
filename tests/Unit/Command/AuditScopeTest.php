<?php

/**
 * AuditScopeTest — the object service and register slug are kept as given.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Command
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Command;

use OCA\Shillinq\Command\AuditScope;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use stdClass;

/**
 * Covers OCA\Shillinq\Command\AuditScope.
 */
#[CoversClass(AuditScope::class)]
final class AuditScopeTest extends TestCase {

	/**
	 * The constructed object service and register slug are kept unchanged.
	 *
	 * @return void
	 */
	public function testKeepsTheObjectServiceAndRegisterSlug(): void {
		$service = new stdClass();
		$scope   = new AuditScope(objectService: $service, registerSlug: 'books');

		self::assertSame(expected: $service, actual: $scope->objectService);
		self::assertSame(expected: 'books', actual: $scope->registerSlug);
	}//end testKeepsTheObjectServiceAndRegisterSlug()
}//end class
