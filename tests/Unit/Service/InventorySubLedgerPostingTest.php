<?php

/**
 * Inventory sub-ledger posting tests
 *
 * @license EUPL-1.2
 * @copyright 2026 Conduction B.V.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Service;

use OCA\Shillinq\Service\CogsPosterService;
use OCA\Shillinq\Service\GlAdjustmentPosting;
use OCA\Shillinq\Service\InventoryGlAdjustmentPoster;
use OCA\Shillinq\Tests\Unit\Service\Support\DuckObjectServiceAdapter;
use OCP\IAppConfig;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

require_once __DIR__ . '/InMemoryObjectService.php';

/**
 * Inventory postings take their accounts from the active InventoryGLConfig and
 * carry the inventory sub-ledger reference on every line.
 *
 * @spec openspec/specs/inventory-cogs-posting/spec.md
 *
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 */
final class InventorySubLedgerPostingTest extends TestCase {

	/**
	 * A COGS service over the in-memory store.
	 *
	 * @param InMemoryObjectService $os The store.
	 * @param array<string,string> $config App config values.
	 *
	 * @return CogsPosterService
	 */
	private function cogsService(InMemoryObjectService $os, array $config): CogsPosterService {
		$appConfig = $this->createStub(IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key, string $default = ''): string => ($config[$key] ?? $default)
		);

		return new CogsPosterService(
			appConfig: $appConfig,
			logger: $this->createStub(LoggerInterface::class),
			objectService: new DuckObjectServiceAdapter($os),
		);

	}//end cogsService()

	/**
	 * An outbound move and its valuation.
	 *
	 * @return array{0: array<string,mixed>, 1: array<string,mixed>}
	 */
	private function moveAndValuation(): array {
		return [
			[
				'id' => 'mv-1',
				'movementNumber' => 'SM-2026-0010',
				'quantity' => 5.0,
				'movementType' => 'issue',
				'postedAt' => '2026-06-01T09:00:00Z',
				'administrationId' => 'adm-1',
			],
			['id' => 'iv-uuid-1', 'productId' => 'HP-200-B', 'status' => 'active', 'pendingCogs' => false],
		];

	}//end moveAndValuation()

	/**
	 * The sale dispatch posts on the active config's accounts, with the
	 * valuation as sub-ledger reference on both lines.
	 *
	 * @return void
	 */
	public function testCogsUsesTheActiveConfigAndCarriesTheSubLedgerReference(): void {
		$os = new InMemoryObjectService();
		$os->seed('InventoryGLConfig', [
			['administrationId' => 'adm-1', 'isActive' => true, 'cogsAccountNumber' => '7000', 'inventoryAssetAccountNumber' => '1400'],
		]);
		[$move, $valuation] = $this->moveAndValuation();

		$result = $this->cogsService(os: $os, config: ['register' => 'shillinq', 'cogs_account' => '5100', 'inventory_account' => '1300'])
			->postCogs(move: $move, valuation: $valuation, cogsCents: 44500);

		self::assertTrue($result['posted']);
		$lines = $os->setSchema('GLLine')->findAll();
		self::assertCount(2, $lines);
		$bySide = [];
		foreach ($lines as $line) {
			$bySide[$line['side']] = $line;
			self::assertSame('inventory', $line['subLedgerType']);
			self::assertSame('iv-uuid-1', $line['subLedgerRef']);
		}

		self::assertSame('7000', $bySide['debit']['accountNumber']);
		self::assertSame('1400', $bySide['credit']['accountNumber']);

	}//end testCogsUsesTheActiveConfigAndCarriesTheSubLedgerReference()

	/**
	 * Without an active config the app configuration still decides, and an
	 * inactive config is not used.
	 *
	 * @return void
	 */
	public function testCogsFallsBackToTheAppConfigWithoutAnActiveConfig(): void {
		$os = new InMemoryObjectService();
		$os->seed('InventoryGLConfig', [
			['administrationId' => 'adm-1', 'isActive' => false, 'cogsAccountNumber' => '7000', 'inventoryAssetAccountNumber' => '1400'],
		]);
		[$move, $valuation] = $this->moveAndValuation();

		$this->cogsService(os: $os, config: ['register' => 'shillinq', 'cogs_account' => '5100', 'inventory_account' => '1300'])
			->postCogs(move: $move, valuation: $valuation, cogsCents: 44500);

		$accounts = array_column($os->setSchema('GLLine')->findAll(), 'accountNumber');
		sort($accounts);
		self::assertSame(['1300', '5100'], $accounts);

	}//end testCogsFallsBackToTheAppConfigWithoutAnActiveConfig()

	/**
	 * A count-variance or write-down adjustment marks both lines as inventory
	 * sub-ledger lines, with the valuation as reference when it has one.
	 *
	 * @return void
	 */
	public function testAdjustmentLinesCarryTheSubLedgerFields(): void {
		$os = new InMemoryObjectService();
		$appConfig = $this->createStub(IAppConfig::class);
		$appConfig->method('getValueString')->willReturn('shillinq');
		$poster = new InventoryGlAdjustmentPoster(
			appConfig: $appConfig,
			logger: $this->createStub(LoggerInterface::class),
			objectService: new DuckObjectServiceAdapter($os),
		);
		$posting = new GlAdjustmentPosting(administrationId: 'adm-1', journalCode: 'NRV');
		$posting->debitAccount = '7100';
		$posting->creditAccount = '1400';
		$posting->amountCents = 1250;
		$posting->description = 'Count variance';
		$posting->sourceReference = 'CNT-1';
		$posting->postingDate = '2026-06-01';
		$posting->periodId = '2026-Q2';
		$posting->valuationId = 'iv-uuid-2';

		self::assertTrue($poster->postAdjustment(posting: $posting)['posted']);

		$lines = $os->setSchema('GLLine')->findAll();
		self::assertCount(2, $lines);
		foreach ($lines as $line) {
			self::assertSame('inventory', $line['subLedgerType']);
			self::assertSame('iv-uuid-2', $line['subLedgerRef']);
		}

	}//end testAdjustmentLinesCarryTheSubLedgerFields()
}//end class
