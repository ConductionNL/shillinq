<?php

/**
 * Unit tests for CogsPosterService.
 *
 * Covers REQ-INV-007:
 *  - balanced GLTransaction posted when accounts configured
 *  - WARNING + status=adjusted + pendingCogs=true when accounts missing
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
 * @spec openspec/changes/archive/2026-06-14-inventory-valuation-fifo-avg/tasks.md#task-9
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Service;

use OCA\Shillinq\Service\CogsPosterService;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\Shillinq\Tests\Unit\Service\Support\DuckObjectServiceAdapter;
use OCA\Shillinq\Tests\Unit\Service\Support\NonArrayPayloadEntity;
use OCP\IAppConfig;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

require_once __DIR__ . '/InMemoryObjectService.php';

/**
 * CogsPosterService unit tests.
 *
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 */
final class CogsPosterServiceTest extends TestCase {

	/**
	 * Build a service with custom appConfig values.
	 *
	 * @param InMemoryObjectService $os The stub.
	 * @param array<string,string> $config Config overrides.
	 * @param LoggerInterface|null $logger Optional logger to assert.
	 *
	 * @return CogsPosterService
	 */
	private function makeService(
		InMemoryObjectService $os,
		array $config = [],
		?LoggerInterface $logger = null,
	): CogsPosterService {
		$container = $this->createStub(ContainerInterface::class);
		$container->method('get')->willReturn($os);

		$appConfig = $this->createStub(IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(
			static function (string $app, string $key, string $default = '') use ($config): string {
				return ($config[$key] ?? $default);
			}
		);

		$logger ??= $this->createStub(LoggerInterface::class);

		return new CogsPosterService(
			appConfig: $appConfig,
			logger: $logger,
			objectService: new DuckObjectServiceAdapter($os),
		);

	}//end makeService()

	/**
	 * REQ-INV-007 happy path: configured accounts produce a balanced
	 * 2-line GLTransaction.
	 *
	 * @return void
	 */
	public function testBalancedTransactionWhenAccountsConfigured(): void {
		$os = new InMemoryObjectService();
		$service = $this->makeService(
			os: $os,
			config: [
				'register' => 'shillinq',
				'cogs_account' => '5100',
				'inventory_account' => '1300',
			]
		);

		$move = [
			'id' => 'mv-1',
			'movementNumber' => 'SM-2026-0010',
			'itemId' => 'HP-200-B',
			'quantity' => 5.0,
			'movementType' => 'issue',
			'sourceLocationId' => 'Magazijn Zuid',
			'postedAt' => '2026-06-01T09:00:00Z',
			'administrationId' => 'adm-1',
		];
		$valuation = [
			'id' => 'iv-1',
			'productId' => 'HP-200-B',
			'warehouse' => 'Magazijn Zuid',
			'status' => 'active',
			'pendingCogs' => false,
			'valuationMethod' => 'FIFO',
		];

		// 5 * 89.00 = 445.00 -> 44500 cents.
		$result = $service->postCogs(move: $move, valuation: $valuation, cogsCents: 44500);

		self::assertTrue($result['posted']);
		self::assertSame(44500, $result['cogsCents']);

		$txnRows = $os->setSchema('GLTransaction')->findAll();
		self::assertCount(1, $txnRows);
		self::assertSame('mv-1', $txnRows[0]['sourceReference']);
		self::assertSame('EUR', $txnRows[0]['currency']);

		$lines = $os->setSchema('GLLine')->findAll();
		self::assertCount(2, $lines);

		$debits = array_filter($lines, static fn (array $l): bool => $l['side'] === 'debit');
		$credits = array_filter($lines, static fn (array $l): bool => $l['side'] === 'credit');
		self::assertCount(1, $debits);
		self::assertCount(1, $credits);

		$debit = array_values($debits)[0];
		$credit = array_values($credits)[0];

		self::assertSame('5100', $debit['accountNumber']);
		self::assertSame(445.0, (float)$debit['amount']);
		self::assertSame('1300', $credit['accountNumber']);
		self::assertSame(445.0, (float)$credit['amount']);

		// REQ-GLS-001: both COGS legs carry the parent's administration.
		self::assertSame('adm-1', $txnRows[0]['administrationId']);
		self::assertSame('adm-1', $debit['administrationId']);
		self::assertSame('adm-1', $credit['administrationId']);

	}//end testBalancedTransactionWhenAccountsConfigured()

	/**
	 * Scenario "Issue move posts COGS GL entry": an issue of 10 at 25.00 posts a
	 * debit of 250.00 on 5100 and a credit of 250.00 on 1300, both tagged as
	 * inventory sub-ledger lines.
	 *
	 * @return void
	 */
	public function testIssueMovePostsCogsDebitAndInventoryCreditOfTheSameAmount(): void {
		$os = new InMemoryObjectService();
		$service = $this->makeService(
			os: $os,
			config: ['register' => 'shillinq', 'cogs_account' => '5100', 'inventory_account' => '1300']
		);

		$move = [
			'id' => 'mv-999',
			'movementNumber' => 'SM-999',
			'quantity' => 10.0,
			'unitCost' => 25.0,
			'movementType' => 'issue',
			'postedAt' => '2026-06-01T09:00:00Z',
			'administrationId' => 'adm-1',
		];
		$valuation = ['id' => 'iv-9', 'status' => 'active', 'pendingCogs' => false];

		$result = $service->postCogs(move: $move, valuation: $valuation, cogsCents: 25000);

		self::assertTrue($result['posted']);
		$lines = array_values($os->setSchema('GLLine')->findAll());
		self::assertCount(2, $lines);
		$bySide = [];
		foreach ($lines as $line) {
			$bySide[$line['side']] = $line;
			self::assertSame('inventory', $line['subLedgerType']);
			self::assertSame(250.0, (float)$line['amount']);
		}

		self::assertSame('5100', $bySide['debit']['accountNumber']);
		self::assertSame('1300', $bySide['credit']['accountNumber']);
		// The spec names the move's UUID as the reference; the code references the driving valuation.
		self::assertSame('iv-9', $bySide['debit']['subLedgerRef']);

	}//end testIssueMovePostsCogsDebitAndInventoryCreditOfTheSameAmount()

	/**
	 * REQ-SPVP-008: a COGS posting reads nothing from the integration
	 * registry or pipelinq, so an unreachable master cannot halt it. The
	 * constructor takes only config, logger and the object service, and the
	 * posting succeeds from the move and the local valuation alone.
	 *
	 * @return void
	 */
	public function testPostingNeedsNoRegistryAndSucceedsFromLocalData(): void {
		$parameters = array_map(
			static fn (\ReflectionParameter $p): string => $p->getName(),
			(new \ReflectionClass(CogsPosterService::class))->getConstructor()->getParameters()
		);
		self::assertSame(['appConfig', 'logger', 'objectService'], $parameters);

		$os = new InMemoryObjectService();
		$service = $this->makeService(
			os: $os,
			config: ['register' => 'shillinq', 'cogs_account' => '5100', 'inventory_account' => '1300']
		);

		$result = $service->postCogs(
			move: [
				'id' => 'mv-9',
				'movementNumber' => 'SM-2026-0099',
				'itemId' => 'HP-200-B',
				'quantity' => 3.0,
				'movementType' => 'issue',
				'postedAt' => '2026-06-01T09:00:00Z',
				'administrationId' => 'adm-1',
			],
			valuation: ['id' => 'iv-9', 'productId' => 'HP-200-B', 'status' => 'active', 'pendingCogs' => false],
			cogsCents: 569700
		);

		self::assertTrue($result['posted']);
		self::assertSame(569700, $result['cogsCents']);
		$lines = $os->setSchema('GLLine')->findAll();
		self::assertCount(2, $lines);
		self::assertSame(5697.0, (float)$lines[0]['amount']);

	}//end testPostingNeedsNoRegistryAndSucceedsFromLocalData()

	/**
	 * REQ-INV-007 fail-soft: when accounts are not configured, no
	 * transaction is posted, a WARNING is logged, and the snapshot is
	 * set to status=adjusted + pendingCogs=true.
	 *
	 * @return void
	 */
	public function testMissingAccountsAdjustsValuationAndWarns(): void {
		$os = new InMemoryObjectService();
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())
			->method('warning')
			->with($this->stringContains('GL accounts not configured'), $this->anything());

		$service = $this->makeService(
			os: $os,
			config: ['register' => 'shillinq'],
			logger: $logger
		);

		$move = [
			'id' => 'mv-1',
			'movementNumber' => 'SM-2026-0010',
			'itemId' => 'HP-200-B',
			'quantity' => 5.0,
			'movementType' => 'issue',
			'sourceLocationId' => 'Magazijn Zuid',
			'postedAt' => '2026-06-01T09:00:00Z',
			'administrationId' => 'adm-1',
		];
		$valuation = [
			'id' => 'iv-1',
			'productId' => 'HP-200-B',
			'warehouse' => 'Magazijn Zuid',
			'status' => 'active',
			'pendingCogs' => false,
			'valuationMethod' => 'FIFO',
		];

		$result = $service->postCogs(move: $move, valuation: $valuation, cogsCents: 44500);

		self::assertFalse($result['posted']);
		self::assertSame('adjusted', $result['valuation']['status']);
		self::assertTrue($result['valuation']['pendingCogs']);

		// No GL rows posted.
		self::assertCount(0, $os->setSchema('GLTransaction')->findAll());
		self::assertCount(0, $os->setSchema('GLLine')->findAll());

	}//end testMissingAccountsAdjustsValuationAndWarns()

