<?php

/**
 * Tail coverage for StockLedgerService's move de-duplication.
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

// phpcs:disable CustomSniffs.Functions.NamedParameters

namespace OCA\Shillinq\Tests\Unit\Service;

use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\Shillinq\Service\StockLedgerService;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * A non-record entry in a findAll() page is skipped; the record moves on
 * either side of the location still net into the on-hand quantity.
 */
#[CoversClass(\OCA\Shillinq\Service\StockLedgerService::class)]
#[UsesClass(\OCA\Shillinq\Service\StockLocationKey::class)]
#[UsesClass(\OCA\Shillinq\Support\RegisterSlug::class)]
#[UsesClass(\OCA\Shillinq\Support\Cents::class)]
final class StockLedgerServiceCoverageTailTest extends TestCase {

	/**
	 * Junk rows are ignored when computing the on-hand quantity.
	 *
	 * @return void
	 */
	public function testANonRecordMoveIsSkipped(): void {
		$objects = $this->createMock(ObjectServiceInterface::class);
		$objects->method('setRegister')->willReturnSelf();
		$objects->method('setSchema')->willReturnSelf();
		$objects->expects(self::exactly(2))->method('findAll')->willReturnCallback(
			static function (array $config): array {
				if (isset($config['filters']['sourceLocationId']) === true) {
					return ['junk', 42, ['id' => 'm-1', 'quantity' => 3, 'sourceLocationId' => 'loc-A', 'destinationLocationId' => 'loc-B']];
				}

				return [['id' => 'm-2', 'quantity' => 5, 'sourceLocationId' => 'loc-C', 'destinationLocationId' => 'loc-A'], null];
			}
		);
		$config = $this->createMock(IAppConfig::class);
		$config->method('getValueString')->willReturn('shillinq');
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects(self::never())->method('error');

		$ledger = new StockLedgerService($config, $logger, $objects);

		self::assertSame(12.0, $ledger->quantityForLocation('adm-1', 'loc-A', 'SKU-1', 10.0));
	}//end testANonRecordMoveIsSkipped()
}//end class
