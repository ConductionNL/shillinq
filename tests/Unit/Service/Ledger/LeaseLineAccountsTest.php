<?php

/**
 * Unit tests for LeaseLineAccounts.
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
 * @spec openspec/specs/bookkeeping-ifrs-rj-dual-gaap/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Service\Ledger;

use InvalidArgumentException;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\Shillinq\Service\Ledger\ChartRoleAccounts;
use OCA\Shillinq\Service\Ledger\ChartRoleMissingException;
use OCA\Shillinq\Service\Ledger\LeaseLineAccounts;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * Lease journal lines resolve to the chart's ledger accounts (shillinq#4864).
 *
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 */
#[CoversClass(LeaseLineAccounts::class)]
#[UsesClass(ChartRoleAccounts::class)]
#[UsesClass(\OCA\Shillinq\Service\Ledger\Booking\BookingConfiguration::class)]
#[UsesClass(\OCA\Shillinq\Support\RegisterSlug::class)]
final class LeaseLineAccountsTest extends TestCase {

	/**
	 * A resolver over Account rows keyed by administration.
	 *
	 * @param array<string, list<array<string,mixed>>> $accountsByAdministration The Account rows per administration.
	 * @param array<string, string>                    $config                   App-config values by key.
	 *
	 * @return LeaseLineAccounts
	 */
	private function resolver(array $accountsByAdministration, array $config = []): LeaseLineAccounts {
		$service = $this->createStub(ObjectServiceInterface::class);
		$service->method('setRegister')->willReturnSelf();
		$service->method('setSchema')->willReturnSelf();
		$service->method('findAll')->willReturnCallback(
			static fn (array $query): array => ($accountsByAdministration[(string) ($query['filters']['administrationId'] ?? '')] ?? [])
		);

		$appConfig = $this->createStub(IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key, string $default = ''): string => ($config[$key] ?? $default)
		);

		return new LeaseLineAccounts(roleAccounts: new ChartRoleAccounts(objectService: $service, appConfig: $appConfig));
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
	 * A lease line names the account the chart marks for its role.
	 *
	 * @return void
	 */
	public function testALeaseLineResolvesToTheChartsAccount(): void {
		$resolver = $this->resolver(
			[
				'adm-1' => [
					['accountNumber' => '1100', 'postingRole' => 'receivables'],
					['accountNumber' => '0990', 'postingRole' => 'lease-liability-noncurrent'],
				],
			]
		);

		$line = ['side' => 'credit', 'amount' => '1000.00', 'leaseAccountSubtype' => 'lease-liability-noncurrent'];

		self::assertSame('0990', $resolver->accountForLine(line: $line, administrationId: 'adm-1'));
	}//end testALeaseLineResolvesToTheChartsAccount()

	/**
	 * Without any role mark the RGS 3.5 MKB default applies.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/bookkeeping-ifrs-rj-dual-gaap/spec.md#scenario-without-a-mapping-the-mkb-default-applies
	 */
	public function testWithoutAMappingTheMkbDefaultApplies(): void {
		$resolver = $this->resolver(['adm-2' => [['accountNumber' => '1000']]]);

		self::assertSame(
			ChartRoleAccounts::DEFAULTS['rou-vehicles'],
			$resolver->accountForSubtype(subtype: 'rou-vehicles', administrationId: 'adm-2')
		);
		self::assertSame('1570', $resolver->accountForSubtype(subtype: 'rou-vehicles', administrationId: ''));
	}//end testWithoutAMappingTheMkbDefaultApplies()

	/**
	 * The transition's catch-up line names the opening retained-earnings account of the chart.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/bookkeeping-ifrs-rj-dual-gaap/spec.md#scenario-opening-retained-earnings-has-a-role
	 */
	public function testOpeningRetainedEarningsHasARole(): void {
		$resolver = $this->resolver(
			[
				'mkb-1' => self::seeded(seed: 'rgs-3.5-mkb'),
				'zzp-1' => self::seeded(seed: 'rgs-3.5-zzp'),
			]
		);

		$line = ['side' => 'credit', 'amount' => '250.00', 'subtype' => LeaseLineAccounts::OPENING_RETAINED_EARNINGS];

		self::assertSame('3210', $resolver->accountForLine(line: $line, administrationId: 'mkb-1'));
		self::assertSame('3010', $resolver->accountForLine(line: $line, administrationId: 'zzp-1'));
	}//end testOpeningRetainedEarningsHasARole()

