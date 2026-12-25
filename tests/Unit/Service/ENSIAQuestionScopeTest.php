<?php

/**
 * ENSIAQuestionScopeTest — the ENSIA question scope defaults to empty and keeps assigned values.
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

use OCA\Shillinq\Service\ENSIAQuestionScope;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Covers OCA\Shillinq\Service\ENSIAQuestionScope.
 */
#[CoversClass(ENSIAQuestionScope::class)]
final class ENSIAQuestionScopeTest extends TestCase {

	/**
	 * A fresh scope selects no domain and names no cycle or administration.
	 *
	 * @return void
	 */
	public function testDefaultsAreEmpty(): void {
		$scope = new ENSIAQuestionScope();

		self::assertSame(expected: [], actual: $scope->domains);
		self::assertSame(expected: '', actual: $scope->cyclusId);
		self::assertSame(expected: '', actual: $scope->administrationId);
	}//end testDefaultsAreEmpty()

	/**
	 * Assigned domains, cycle and administration are kept.
	 *
	 * @return void
	 */
	public function testKeepsAssignedValues(): void {
		$scope = new ENSIAQuestionScope();
		$scope->domains = ['BIO' => true];
		$scope->cyclusId = 'cy-1';
		$scope->administrationId = 'adm-1';

		self::assertSame(expected: ['BIO' => true], actual: $scope->domains);
		self::assertSame(expected: 'cy-1', actual: $scope->cyclusId);
		self::assertSame(expected: 'adm-1', actual: $scope->administrationId);
	}//end testKeepsAssignedValues()
}//end class