	/**
	 * Zero / negative COGS amount is a no-op (no GL posting).
	 *
	 * @return void
	 */
	public function testZeroCogsIsNoop(): void {
		$os = new InMemoryObjectService();
		$service = $this->makeService(
			os: $os,
			config: [
				'cogs_account' => '5100',
				'inventory_account' => '1300',
			]
		);

		$result = $service->postCogs(move: ['id' => 'mv-1'], valuation: ['id' => 'iv-1'], cogsCents: 0);
		self::assertFalse($result['posted']);
		self::assertCount(0, $os->setSchema('GLTransaction')->findAll());

	}//end testZeroCogsIsNoop()


	/**
	 * A move without a usable date posts on today, in this year's quarter and
	 * transaction-number year; the number falls back to the move id.
	 *
	 * @return void
	 */
	public function testUndatedAndUnparsableMovesPostInTheCurrentYear(): void {
		$year = date('Y');
		$quarter = sprintf('%s-Q%d', $year, (int)ceil((int)date('n') / 3));
		foreach ([['id' => 'mv-undated'], ['id' => 'mv-bogus', 'postedAt' => 'unknown']] as $extra) {
			$os = new InMemoryObjectService();
			$service = $this->makeService(os: $os, config: ['cogs_account' => '5100', 'inventory_account' => '1300']);
			$move = $extra + ['itemId' => 'HP-1', 'quantity' => 1.0, 'administrationId' => 'adm-1'];

			$result = $service->postCogs(move: $move, valuation: ['id' => 'iv-1'], cogsCents: 100);

			self::assertTrue($result['posted'], $extra['id']);
			$txn = $os->setSchema('GLTransaction')->findAll()[0];
			self::assertSame('COGS-' . $year . '-' . $extra['id'], $txn['transactionNumber'], $extra['id']);
			// An unparsable date has month 0, which clamps to the first quarter.
			$expectedPeriod = $quarter;
			if (isset($extra['postedAt']) === true) {
				$expectedPeriod = $year . '-Q1';
			}

			self::assertSame($expectedPeriod, $txn['periodId'], $extra['id']);
			if (isset($extra['postedAt']) === false) {
				self::assertSame(date('Y-m-d'), $txn['postingDate']);
			}
		}

	}//end testUndatedAndUnparsableMovesPostInTheCurrentYear()

