<?php

/**
 * Coverage-tail tests for RealisedFxSettlementService: a rate lookup whose
 * store answers something other than a list.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Service\Treasury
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

namespace OCA\Shillinq\Tests\Unit\Service\Treasury;

use OCA\Shillinq\Service\Treasury\RealisedFxSettlementService;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * A duck-typed ObjectService whose findAll() answers null yields no rate
 * rows, so nothing is posted and no lookup failure is logged.
 */
#[CoversClass(\OCA\Shillinq\Service\Treasury\RealisedFxSettlementService::class)]
#[UsesClass(\OCA\Shillinq\Service\Treasury\RealisedFxSettlementRun::class)]
#[UsesClass(\OCA\Shillinq\Support\RegisterSlug::class)]
#[UsesClass(\OCA\Shillinq\Support\Cents::class)]
#[UsesClass(\OCA\Shillinq\Util\ObjectIdentifier::class)]
final class RealisedFxSettlementServiceCoverageTailTest extends TestCase {

	/**
	 * A non-list rate answer is treated as no rate rows.
	 *
	 * @return void
	 */
	public function testANonListRateAnswerMeansNoRate(): void {
		$store = new class {
			/**
			 * The filters findAll() was asked for.
			 *
			 * @var list<array<string,mixed>>
			 */
			public array $queries = [];

			/**
			 * Scope to a register.
			 *
			 * @param mixed $register The register.
			 *
			 * @return self
			 */
			public function setRegister(mixed $register): self {
				return $this;
			}

			/**
			 * Scope to a schema.
			 *
			 * @param mixed $schema The schema.
			 *
			 * @return self
			 */
			public function setSchema(mixed $schema): self {
				return $this;
			}

			/**
			 * Answer null instead of a list.
			 *
			 * @param array<string,mixed> $config The query.
			 *
			 * @return mixed
			 */
			public function findAll(array $config = []): mixed {
				$this->queries[] = $config;
				return null;
			}

			/**
			 * Saving must not happen.
			 *
			 * @param mixed ...$args Ignored.
			 *
			 * @return never
			 */
			public function saveObject(mixed ...$args): never {
				throw new \LogicException('nothing may be saved');
			}
		};

		$container = $this->createStub(ContainerInterface::class);
		$container->method('get')->willReturn($store);
		$config = $this->createStub(IAppConfig::class);
		$config->method('getValueString')->willReturnArgument(2);
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects(self::never())->method('warning');
		$logger->expects(self::never())->method('error');

		$service = new RealisedFxSettlementService($container, $config, $logger);
		$report  = $service->postRealisedFxOnSettlement(
			invoice: [
				'id'            => 'arinv-1',
				'invoiceNumber' => 'AR-1',
				'currency'      => 'USD',
				'grossAmount'   => 1000.0,
				'invoiceDate'   => '2026-01-10',
				'fxRate'        => 0.90,
			],
			settlementDate: '2026-04-15'
		);

		self::assertFalse($report['posted']);
		self::assertSame('no-rate', $report['reason']);
		self::assertNull($report['paymentRate']);
		self::assertCount(1, $store->queries);
		self::assertSame(['transactionCurrency' => 'USD', 'baseCurrency' => 'EUR'], $store->queries[0]['filters']);

	}//end testANonListRateAnswerMeansNoRate()
}//end class
