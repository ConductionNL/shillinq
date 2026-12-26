<?php

/**
 * Unit tests for ChartRoleAccounts.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Service\Ledger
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

namespace OCA\Shillinq\Tests\Unit\Service\Ledger;

use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\Shillinq\Service\Ledger\ChartRoleAccounts;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * Role accounts per administration and per shipped chart (task 8.6c3).
 *
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 */
#[CoversClass(ChartRoleAccounts::class)]
final class ChartRoleAccountsTest extends TestCase {

	/**
	 * The administrations the account read was asked for.
	 *
	 * @var list<string>
	 */
	private array $reads = [];

	/**
	 * A resolver over Account rows keyed by administration.
	 *
	 * @param array<string, list<array<string,mixed>>> $accountsByAdministration The Account rows per administration.
	 * @param array<string, string>                    $config                   App-config values by key.
	 *
	 * @return ChartRoleAccounts
	 */
	private function resolver(array $accountsByAdministration, array $config = []): ChartRoleAccounts {
		$service = $this->createMock(ObjectServiceInterface::class);
		$service->method('setRegister')->willReturnSelf();
		$service->method('setSchema')->willReturnSelf();
		$service->method('findAll')->willReturnCallback(
			function (array $config) use ($accountsByAdministration): array {
				$administration = (string) ($config['filters']['administrationId'] ?? '');
				$this->reads[]  = $administration;
				return ($accountsByAdministration[$administration] ?? []);
			}
		);

		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key, string $default = ''): string => ($config[$key] ?? $default)
		);

		return new ChartRoleAccounts(objectService: $service, appConfig: $appConfig);
	}//end resolver()

	/**
	 * The accounts of a shipped chart seed, as an administration holds them after seeding.
	 *
	 * @param string $seed The seed file name without extension.
	 *
	 * @return list<array<string,mixed>>
	 */
	private static function seeded(string $seed): array {
		$data = json_decode((string) file_get_contents(__DIR__ . '/../../../../lib/Settings/seeds/' . $seed . '.json'), true);

		return $data['accounts'];
	}//end seeded()

	/**
	 * A ZZP administration books input VAT on its own 1210, not the MKB 1230.
	 *
	 * @return void
	 */
	public function testZzpAdministrationBooksInputVatOnItsOwnAccount(): void {
		$resolver = $this->resolver(['zzp-1' => self::seeded(seed: 'rgs-3.5-zzp')]);

		self::assertSame('1210', $resolver->accountFor(role: 'input-vat', administrationId: 'zzp-1', default: '1230'));
		self::assertSame('2210', $resolver->accountFor(role: 'advances', administrationId: 'zzp-1', default: '2310'));
	}//end testZzpAdministrationBooksInputVatOnItsOwnAccount()

	/**
	 * An MKB and a ZZP administration in one installation each get their own chart's accounts.
	 *
	 * @return void
	 */
	public function testTwoAdministrationsWithDifferentChartsShareOneInstallation(): void {
		$resolver = $this->resolver(
			[
				'mkb-1' => self::seeded(seed: 'rgs-3.5-mkb'),
				'zzp-1' => self::seeded(seed: 'rgs-3.5-zzp'),
			]
		);

		self::assertSame('1230', $resolver->accountFor(role: 'input-vat', administrationId: 'mkb-1', default: '1230'));
		self::assertSame('1210', $resolver->accountFor(role: 'input-vat', administrationId: 'zzp-1', default: '1230'));
		self::assertSame('2310', $resolver->accountFor(role: 'advances', administrationId: 'mkb-1', default: '2310'));
		self::assertSame('2210', $resolver->accountFor(role: 'advances', administrationId: 'zzp-1', default: '2310'));
		self::assertSame('1100', $resolver->accountFor(role: 'receivables', administrationId: 'zzp-1', default: '1100'));
		self::assertSame('2000', $resolver->accountFor(role: 'payables', administrationId: 'mkb-1', default: '2000'));
	}//end testTwoAdministrationsWithDifferentChartsShareOneInstallation()

	/**
	 * A role the administration's chart has no account for is refused, naming role and administration.
	 *
	 * @return void
	 */
	public function testRoleWithoutAccountIsRefusedNamingRoleAndAdministration(): void {
		$resolver = $this->resolver(['gem-1' => self::seeded(seed: 'rgs-bbv')]);

		self::assertSame('5100', $resolver->accountFor(role: 'payables', administrationId: 'gem-1', default: '2000'));

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessageMatches('/gem-1.*"advances"/');
		$resolver->accountFor(role: 'advances', administrationId: 'gem-1', default: '2310');
	}//end testRoleWithoutAccountIsRefusedNamingRoleAndAdministration()

	/**
	 * An administration seeded before role marks keeps the MKB default.
	 *
	 * @return void
	 */
	public function testUnmarkedChartKeepsTheDefault(): void {
		$resolver = $this->resolver(['old-1' => [['accountNumber' => '1230', 'name' => 'BTW-vordering']]]);

		self::assertSame('1230', $resolver->accountFor(role: 'input-vat', administrationId: 'old-1', default: '1230'));
	}//end testUnmarkedChartKeepsTheDefault()

	/**
	 * Without an administration nothing is read and the default applies.
	 *
	 * @return void
	 */
	public function testNoAdministrationUsesTheDefaultWithoutReading(): void {
		$resolver = $this->resolver([]);

		self::assertSame('8000', $resolver->accountFor(role: 'revenue', administrationId: '', default: '8000'));
		self::assertSame([], $this->reads);
	}//end testNoAdministrationUsesTheDefaultWithoutReading()

	/**
	 * The accounts of an administration are read once, however many roles are asked.
	 *
	 * @return void
	 */
	public function testAccountsAreReadOncePerAdministration(): void {
		$resolver = $this->resolver(['mkb-1' => self::seeded(seed: 'rgs-3.5-mkb')]);

		foreach (ChartRoleAccounts::ROLES as $role) {
			$resolver->accountFor(role: $role, administrationId: 'mkb-1', default: 'x');
		}

		self::assertSame(['mkb-1'], $this->reads);
	}//end testAccountsAreReadOncePerAdministration()

	/**
	 * Every shipped MKB and ZZP chart marks every role on an account it carries.
	 *
	 * @return void
	 */
	public function testShippedChartsMarkEveryRole(): void {
		foreach (['rgs-3.5-mkb', 'rgs-3.5-zzp'] as $seed) {
			$marks = ChartRoleAccounts::marksOf(accounts: self::seeded(seed: $seed));
			self::assertSame([], array_values(array_diff(ChartRoleAccounts::ROLES, array_keys($marks))), $seed);
		}
	}//end testShippedChartsMarkEveryRole()

	/**
	 * Two accounts marked with one role resolve to the lowest number, whatever their order.
	 *
	 * @return void
	 */
	public function testDoubleMarkResolvesToTheLowestNumber(): void {
		$marks = ChartRoleAccounts::marksOf(
			accounts: [
				['accountNumber' => '1240', 'postingRole' => 'input-vat'],
				['accountNumber' => '1230', 'postingRole' => 'input-vat'],
				['accountNumber' => '', 'postingRole' => 'revenue'],
			]
		);

		self::assertSame(['input-vat' => '1230'], $marks);
	}//end testDoubleMarkResolvesToTheLowestNumber()
	/**
	 * A configured account overrides the chart without reading the administration.
	 *
	 * @return void
	 */
	public function testTheConfiguredAccountOverridesTheChart(): void {
		$resolver = $this->resolver(['zzp-1' => self::seeded(seed: 'rgs-3.5-zzp')], ['ledger_input_vat_account' => '1290']);

		$vat = $resolver->roleAccount(configKey: 'ledger_input_vat_account', role: 'input-vat', administrationId: 'zzp-1', default: '1230');
		self::assertSame('1290', $vat);
		self::assertSame([], $this->reads);
		$advances = $resolver->roleAccount(configKey: 'ledger_advances_account', role: 'advances', administrationId: 'zzp-1', default: '2310');
		self::assertSame('2210', $advances);
	}//end testTheConfiguredAccountOverridesTheChart()

}//end class
