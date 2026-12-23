<?php

/**
 * BcfClaimScopeTest — the BCF claim scope keeps its register, administration and quarter.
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

use OCA\Shillinq\Service\BcfClaimScope;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Covers OCA\Shillinq\Service\BcfClaimScope.
 */
#[CoversClass(BcfClaimScope::class)]
final class BcfClaimScopeTest extends TestCase {

	/**
	 * The register, administration and claim quarter passed in are kept as given.
	 *
	 * @return void
	 */
	public function testConstructedValuesAreKept(): void {
		$scope = new BcfClaimScope(register: 'books', administrationId: 'adm-1', claimQuarter: '2026-Q3');

		self::assertSame(expected: 'books', actual: $scope->register);
		self::assertSame(expected: 'adm-1', actual: $scope->administrationId);
		self::assertSame(expected: '2026-Q3', actual: $scope->claimQuarter);
	}//end testConstructedValuesAreKept()
}//end class