	/**
	 * A saved row that does not serialise to an array reads as empty: the
	 * transaction is still posted, its lines carry no transaction id.
	 *
	 * @return void
	 */
	public function testASavedRowThatIsNotAnArrayReadsAsEmpty(): void {
		$saved   = [];
		$objects = $this->createStub(ObjectServiceInterface::class);
		$objects->method('setRegister')->willReturnSelf();
		$objects->method('setSchema')->willReturnSelf();
		$objects->method('saveObject')->willReturnCallback(
			static function (array $object) use (&$saved): NonArrayPayloadEntity {
				$saved[] = $object;
				return new NonArrayPayloadEntity(serialized: 'not an array', object: $object);
			}
		);
		$appConfig = $this->createStub(IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key, string $default = ''): string => (['cogs_account' => '5100', 'inventory_account' => '1300'][$key] ?? $default)
		);
		$service = new CogsPosterService(appConfig: $appConfig, logger: $this->createStub(LoggerInterface::class), objectService: $objects);

		$result = $service->postCogs(
			move: ['id' => 'mv-1', 'movementNumber' => 'SM-1', 'postedAt' => '2026-06-01T09:00:00Z', 'administrationId' => 'adm-1'],
			valuation: ['id' => 'iv-1', 'status' => 'active', 'pendingCogs' => false],
			cogsCents: 1000
		);

		self::assertTrue($result['posted']);
		self::assertSame([], $result['transaction']);
		self::assertGreaterThanOrEqual(3, count($saved));
		self::assertSame('', $saved[1]['transactionId']);
		self::assertSame('', $saved[2]['transactionId']);

	}//end testASavedRowThatIsNotAnArrayReadsAsEmpty()
}//end class
