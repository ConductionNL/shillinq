<?php

/**
 * Scenarios of inventory-valuation-fifo-avg about the guards the register declares.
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
 * @spec openspec/specs/inventory-valuation-fifo-avg/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Scenario;

use OCA\Shillinq\Lifecycle\InventoryValuationMethodGuard;
use OCA\Shillinq\Tests\Unit\Service\Support\DuckObjectServiceAdapter;
use OCP\IAppConfig;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

require_once __DIR__ . '/../Service/InMemoryObjectService.php';

/**
 * Runs the guard the InventoryValuation schema names for each rule, on the scenario's data.
 *
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 */
final class InventoryValuationMethodScenariosTest extends TestCase {

	/**
	 * The in-memory store behind the guard.
	 *
	 * @var \OCA\Shillinq\Tests\Unit\Service\InMemoryObjectService
	 */
	private \OCA\Shillinq\Tests\Unit\Service\InMemoryObjectService $store;

	/**
	 * The guard, wired to the store.
	 *
	 * @var InventoryValuationMethodGuard
	 */
	private InventoryValuationMethodGuard $guard;

	/**
	 * Set up the guard.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->store = new \OCA\Shillinq\Tests\Unit\Service\InMemoryObjectService();
		$appConfig = $this->createStub(IAppConfig::class);
		$appConfig->method('getValueString')->willReturn('shillinq');
		$this->guard = new InventoryValuationMethodGuard(
			appConfig: $appConfig,
			logger: $this->createStub(LoggerInterface::class),
			objectService: new DuckObjectServiceAdapter($this->store),
		);
	}//end setUp()

	/**
	 * The InventoryValuation lifecycle declaration of the register fragment.
	 *
	 * @return array<string, mixed>
	 */
	private function lifecycle(): array {
		$fragment = json_decode(
			(string)file_get_contents(dirname(__DIR__, 3) . '/lib/Settings/register.d/inventory-valuation-fifo-avg.json'),
			true,
			512,
			JSON_THROW_ON_ERROR
		);

		return $fragment['components']['schemas']['InventoryValuation']['x-openregister-lifecycle'];
	}//end lifecycle()

	/**
	 * Run the guard a declaration names, as the lifecycle engine would.
	 *
	 * @param string               $declared The `Class::method` the register names.
	 * @param array<string, mixed> $record   The record handed to the guard.
	 *
	 * @return bool What the guard answered.
	 */
	private function askGuard(string $declared, array $record): bool {
		[$class, $method] = explode('::', $declared);
		self::assertSame(InventoryValuationMethodGuard::class, $class);

		return $this->guard->{$method}($record);
	}//end run()

	/**
	 * A method change on an item with 50 on hand is refused by the declared guard.
	 *
	 * @return void
	 */
	public function testAMethodChangeOnAStockedItemIsRefused(): void {
		$lifecycle = $this->lifecycle();
		$rule = $lifecycle['validations']['onUpdate']['methodChangeRequiresZeroStock'];
		self::assertSame('CHANGED(valuationMethod) AND @current.quantity > 0', $rule['condition']);
		self::assertSame($rule['guard'], $lifecycle['transitions']['methodChange']['requires']);

		$stocked = ['productId' => 'GT-10-2026', 'warehouse' => 'Magazijn Noord', 'quantity' => 50, 'valuationMethod' => 'FIFO'];

		self::assertFalse($this->askGuard(declared: $rule['guard'], record: $stocked));
	}//end testAMethodChangeOnAStockedItemIsRefused()

	/**
	 * A method change on an item with nothing on hand is let through by the declared guard.
	 *
	 * @return void
	 */
	public function testAMethodChangeOnAZeroStockItemIsPermitted(): void {
		$lifecycle = $this->lifecycle();
		$declared = $lifecycle['transitions']['methodChange']['requires'];

		$empty = ['productId' => 'GT-10-2026', 'warehouse' => 'Magazijn Noord', 'quantity' => 0, 'valuationMethod' => 'FIFO'];

		self::assertTrue($this->askGuard(declared: $declared, record: $empty));
		self::assertSame('active', $lifecycle['transitions']['methodChange']['from']);
		self::assertSame('active', $lifecycle['transitions']['methodChange']['to']);
	}//end testAMethodChangeOnAZeroStockItemIsPermitted()

	/**
	 * A second active valuation for the same product and warehouse is refused on create.
	 *
	 * @return void
	 */
	public function testASecondActiveValuationForTheSameItemAndWarehouseIsRefused(): void {
		$rule = $this->lifecycle()['validations']['onCreate']['uniqueActiveSnapshot'];
		self::assertSame("@proposed.status == 'active'", $rule['condition']);
		$this->store->seed(schema: 'InventoryValuation', rows: [
			['id' => 'iv-1', 'productId' => 'GT-10-2026', 'warehouse' => 'Magazijn Noord', 'status' => 'active', 'administrationId' => 'adm-1'],
		]);

		$second = ['productId' => 'GT-10-2026', 'warehouse' => 'Magazijn Noord', 'status' => 'active', 'administrationId' => 'adm-1'];
		$otherWarehouse = ['productId' => 'GT-10-2026', 'warehouse' => 'Magazijn Zuid', 'status' => 'active', 'administrationId' => 'adm-1'];

		self::assertFalse($this->askGuard(declared: $rule['guard'], record: $second));
		self::assertTrue($this->askGuard(declared: $rule['guard'], record: $otherWarehouse));
	}//end testASecondActiveValuationForTheSameItemAndWarehouseIsRefused()

	/**
	 * Marking a valuation with 200 on hand obsolete is refused by the guard both obsolete transitions declare.
	 *
	 * @return void
	 */
	public function testMarkingAStockedValuationObsoleteIsRefused(): void {
		$transitions = $this->lifecycle()['transitions'];

		foreach (['obsoleteFromActive' => 'active', 'obsoleteFromAdjusted' => 'adjusted'] as $name => $from) {
			self::assertSame($from, $transitions[$name]['from']);
			self::assertSame('obsolete', $transitions[$name]['to']);
			self::assertSame(InventoryValuationMethodGuard::class . '::checkZeroStock', $transitions[$name]['requires']);
		}

		$stocked = ['productId' => 'KP-A4-500', 'warehouse' => 'Magazijn Noord', 'quantity' => 200, 'status' => 'active'];
		$empty   = ['productId' => 'KP-A4-500', 'warehouse' => 'Magazijn Noord', 'quantity' => 0, 'status' => 'active'];

		self::assertFalse($this->askGuard(declared: $transitions['obsoleteFromActive']['requires'], record: $stocked));
		self::assertTrue($this->askGuard(declared: $transitions['obsoleteFromActive']['requires'], record: $empty));
	}//end testMarkingAStockedValuationObsoleteIsRefused()

	/**
	 * A manual correction moves an active valuation to adjusted, and a confirmed one back to active.
	 *
	 * @return void
	 */
	public function testAManualCorrectionMovesAnActiveValuationToAdjusted(): void {
		$lifecycle = $this->lifecycle();

		self::assertSame('status', $lifecycle['field']);
		self::assertSame('active', $lifecycle['initialState']);
		$adjust  = $lifecycle['transitions']['adjust'];
		$confirm = $lifecycle['transitions']['confirmAdjustment'];

		self::assertSame(['active', 'adjusted'], [$adjust['from'], $adjust['to']]);
		self::assertSame(['adjusted', 'active'], [$confirm['from'], $confirm['to']]);
		self::assertArrayNotHasKey('requires', $lifecycle['transitions']['adjust']);
	}//end testAManualCorrectionMovesAnActiveValuationToAdjusted()
}//end class
