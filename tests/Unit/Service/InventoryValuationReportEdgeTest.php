<?php

/**
 * Edge-case tests for InventoryValuationReportService: entity rows, a failed
 * method lookup, an emptied position and a zero-length turnover window.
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
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Service;

use OCA\Shillinq\Service\InventoryValuationReportService;
use OCA\Shillinq\Tests\Unit\Service\Support\DuckObjectServiceAdapter;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use OCA\Shillinq\Util\ObjectRows;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * Pins the row normalisation and fallbacks of InventoryValuationReportService.
 */
#[CoversClass(\OCA\Shillinq\Service\InventoryValuationReportService::class)]
#[UsesClass(\OCA\Shillinq\Service\StockLocation::class)]
#[UsesClass(\OCA\Shillinq\Service\StockLocationKey::class)]
#[UsesClass(\OCA\Shillinq\Service\StockMoveReplay::class)]
#[UsesClass(\OCA\Shillinq\Service\StockWindow::class)]
#[UsesClass(\OCA\Shillinq\Support\RegisterSlug::class)]
#[UsesClass(\OCA\Shillinq\Support\Cents::class)]
// phpcs:disable CustomSniffs.Functions.NamedParameters
#[UsesClass(ObjectRows::class)]
final class InventoryValuationReportEdgeTest extends TestCase {

	/**
	 * Logger mock.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface&MockObject $logger;

	/**
	 * Build the service over a duck store answering fixed rows per schema.
	 *
	 * @param array<int,mixed>  $moves           The StockMove rows (any shape).
	 * @param array<int,mixed>|null $valuations  The InventoryValuation rows, or null to throw.
	 *
	 * @return InventoryValuationReportService
	 */
	private function service(array $moves, ?array $valuations = []): InventoryValuationReportService {
		$store = new class($moves, $valuations) {

			/**
			 * Current schema.
			 *
			 * @var string
			 */
			private string $schema = '';

			/**
			 * Constructor.
			 *
			 * @param array<int,mixed>      $moves      Moves.
			 * @param array<int,mixed>|null $valuations Valuations, or null to throw.
			 */
			public function __construct(private array $moves, private ?array $valuations) {
			}//end __construct()

			/**
			 * Set register.
			 *
			 * @param string $register Register.
			 *
			 * @return static
			 */
			public function setRegister(string $register): static {
				return $this;
			}//end setRegister()

			/**
			 * Set schema.
			 *
			 * @param string $schema Schema.
			 *
			 * @return static
			 */
			public function setSchema(string $schema): static {
				$this->schema = $schema;
				return $this;
			}//end setSchema()

			/**
			 * Rows per schema; array rows are filtered on equality, others pass.
			 *
			 * @param array<string,mixed> $params Params.
			 *
			 * @return array<int,mixed>
			 */
			public function findAll(array $params = []): array {
				if ($this->schema === 'InventoryValuation') {
					if ($this->valuations === null) {
						throw new \RuntimeException('valuation schema missing');
					}

					return $this->valuations;
				}

				$filters = ($params['filters'] ?? []);
				return array_values(
					array_filter(
						$this->moves,
						static function (mixed $row) use ($filters): bool {
							if (is_array($row) === false) {
								return true;
							}

							foreach ($filters as $key => $value) {
								if (is_scalar($value) === true && ($row[$key] ?? null) !== $value) {
									return false;
								}
							}

							return true;
						}
					)
				);
			}//end findAll()
		};

		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturn('shillinq');
		$this->logger = $this->createMock(LoggerInterface::class);

		return new InventoryValuationReportService(
			appConfig: $appConfig,
			logger: $this->logger,
			objectService: new DuckObjectServiceAdapter($store),
		);

	}//end service()

