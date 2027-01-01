<?php

/**
 * GR/IR clearing on the inventory posting configuration
 *
 * @license EUPL-1.2
 * @copyright 2026 Conduction B.V.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Service;

use OCA\Shillinq\Service\AdministrationContextService;
use OCA\Shillinq\Service\GRIRClearingService;
use OCA\Shillinq\Tests\Unit\Service\Support\DuckObjectServiceAdapter;
use OCP\IAppConfig;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

require_once __DIR__ . '/InMemoryObjectService.php';

/**
 * A goods receipt posts on the accounts of the administration's active
 * InventoryGLConfig and its lines carry the inventory sub-ledger reference.
 *
 * @spec openspec/specs/inventory-cogs-posting/spec.md
 *
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 */
final class GRIRClearingInventoryConfigTest extends TestCase {

	/**
	 * In-memory object store.
	 *
	 * @var InMemoryObjectService
	 */
	private InMemoryObjectService $os;

	/**
	 * The service under test.
	 *
	 * @var GRIRClearingService
	 */
	private GRIRClearingService $service;

	/**
	 * Set up the service on an in-memory store, with no app-config accounts.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->os = new InMemoryObjectService();
		$appConfig = $this->createStub(IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key, string $default = ''): string => $default
		);
		$context = $this->createStub(AdministrationContextService::class);
		$context->method('canAccess')->willReturn(true);

		$this->service = new GRIRClearingService(
			appConfig: $appConfig,
			administrationContext: $context,
			logger: $this->createStub(LoggerInterface::class),
			objectService: new DuckObjectServiceAdapter($this->os),
		);

	}//end setUp()

	/**
	 * Seed the active config and a PO line without its own account.
	 *
	 * @param bool $active Whether the config is active.
	 *
	 * @return void
	 */
	private function seedConfigAndLine(bool $active): void {
		$this->os->seed('InventoryGLConfig', [[
			'administrationId' => 'adm-1',
			'isActive' => $active,
			'inventoryAssetAccountNumber' => '1400',
			'grIrClearingAccountNumber' => '1800',
		]]);
		$this->os->seed('PurchaseOrderLine', [['id' => 'pl-1', 'administrationId' => 'adm-1', 'unitPrice' => 1250]]);

	}//end seedConfigAndLine()

	/**
	 * 20 items at 12.50 debit 1400 and credit 1800 with 250.00, and both lines
	 * point at the valuation.
	 *
	 * @return void
	 */
	public function testReceiptHitsTheConfiguredAccountsWithTheSubLedgerReference(): void {
		$this->seedConfigAndLine(active: true);

		$result = $this->service->createGRIRPosting(
			'adm-1',
			['receivedAt' => '2026-02-03T10:00:00Z'],
			['id' => 'gl-1', 'poLineId' => 'pl-1', 'quantityAccepted' => 20, 'inventoryValuationId' => 'iv-uuid-1']
		);

		self::assertTrue($result['posted']);
		$lines = $this->os->setSchema('GLLine')->findAll();
		self::assertCount(2, $lines);
		$bySide = [];
		foreach ($lines as $line) {
			$bySide[$line['side']] = $line;
			self::assertSame(250.0, (float)$line['amount']);
			self::assertSame('inventory', $line['subLedgerType']);
			self::assertSame('iv-uuid-1', $line['subLedgerRef']);
		}

		self::assertSame('1400', $bySide['debit']['accountNumber']);
		self::assertSame('1800', $bySide['credit']['accountNumber']);

	}//end testReceiptHitsTheConfiguredAccountsWithTheSubLedgerReference()

	/**
	 * A PO line with its own GL account keeps it; the config fills the credit.
	 *
	 * @return void
	 */
	public function testAPoLineAccountIsKept(): void {
		$this->seedConfigAndLine(active: true);
		$this->os->seed('PurchaseOrderLine', [['id' => 'pl-2', 'administrationId' => 'adm-1', 'glAccount' => '4500', 'unitPrice' => 1000]]);

		$this->service->createGRIRPosting('adm-1', [], ['id' => 'gl-2', 'poLineId' => 'pl-2', 'quantityAccepted' => 1]);

		$accounts = array_column($this->os->setSchema('GLLine')->findAll(), 'accountNumber');
		sort($accounts);
		self::assertSame(['1800', '4500'], $accounts);

	}//end testAPoLineAccountIsKept()

	/**
	 * Without an active config the receipt is refused as before: no accounts
	 * are configured, and nothing is posted.
	 *
	 * @return void
	 */
	public function testAnInactiveConfigIsNotUsed(): void {
		$this->seedConfigAndLine(active: false);

		$result = $this->service->createGRIRPosting('adm-1', [], ['id' => 'gl-3', 'poLineId' => 'pl-1', 'quantityAccepted' => 20]);

		self::assertFalse($result['posted']);
		self::assertSame([], $this->os->setSchema('GLLine')->findAll());

	}//end testAnInactiveConfigIsNotUsed()

	/**
	 * A receipt line that names no valuation gets the one its StockMove created.
	 *
	 * @return void
	 */
	public function testTheValuationIsFoundThroughTheReceiptMove(): void {
		$this->seedConfigAndLine(active: true);
		$this->os->seed('StockMove', [['id' => 'sm-1', 'uuid' => 'move-uuid-1', 'administrationId' => 'adm-1', 'movementNumber' => 'SM-0007-GL4']]);
		$this->os->seed('InventoryValuation', [[
			'id' => 'v-1',
			'uuid' => 'iv-uuid-9',
			'administrationId' => 'adm-1',
			'lastStockMoveUuid' => 'move-uuid-1',
		]]);

		$this->service->createGRIRPosting(
			'adm-1',
			['grnNumber' => 'GRN-0007'],
			['id' => 'gl-4', 'poLineId' => 'pl-1', 'quantityAccepted' => 20]
		);

		$refs = array_column($this->os->setSchema('GLLine')->findAll(), 'subLedgerRef');
		self::assertSame(['iv-uuid-9', 'iv-uuid-9'], $refs);

	}//end testTheValuationIsFoundThroughTheReceiptMove()

	/**
	 * Without a posted move the reference stays empty and the receipt still posts.
	 *
	 * @return void
	 */
	public function testAReceiptWithoutAMoveStillPosts(): void {
		$this->seedConfigAndLine(active: true);

		$result = $this->service->createGRIRPosting(
			'adm-1',
			['grnNumber' => 'GRN-0008'],
			['id' => 'gl-5', 'poLineId' => 'pl-1', 'quantityAccepted' => 20]
		);

		self::assertTrue($result['posted']);
		self::assertSame([], array_filter(array_column($this->os->setSchema('GLLine')->findAll(), 'subLedgerRef')));

	}//end testAReceiptWithoutAMoveStillPosts()
}//end class
