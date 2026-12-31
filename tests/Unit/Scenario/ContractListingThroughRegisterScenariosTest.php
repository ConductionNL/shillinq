<?php

/**
 * Contracts are listed through OpenRegister's object API, with no app-local CRUD endpoint.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Scenario
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/contract-lifecycle-management/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Scenario;

use OCA\Shillinq\Tests\Unit\Service\Support\RegisterSchema;
use PHPUnit\Framework\TestCase;

/**
 * The Contract schema lives in the merged register, so OpenRegister lists its objects; routes.php adds no contract endpoint.
 */
final class ContractListingThroughRegisterScenariosTest extends TestCase {

	/**
	 * The merged register declares the Contract schema with its required fields, and routes.php has no contract list or CRUD route.
	 *
	 * @return void
	 */
	public function testContractsAreListedThroughTheRegisterWithNoLocalEndpoint(): void {
		$schema = RegisterSchema::schema('Contract');

		self::assertSame(['contractNumber', 'title', 'contractType', 'status'], $schema['required']);

		$routes = (string) file_get_contents(__DIR__ . '/../../../appinfo/routes.php');
		self::assertSame(
			0,
			preg_match("/'url'\s*=>\s*'\/(?:api\/)?(?:v\d+\/)?contracts?(?:[\/'{])/i", $routes),
			'no route lists or edits contracts: OpenRegister serves them'
		);
		self::assertSame(0, preg_match("/'name'\s*=>\s*'contracts?#/i", $routes), 'no contract controller is routed');
	}//end testContractsAreListedThroughTheRegisterWithNoLocalEndpoint()
}//end class
