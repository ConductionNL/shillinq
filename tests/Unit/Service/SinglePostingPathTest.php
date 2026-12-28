<?php

/**
 * Unit tests for the one inventory posting path (inventory-single-posting-path).
 *
 * Each movement kind (sale dispatch, goods receipt, count variance) posts
 * through its service once and creates one GLTransaction; posting the same
 * movement again creates no second transaction.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/inventory-single-posting-path/tasks.md#task-3
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Service;

use OCA\Shillinq\Service\AdministrationContextService;
use OCA\Shillinq\Service\CogsPosterService;
use OCA\Shillinq\Service\GRIRClearingService;
use OCA\Shillinq\Service\PostedTransactionLookup;
use OCA\Shillinq\Tests\Unit\Service\Support\DuckObjectServiceAdapter;
use OCP\IAppConfig;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

require_once __DIR__ . '/InMemoryObjectService.php';

// phpcs:disable CustomSniffs.Functions.NamedParameters

/**
 * One posting per movement, for each movement kind.
 *
 * @spec openspec/changes/inventory-single-posting-path/tasks.md#task-3
 */
final class SinglePostingPathTest extends TestCase {

	/**
	 * The in-memory register.
	 *
	 * @var InMemoryObjectService
	 */
	private InMemoryObjectService $os;

	/**
	 * App config with the COGS and inventory accounts set.
	 *
	 * @var IAppConfig
	 */
	private IAppConfig $appConfig;

	/**
	 * Build the register and config.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->os = new InMemoryObjectService();
		$config = [
			CogsPosterService::CFG_COGS_ACCOUNT => '7000',
			CogsPosterService::CFG_INVENTORY_ACCOUNT => '1400',
		];
		$this->appConfig = $this->createStub(IAppConfig::class);
		$this->appConfig->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key, string $default = ''): string => ($config[$key] ?? $default)
		);

	}//end setUp()

	/**
	 * The COGS poster on the in-memory register.
	 *
	 * @return CogsPosterService
	 */
	private function cogs(): CogsPosterService {
		return new CogsPosterService(
			appConfig: $this->appConfig,
			logger: $this->createStub(LoggerInterface::class),
			objectService: new DuckObjectServiceAdapter($this->os),
		);

	}//end cogs()

	/**
	 * The transactions on the register.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	private function transactions(): array {
		return $this->os->dump('GLTransaction');

	}//end transactions()

	/**
	 * A sale dispatch posts one COGS transaction, and a second post of the
	 * same move writes nothing.
	 *
	 * @return void
	 */
	public function testASaleDispatchPostsOnce(): void {
		$move = ['id' => 'mv-1', 'movementNumber' => 'SM-1', 'movementType' => 'issue', 'administrationId' => 'adm-1', 'itemId' => 'KZA-001', 'quantity' => 5, 'postedAt' => '2026-03-02T09:00:00Z'];

		$first = $this->cogs()->postCogs($move, ['id' => 'val-1'], 22500);
		self::assertTrue($first['posted']);
		self::assertCount(1, $this->transactions());
		self::assertSame('COGS-2026-SM-1', $this->transactions()[0]['transactionNumber']);
		self::assertSame(['7000', '1400'], array_column($this->os->dump('GLLine'), 'accountNumber'));

		$second = $this->cogs()->postCogs($move, ['id' => 'val-1'], 22500);
		self::assertFalse($second['posted']);
		self::assertTrue($second['alreadyPosted']);
		self::assertSame('COGS-2026-SM-1', $second['transaction']['transactionNumber']);
		self::assertCount(1, $this->transactions());
		self::assertCount(2, $this->os->dump('GLLine'));

	}//end testASaleDispatchPostsOnce()

	/**
	 * The same movement number in another administration is its own posting.
	 *
	 * @return void
	 */
	public function testAnotherAdministrationPostsItsOwnMove(): void {
		$move = ['id' => 'mv-1', 'movementNumber' => 'SM-1', 'administrationId' => 'adm-1', 'quantity' => 1, 'postedAt' => '2026-03-02'];

		$this->cogs()->postCogs($move, ['id' => 'val-1'], 100);
		$other = $this->cogs()->postCogs(array_merge($move, ['administrationId' => 'adm-2']), ['id' => 'val-2'], 100);

		self::assertTrue($other['posted']);
		self::assertSame(['adm-1', 'adm-2'], array_column($this->transactions(), 'administrationId'));

	}//end testAnotherAdministrationPostsItsOwnMove()