	/**
	 * A receipt move.
	 *
	 * @param string $id       Move id.
	 * @param float  $quantity Quantity.
	 * @param float  $unitCost Unit cost.
	 *
	 * @return array<string,mixed>
	 */
	private static function receipt(string $id, float $quantity, float $unitCost): array {
		return [
			'id' => $id, 'itemId' => 'GT-10', 'movementType' => 'receipt', 'destinationLocationId' => 'WH-A',
			'quantity' => $quantity, 'unitCost' => $unitCost, 'lifecycleState' => 'posted',
			'postedAt' => '2026-04-01T09:00:00Z', 'administrationId' => 'adm-1',
		];

	}//end receipt()

	/**
	 * Entity rows are read through jsonSerialize() or getObject(); scalars,
	 * bare objects and non-array payloads are empty rows. A failed method
	 * lookup is logged and values FIFO.
	 *
	 * @return void
	 */
	public function testEntityRowsAndFailedMethodLookup(): void {
		$serialisable = new class(self::receipt('mv-1', 10.0, 5.0)) {

			/**
			 * Constructor.
			 *
			 * @param array<string,mixed> $data Row.
			 */
			public function __construct(private array $data) {
			}//end __construct()

			/**
			 * The row.
			 *
			 * @return array<string,mixed>
			 */
			public function jsonSerialize(): array {
				return $this->data;
			}//end jsonSerialize()
		};
		$legacy = new class(self::receipt('mv-2', 2.0, 7.5)) {

			/**
			 * Constructor.
			 *
			 * @param array<string,mixed> $data Row.
			 */
			public function __construct(private array $data) {
			}//end __construct()

			/**
			 * The row.
			 *
			 * @return array<string,mixed>
			 */
			public function getObject(): array {
				return $this->data;
			}//end getObject()
		};
		$broken = new class {

			/**
			 * A non-array payload.
			 *
			 * @return string
			 */
			public function jsonSerialize(): string {
				return 'nope';
			}//end jsonSerialize()
		};

		$service = $this->service([$serialisable, $legacy, 'junk', new \stdClass(), $broken], null);
		$this->logger->expects(self::atLeastOnce())->method('warning')->with(
			'InventoryValuationReportService: methodFor lookup failed — defaulting to FIFO',
			['sku' => 'GT-10', 'exception' => 'valuation schema missing']
		);

		$result = $service->valuationAsOf('adm-1', '2026-12-31', 'GT-10', 'WH-A');

		self::assertSame(65.0, $result['totalValue']);
		self::assertSame(12.0, $result['totalQuantity']);
		self::assertCount(1, $result['lines']);

	}//end testEntityRowsAndFailedMethodLookup()

	/**
	 * A position whose stock was fully issued is left out of the valuation.
	 *
	 * @return void
	 */
	public function testEmptiedPositionIsOmitted(): void {
		$issue = [
			'id' => 'mv-2', 'itemId' => 'GT-10', 'movementType' => 'issue', 'sourceLocationId' => 'WH-A',
			'quantity' => 10.0, 'lifecycleState' => 'posted', 'postedAt' => '2026-04-02T09:00:00Z', 'administrationId' => 'adm-1',
		];
		$service = $this->service([self::receipt('mv-1', 10.0, 5.0), $issue]);

		$result = $service->valuationAsOf('adm-1', '2026-12-31', 'GT-10', 'WH-A');

		self::assertSame(['totalValue' => 0.0, 'totalQuantity' => 0.0, 'lines' => []], array_diff_key($result, ['asOfDate' => 1]));

	}//end testEmptiedPositionIsOmitted()

	/**
	 * A window that ends where it starts counts as one day, and without COGS
	 * the days on hand stay zero.
	 *
	 * @return void
	 */
	public function testZeroLengthTurnoverWindow(): void {
		$service = $this->service([self::receipt('mv-1', 10.0, 5.0)]);

		$result = $service->turnover('adm-1', ['from' => '2026-04-20', 'to' => '2026-04-20'], 'GT-10', 'WH-A');

		self::assertSame(50.0, $result['averageInventoryValue']);
		self::assertSame(0.0, $result['cogs']);
		self::assertSame(0.0, $result['turnoverRatio']);
		self::assertSame(0.0, $result['daysOnHand']);

	}//end testZeroLengthTurnoverWindow()
}//end class
