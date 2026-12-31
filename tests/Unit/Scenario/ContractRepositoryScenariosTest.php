<?php

/**
 * Scenario tests for the contract repository of contract-lifecycle-management.
 *
 * The tests read the register fragment and the manifest fragment the app ships.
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

use PHPUnit\Framework\TestCase;

/**
 * The repository searches and filters the contracts, keeps documents as references and links a lease.
 */
final class ContractRepositoryScenariosTest extends TestCase {

	/**
	 * Read a JSON file of the app.
	 *
	 * @param string $relative The path from the app root.
	 *
	 * @return array<string, mixed> The decoded file.
	 */
	private function json(string $relative): array {
		return json_decode((string) file_get_contents(dirname(__DIR__, 3).'/'.$relative), true, 512, JSON_THROW_ON_ERROR);
	}//end json()

	/**
	 * The repository index page of the manifest fragment.
	 *
	 * @return array<string, mixed> The page config.
	 */
	private function repository(): array {
		$pages = array_column($this->json('src/manifest.d/contract-lifecycle-management.json')['pages'], null, 'id');

		return $pages['Contracts']['config'];
	}//end repository()

	/**
	 * Scenario: Repository search finds a contract by title.
	 *
	 * @return void
	 */
	public function testTheRepositoryIsSearchableThroughTheRegisterAndFilterable(): void {
		$config = $this->repository();

		$this->assertSame('Contract', $config['schema']);
		$this->assertTrue($config['search']);
		$this->assertSame(
			['contractType', 'status', 'contractOwner', 'counterpartyReference', 'costCenter'],
			array_column($config['filters'], 'key')
		);

		$sortable = array_column($config['columns'], 'sortable', 'key');
		$this->assertTrue($sortable['endDate']);
		$this->assertTrue($sortable['renewalDecisionDate']);
		$this->assertTrue($sortable['title']);
	}//end testTheRepositoryIsSearchableThroughTheRegisterAndFilterable()

	/**
	 * Scenario: Operator lists contracts via the OpenRegister API.
	 *
	 * The contract schema is declared in the register fragment, the list page reads it through the register, and no
	 * route of the app lists, creates or changes a contract on its own.
	 *
	 * @return void
	 */
	public function testContractsAreListedThroughTheRegisterAndNoLocalRouteServesThem(): void {
		$schemas = $this->json('lib/Settings/register.d/contract-lifecycle-management.json')['components']['schemas'];
		$this->assertArrayHasKey('Contract', $schemas);
		$this->assertSame('object', $schemas['Contract']['type']);

		$config = $this->repository();
		$this->assertSame('Contract', $config['schema']);
		$this->assertArrayHasKey('register', $config);

		$routes = (string) file_get_contents(dirname(__DIR__, 3).'/appinfo/routes.php');
		$this->assertSame(0, preg_match('/[\'"]url[\'"]\s*=>\s*[\'"][^\'"]*contracts?\b[^\'"]*[\'"]/i', $routes), 'a route serves contracts next to the register');
		$this->assertSame(0, preg_match('/[\'"]name[\'"]\s*=>\s*[\'"]contracts?#/i', $routes), 'a contract controller is routed');
	}//end testContractsAreListedThroughTheRegisterAndNoLocalRouteServesThem()

	/**
	 * Scenario: Expiring-soon filter surfaces contracts in the decision window.
	 *
	 * @return void
	 */
	public function testTheExpiringSoonFilterListsOnlyTheContractInTheDecisionWindow(): void {
		$quick = array_column($this->repository()['quickFilters'], 'filter', 'label');
		$this->assertSame([], $quick['All']);
		$filter = $quick['Expiring soon'];

		$this->assertSame(['active', 'expiring'], $filter['status']);
		$this->assertMatchesRegularExpression('/^@today\+(\d+)d$/', $filter['renewalDecisionDate']['lte']);
		preg_match('/^@today\+(\d+)d$/', $filter['renewalDecisionDate']['lte'], $window);

		$contracts = [
			['title' => 'in 10 days', 'status' => 'active', 'daysToDecision' => 10],
			['title' => 'in 200 days', 'status' => 'active', 'daysToDecision' => 200],
		];
		$listed = array_column(array_filter(
			$contracts,
			static fn (array $contract): bool => in_array($contract['status'], $filter['status'], true)
				&& $contract['daysToDecision'] <= (int) $window[1]
		), 'title');

		$this->assertSame(['in 10 days'], $listed);
	}//end testTheExpiringSoonFilterListsOnlyTheContractInTheDecisionWindow()

	/**
	 * Scenario: Attaching a contract document links an existing NC Files file.
	 *
	 * @return void
	 */
	public function testDocumentsAreFileReferencesAndNeverStoredBytes(): void {
		$documents = $this->json('lib/Settings/register.d/contract-lifecycle-management.json')['components']['schemas']['Contract']['properties']['documents'];

		$this->assertSame('array', $documents['type']);
		$this->assertSame(['fileId', 'path'], array_keys($documents['items']['properties']));
		$this->assertStringContainsString("Link, don't store", $documents['description']);
	}//end testDocumentsAreFileReferencesAndNeverStoredBytes()

	/**
	 * Scenario: A lease appears in the unified contract repository via the link.
	 *
	 * @return void
	 */
	public function testALeaseIsLinkedBySpecializationReference(): void {
		$properties = $this->json('lib/Settings/register.d/contract-lifecycle-management.json')['components']['schemas']['Contract']['properties'];

		$this->assertContains('lease', $properties['contractType']['enum']);
		$this->assertSame('string', $properties['specializationReference']['type']);
		$this->assertTrue($properties['specializationReference']['nullable']);
		$this->assertStringContainsString('never duplicates', $properties['specializationReference']['description']);
	}//end testALeaseIsLinkedBySpecializationReference()
}//end class