	/**
	 * A goods receipt line posts one GR/IR clearing transaction, and a second
	 * post of the same line writes nothing.
	 *
	 * @return void
	 */
	public function testAGoodsReceiptPostsOnce(): void {
		$context = $this->createStub(AdministrationContextService::class);
		$context->method('canAccess')->willReturn(true);
		$service = new GRIRClearingService(
			appConfig: $this->appConfig,
			administrationContext: $context,
			logger: $this->createStub(LoggerInterface::class),
			objectService: new DuckObjectServiceAdapter($this->os),
		);
		$this->os->seed('PurchaseOrderLine', [['id' => 'pl-1', 'administrationId' => 'adm-1', 'glAccount' => '1400', 'unitPrice' => 1250]]);
		$grn = ['grnNumber' => 'GRN-7', 'receivedAt' => '2026-02-03T10:00:00Z'];
		$line = ['id' => 'line-1', 'poLineId' => 'pl-1', 'quantityAccepted' => 20];

		$first = $service->createGRIRPosting('adm-1', $grn, $line);
		self::assertTrue($first['posted']);
		self::assertSame(25000, $first['amountCents']);
		self::assertCount(1, $this->transactions());

		$second = $service->createGRIRPosting('adm-1', $grn, $line);
		self::assertFalse($second['posted']);
		self::assertTrue($second['alreadyPosted']);
		self::assertSame('GRIR-GRN-7-LINE1', $second['transaction']['transactionNumber']);
		self::assertCount(1, $this->transactions());
		self::assertCount(2, $this->os->dump('GLLine'));

	}//end testAGoodsReceiptPostsOnce()

	/**
	 * A count variance becomes an issue move that posts through the COGS
	 * path once; posting the move again writes nothing.
	 *
	 * @return void
	 */
	public function testACountVariancePostsOnce(): void {
		$move = ['id' => 'mv-cc-1', 'movementNumber' => 'CC-3-KBN-003', 'movementType' => 'issue', 'administrationId' => 'adm-1', 'itemId' => 'KBN-003', 'quantity' => 10, 'postedAt' => '2026-04-01'];

		self::assertTrue($this->cogs()->postCogs($move, ['id' => 'val-3'], 8750)['posted']);
		self::assertTrue($this->cogs()->postCogs($move, ['id' => 'val-3'], 8750)['alreadyPosted']);

		self::assertSame(['COGS-2026-CC-3-KBN-003'], array_column($this->transactions(), 'transactionNumber'));

	}//end testACountVariancePostsOnce()

	/**
	 * The lookup ignores an empty number and matches on administration and
	 * number together.
	 *
	 * @return void
	 */
	public function testTheLookupMatchesNumberWithinTheAdministration(): void {
		$this->os->seed('GLTransaction', [['id' => 't-1', 'administrationId' => 'adm-1', 'transactionNumber' => 'COGS-2026-SM-1']]);
		$lookup = new PostedTransactionLookup(
			objectService: new DuckObjectServiceAdapter($this->os),
			appConfig: $this->appConfig,
			logger: $this->createStub(LoggerInterface::class),
			source: 'test'
		);

		self::assertSame('t-1', $lookup->existing('adm-1', 'COGS-2026-SM-1')['id']);
		self::assertNull($lookup->existing('adm-2', 'COGS-2026-SM-1'));
		self::assertNull($lookup->existing('adm-1', 'COGS-2026-SM-2'));
		self::assertNull($lookup->existing('adm-1', ''));
		self::assertSame(
			['posted' => false, 'alreadyPosted' => true, 'transaction' => ['transactionNumber' => 'X-1'], 'message' => 'already posted as X-1'],
			$lookup->alreadyPosted(['transactionNumber' => 'X-1'])
		);

	}//end testTheLookupMatchesNumberWithinTheAdministration()
}//end class
