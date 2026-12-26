<?php

/**
 * The reinvestment reserve account per administration's chart.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Service\Asset
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/ledger-booking-types/tasks.md#task-8
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Service\Asset;

use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\Shillinq\Service\Asset\AssetRecords;
use OCA\Shillinq\Service\Asset\ReinvestmentReserves;
use OCA\Shillinq\Service\Ledger\ChartRoleAccounts;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * A shipped chart carries the reinvestment reserve and each administration books on its own (task 8.6c3).
 *
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 */
#[CoversClass(ReinvestmentReserves::class)]
#[UsesClass(\OCA\Shillinq\Service\Ledger\ChartRoleAccounts::class)]
#[UsesClass(\OCA\Shillinq\Service\Ledger\Booking\BookingConfiguration::class)]
#[UsesClass(\OCA\Shillinq\Support\RegisterSlug::class)]
final class ReinvestmentReserveAccountTest extends TestCase {

	/**
	 * The reserves service over the shipped seeds, one administration per seed.
	 *
	 * @param string $configured The configured reserve account, '' for none.
	 * @param bool   $withChart  Whether the chart role resolver is injected.
	 *
	 * @return ReinvestmentReserves
	 */
	private function reserves(string $configured = '', bool $withChart = true): ReinvestmentReserves {
		$config = $this->createMock(IAppConfig::class);
		$values = [ReinvestmentReserves::CFG_RESERVE_ACCOUNT => $configured];
		$config->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key, string $default = ''): string => ($values[$key] ?? $default)
		);

		$accounts = $this->createMock(ObjectServiceInterface::class);
		$accounts->method('setRegister')->willReturnSelf();
		$accounts->method('setSchema')->willReturnSelf();
		$accounts->method('findAll')->willReturnCallback(
			static function (array $query): array {
				$seed = ['mkb-1' => 'rgs-3.5-mkb', 'zzp-1' => 'rgs-3.5-zzp', 'gem-1' => 'rgs-bbv'][$query['filters']['administrationId']];
				$data = json_decode((string) file_get_contents(__DIR__ . '/../../../../lib/Settings/seeds/' . $seed . '.json'), true);
				return $data['accounts'];
			}
		);

		$roles = null;
		if ($withChart === true) {
			$roles = new ChartRoleAccounts(objectService: $accounts, appConfig: $config);
		}

		return new ReinvestmentReserves(records: $this->createMock(AssetRecords::class), appConfig: $config, roleAccounts: $roles);
	}//end reserves()

	/**
	 * The MKB and ZZP charts carry a reinvestment reserve account, each its own.
	 *
	 * @return void
	 */
	public function testShippedChartsCarryTheReserve(): void {
		$reserves = $this->reserves();

		self::assertSame('3150', $reserves->reserveAccount(administrationId: 'mkb-1'));
		self::assertSame('3040', $reserves->reserveAccount(administrationId: 'zzp-1'));
	}//end testShippedChartsCarryTheReserve()

	/**
	 * A configured reserve account wins over the chart.
	 *
	 * @return void
	 */
	public function testTheConfiguredAccountWins(): void {
		self::assertSame('0650', $this->reserves(configured: '0650')->reserveAccount(administrationId: 'zzp-1'));
	}//end testTheConfiguredAccountWins()

	/**
	 * A public-sector chart without a reserve account is refused by name.
	 *
	 * @return void
	 */
	public function testAChartWithoutAReserveIsRefused(): void {
		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessageMatches('/gem-1.*"reinvestment-reserve"/');
		$this->reserves()->reserveAccount(administrationId: 'gem-1');
	}//end testAChartWithoutAReserveIsRefused()

	/**
	 * Without the chart resolver, or without an administration, the default stays.
	 *
	 * @return void
	 */
	public function testWithoutAChartTheDefaultStays(): void {
		self::assertSame(ReinvestmentReserves::DEFAULT_RESERVE_ACCOUNT, $this->reserves(withChart: false)->reserveAccount(administrationId: 'zzp-1'));
		self::assertSame(ReinvestmentReserves::DEFAULT_RESERVE_ACCOUNT, $this->reserves()->reserveAccount());
	}//end testWithoutAChartTheDefaultStays()
}//end class
