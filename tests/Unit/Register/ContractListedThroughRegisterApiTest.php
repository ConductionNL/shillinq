<?php

/**
 * Contracts are listed through OpenRegister's object API, not an app endpoint.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Register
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
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Register;

use OCA\Shillinq\Tests\Unit\Service\Support\RegisterSchema;
use PHPUnit\Framework\TestCase;

/**
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 */
final class ContractListedThroughRegisterApiTest extends TestCase {

	private const ROUTES = __DIR__ . '/../../../appinfo/routes.php';

	private const CONTROLLERS = __DIR__ . '/../../../lib/Controller';

	/**
	 * Scenario: Operator lists contracts via the OpenRegister API.
	 *
	 * The Contract schema is part of the register OpenRegister serves its standard list API for, and the
	 * app declares no contract route and no contract controller of its own.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/contract-lifecycle-management/spec.md#scenario-operator-lists-contracts-via-the-openregister-api
	 */
	public function testContractsAreListedThroughTheRegisterApiWithoutAnAppEndpoint(): void {
		$schema = RegisterSchema::schema(slug: 'Contract');
		$this->assertSame('Contract', $schema['slug']);
		$this->assertArrayHasKey('contractNumber', $schema['properties']);

		$routes = (string) file_get_contents(self::ROUTES);
		$declared = preg_match_all("/'(?:name|url)'\s*=>\s*'([^']*)'/", $routes, $matches);
		$this->assertGreaterThan(50, $declared, 'the route table was read');
		$contractRoutes = array_values(array_filter($matches[1], static fn (string $value): bool => stripos($value, 'contract') !== false));
		$this->assertSame([], $contractRoutes, 'no app route serves contracts');

		$controllers = array_map('basename', (array) glob(self::CONTROLLERS . '/*Contract*Controller.php'));
		$this->assertSame([], $controllers, 'no app controller serves contracts');
	}//end testContractsAreListedThroughTheRegisterApiWithoutAnAppEndpoint()
}//end class