	/**
	 * Every subtype the lease services write resolves on both shipped charts, so a seeded administration is never refused.
	 *
	 * @return void
	 */
	public function testEverySubtypeResolvesOnTheShippedCharts(): void {
		$resolver = $this->resolver(
			[
				'mkb-1' => self::seeded(seed: 'rgs-3.5-mkb'),
				'zzp-1' => self::seeded(seed: 'rgs-3.5-zzp'),
			]
		);

		$expected = [
			'rou-vehicles' => '1570',
			'rou-real-estate' => '1571',
			'rou-IT' => '1572',
			'rou-other' => '1573',
			'lease-liability-noncurrent' => '2440',
			'lease-restoration-obligation' => '2540',
			'lease-modification-gain-loss' => '4950',
		];
		foreach ($expected as $subtype => $account) {
			self::assertSame($account, $resolver->accountForSubtype(subtype: $subtype, administrationId: 'mkb-1'), $subtype . ' on MKB');
			self::assertSame($account, $resolver->accountForSubtype(subtype: $subtype, administrationId: 'zzp-1'), $subtype . ' on ZZP');
		}

		self::assertSame('2340', $resolver->accountForSubtype(subtype: 'lease-liability-current', administrationId: 'mkb-1'));
		self::assertSame('2240', $resolver->accountForSubtype(subtype: 'lease-liability-current', administrationId: 'zzp-1'));
	}//end testEverySubtypeResolvesOnTheShippedCharts()

	/**
	 * A reassessment's generic RoU line posts to the lease's own right-of-use account.
	 *
	 * @return void
	 */
	public function testAGenericRouLinePostsToTheLeasesOwnRouAccount(): void {
		$resolver = $this->resolver(['mkb-1' => self::seeded(seed: 'rgs-3.5-mkb')]);
		$line     = ['side' => 'debit', 'amount' => '80.00', 'leaseAccountSubtype' => LeaseLineAccounts::GENERIC_ROU_SUBTYPE];

		self::assertSame('1571', $resolver->accountForLine(line: $line + ['rouSubtype' => 'rou-real-estate'], administrationId: 'mkb-1'));
		self::assertSame('1570', $resolver->accountForLine(line: $line + ['rouSubtype' => 'rou-vehicles'], administrationId: 'mkb-1'));
	}//end testAGenericRouLinePostsToTheLeasesOwnRouAccount()

	/**
	 * A generic RoU line that names no right-of-use subtype is refused, not posted to
	 * the other-assets account: a vehicle lease's adjustment would land beside its asset.
	 *
	 * @return void
	 */
	public function testAGenericRouLineWithoutItsRouSubtypeIsRefused(): void {
		$this->expectException(InvalidArgumentException::class);
		$line = ['side' => 'debit', 'amount' => '80.00', 'leaseAccountSubtype' => LeaseLineAccounts::GENERIC_ROU_SUBTYPE];
		$this->resolver(['mkb-1' => self::seeded(seed: 'rgs-3.5-mkb')])->accountForLine(line: $line, administrationId: 'mkb-1');
	}//end testAGenericRouLineWithoutItsRouSubtypeIsRefused()

	/**
	 * An installation-wide override wins over the chart.
	 *
	 * @return void
	 */
	public function testAConfiguredAccountOverridesTheChart(): void {
		$resolver = $this->resolver(
			['mkb-1' => self::seeded(seed: 'rgs-3.5-mkb')],
			[ChartRoleAccounts::CONFIG_KEYS['lease-liability-noncurrent'] => '0777']
		);

		self::assertSame('0777', $resolver->accountForSubtype(subtype: 'lease-liability-noncurrent', administrationId: 'mkb-1'));
	}//end testAConfiguredAccountOverridesTheChart()

	/**
	 * A chart that marks roles but not this one refuses, so nothing posts to a guessed account.
	 *
	 * @return void
	 */
	public function testAChartWithoutTheLeaseRoleRefuses(): void {
		$resolver = $this->resolver(['adm-3' => [['accountNumber' => '1100', 'postingRole' => 'receivables']]]);

		$this->expectException(ChartRoleMissingException::class);
		$resolver->accountForSubtype(subtype: 'lease-restoration-obligation', administrationId: 'adm-3');
	}//end testAChartWithoutTheLeaseRoleRefuses()

	/**
	 * A subtype that is no lease role is refused instead of falling through to another role.
	 *
	 * @return void
	 */
	public function testAnUnknownSubtypeIsRefused(): void {
		$this->expectException(InvalidArgumentException::class);
		$this->resolver([])->accountForSubtype(subtype: 'receivables', administrationId: '');
	}//end testAnUnknownSubtypeIsRefused()

	/**
	 * The generic RoU subtype is no role of its own: only a line, which names the lease's RoU subtype, resolves it.
	 *
	 * @return void
	 */
	public function testTheGenericRouSubtypeIsNoRoleOnItsOwn(): void {
		$this->expectException(InvalidArgumentException::class);
		$this->resolver([])->accountForSubtype(subtype: LeaseLineAccounts::GENERIC_ROU_SUBTYPE, administrationId: '');
	}//end testTheGenericRouSubtypeIsNoRoleOnItsOwn()

	/**
	 * A generic RoU line with a lease subtype that is no right-of-use subtype is refused.
	 *
	 * @return void
	 */
	public function testAGenericRouLineNeedsARouSubtype(): void {
		$this->expectException(InvalidArgumentException::class);
		$line = ['leaseAccountSubtype' => LeaseLineAccounts::GENERIC_ROU_SUBTYPE, 'rouSubtype' => 'lease-liability-current'];
		$this->resolver([])->accountForLine(line: $line, administrationId: '');
	}//end testAGenericRouLineNeedsARouSubtype()
}//end class
