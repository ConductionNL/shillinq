<?php

/**
 * Edge-case unit tests for NrvWriteDownService.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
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
 * @spec openspec/specs/inventory-accounting-correctness/spec.md
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Service;

use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\Shillinq\Service\GlAdjustmentPosting;
use OCA\Shillinq\Service\InventoryGlAdjustmentPoster;
use OCA\Shillinq\Service\NrvWriteDownService;
use OCA\Shillinq\Tests\Unit\Service\Support\DuckObjectServiceAdapter;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;
use OCA\Shillinq\Util\ObjectRows;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * Rounding, failed posts, blank account config and row normalisation.
 *
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 */
#[CoversClass(\OCA\Shillinq\Service\NrvWriteDownService::class)]
#[UsesClass(\OCA\Shillinq\Service\GlAdjustmentPosting::class)]
#[UsesClass(\OCA\Shillinq\Support\RegisterSlug::class)]
#[UsesClass(\OCA\Shillinq\Support\Cents::class)]
#[UsesClass(ObjectRows::class)]
final class NrvWriteDownServiceEdgeTest extends TestCase {

	/**
	 * Poster double.
	 *
	 * @var InventoryGlAdjustmentPoster&MockObject
	 */
	private InventoryGlAdjustmentPoster&MockObject $poster;

	/**
	 * Logger double.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface&MockObject $logger;

	/**
	 * Set up fixtures.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->poster = $this->createMock(InventoryGlAdjustmentPoster::class);
		$this->logger = $this->createMock(LoggerInterface::class);

	}//end setUp()

	/**
	 * Build the service.
	 *
	 * @param array<int,mixed> $rows Rows findAll() answers.
	 * @param string $configured What every account config key answers.
	 *
	 * @return NrvWriteDownService
	 */
	private function service(array $rows = [], string $configured = ''): NrvWriteDownService {
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key, string $default = ''): string => ($key === 'register' ? 'shillinq' : $configured)
		);

		$store = new class($rows) {
			/**
			 * Constructor.
			 *
			 * @param array<int,mixed> $rows Rows.
			 */
			public function __construct(private array $rows) {
			}//end __construct()

			/**
			 * Rows.
			 *
			 * @param array<string,mixed> $config Query config.
			 *
			 * @return array<int,mixed>
			 */
			public function findAll(array $config = []): array {
				return $this->rows;
			}//end findAll()
		};

		return new NrvWriteDownService(
			appConfig: $appConfig,
			poster: $this->poster,
			logger: $this->logger,
			objectService: new DuckObjectServiceAdapter($store),
		);

	}//end service()

	/**
	 * A write-down under half a cent is not posted.
	 *
	 * @return void
	 */
	public function testWriteDownRoundingToZeroIsNotPosted(): void {
		$this->poster->expects($this->never())->method('postAdjustment');

		$result = $this->service()->writeDown(['unitCost' => 10.0, 'quantity' => 1.0], 9.999, '2026-Q4');

		self::assertFalse($result['posted']);
		self::assertSame(0, $result['writeDownCents']);
		self::assertSame('write-down rounds to zero — nothing to post', $result['message']);

	}//end testWriteDownRoundingToZeroIsNotPosted()

	/**
	 * A failed post is logged and reported; blank account config falls back
	 * to the defaults and the posting date is cut to its day part.
	 *
	 * @return void
	 */
	public function testFailedPostIsReportedWithDefaultAccounts(): void {
		$captured = null;
		$this->poster->expects($this->once())->method('postAdjustment')->willReturnCallback(
			static function (GlAdjustmentPosting $posting) use (&$captured): array {
				$captured = $posting;
				return ['posted' => false, 'message' => 'period closed'];
			}
		);
		$this->logger->expects($this->once())->method('warning')->with(
			'NrvWriteDownService: write-down computed but GL post did not succeed',
			['productId' => 'P1', 'writeDownCents' => 500, 'reason' => 'period closed']
		);

		$valuation = ['productId' => 'P1', 'unitCost' => 10.0, 'quantity' => 5.0, 'administrationId' => 'adm-1'];
		$result = $this->service(configured: '  ')->writeDown($valuation, 9.0, '2026-Q4', '2026-12-31T23:59:59Z');

		self::assertSame(
			[
				'posted' => false,
				'writeDownCents' => 500,
				'posting' => ['posted' => false, 'message' => 'period closed'],
				'valuation' => $valuation,
				'message' => 'write-down computed but GL post failed: period closed',
			],
			$result
		);
		self::assertSame('7050', $captured->debitAccount);
		self::assertSame('1300', $captured->creditAccount);
		self::assertSame('2026-12-31', $captured->postingDate);
		self::assertSame('2026-Q4', $captured->periodId);
		self::assertSame('NRV write-down — P1 — EUR 5,00 (to NRV 9,0000/unit)', $captured->description);

	}//end testFailedPostIsReportedWithDefaultAccounts()

	/**
	 * Entity rows are normalised; a product without an NRV is skipped.
	 *
	 * @return void
	 */
	public function testRunNormalisesEntityRowsAndSkipsUnpricedProducts(): void {
		$serialised = new class {
			/**
			 * Payload.
			 *
			 * @return array<string,mixed>
			 */
			public function jsonSerialize(): array {
				return ['productId' => 'P1', 'unitCost' => 5.0, 'quantity' => 1.0];
			}//end jsonSerialize()
		};
		$scalarSerialised = new class {
			/**
			 * A non-array payload.
			 *
			 * @return string
			 */
			public function jsonSerialize(): string {
				return 'opaque';
			}//end jsonSerialize()
		};
		$legacy = new class {
			/**
			 * Legacy entity payload.
			 *
			 * @return array<string,mixed>
			 */
			public function getObject(): array {
				return ['productId' => 'P2', 'unitCost' => 5.0, 'quantity' => 1.0];
			}//end getObject()
		};
		$legacyScalar = new class {
			/**
			 * A non-array legacy payload.
			 *
			 * @return null
			 */
			public function getObject(): mixed {
				return null;
			}//end getObject()
		};

		$this->poster->expects($this->never())->method('postAdjustment');

		$result = $this->service([$serialised, $scalarSerialised, $legacy, $legacyScalar])
			->runForAdministration('adm-1', '2026-Q4', ['P1' => 6.0, 'P3' => 1.0]);

		self::assertSame(0, $result['writeDownCount']);
		self::assertCount(1, $result['results']);
		self::assertSame('P1', $result['results'][0]['valuation']['productId']);

	}//end testRunNormalisesEntityRowsAndSkipsUnpricedProducts()

	/**
	 * A row of an unsupported type is refused.
	 *
	 * @return void
	 */
	public function testUnsupportedRowTypeThrows(): void {
		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('NrvWriteDownService: unsupported row type from ObjectService');

		$this->service([42])->runForAdministration('adm-1', '2026-Q4', []);

	}//end testUnsupportedRowTypeThrows()
}//end class
