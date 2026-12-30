<?php

/**
 * Unit tests for BackfillPostingRoles.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Repair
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

namespace OCA\Shillinq\Tests\Unit\Repair;

use OCA\Shillinq\Repair\BackfillPostingRoles;
use OCA\Shillinq\Service\RegisterLocation;
use OCA\Shillinq\Tests\Unit\Lifecycle\Action\InMemoryObjectStore;
use OCA\Shillinq\Tests\Unit\Service\Support\RegisterSchema;
use OCP\Migration\IOutput;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Existing accounts get the posting role of the shipped chart they match (task 8.6c3).
 *
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 */
final class BackfillPostingRolesTest extends TestCase {

	/**
	 * An account row.
	 *
	 * @param string               $id             The id.
	 * @param string               $administration The administration.
	 * @param string               $number         The account number.
	 * @param string               $name           The name.
	 * @param array<string, mixed> $extra          Extra fields.
	 *
	 * @return array<string, mixed>
	 */
	private static function account(string $id, string $administration, string $number, string $name, array $extra = []): array {
		return [
			'id' => $id, 'administrationId' => $administration, 'accountNumber' => $number, 'name' => $name,
			'accountType' => 'assets', 'currency' => 'EUR', 'lifecycleState' => 'active',
		] + $extra;
	}//end account()

	/**
	 * Each chart's accounts get their own roles; a renamed or already marked account is left alone.
	 *
	 * @return void
	 */
	public function testAccountsMatchingASeedGetItsRole(): void {
		$store = new InMemoryObjectStore();
		$store->rows['Account'] = [
			self::account('m1', 'mkb-1', '1230', 'BTW-vordering'),
			self::account('m2', 'mkb-1', '1210', 'Vooruitbetaalde kosten'),
			self::account('m3', 'mkb-1', '2310', 'Vooruitontvangen bedragen'),
			self::account('z1', 'zzp-1', '1210', 'BTW-vordering'),
			self::account('z2', 'zzp-1', '4710', 'Bankkosten'),
			self::account('r1', 'mkb-2', '8000', 'Omzet algemeen'),
			self::account('k1', 'mkb-3', '1100', 'Debiteuren', ['postingRole' => 'revenue']),
		];

		$settings = $this->createMock(RegisterLocation::class);
		$settings->method('getRegisterSlug')->willReturn('shillinq');
		$messages = [];
		$output = $this->createMock(IOutput::class);
		$output->method('info')->willReturnCallback(
			static function (string $message) use (&$messages): void {
				$messages[] = $message;
			}
		);

		(new BackfillPostingRoles($settings, $this->createMock(LoggerInterface::class), $store->mock($this)))->run($output);

		$saved = [];
		foreach ($store->savedOf('Account') as $account) {
			self::assertSame([], RegisterSchema::errors(slug: 'Account', object: $account), 'the saved account validates');
			if (preg_match('/^(lease|rou)-/', $account['postingRole']) === 1) {
				continue;
			}

			$saved[$account['administrationId'] . ':' . $account['accountNumber']] = $account['postingRole'];
		}

		ksort($saved);
		self::assertSame(
			['mkb-1:1230' => 'input-vat', 'mkb-1:2310' => 'advances', 'zzp-1:1210' => 'input-vat', 'zzp-1:4710' => 'bank-fees'],
			$saved
		);
		self::assertSame('Shillinq: 4 posting role account(s) marked.', end($messages));
	}//end testAccountsMatchingASeedGetItsRole()

	/**
	 * An administration whose bank account was renamed is named in the upgrade log with the role left unmarked.
	 *
	 * @return void
	 */
	public function testTheUpgradeNamesRolesLeftUnmarked(): void {
		$store = new InMemoryObjectStore();
		$store->rows['Account'] = [
			self::account('b1', 'mkb-9', '1020', 'ING Zakelijk'),
			self::account('b2', 'mkb-9', '1230', 'BTW-vordering'),
			self::account('b3', 'mkb-9', '2310', 'Vooruitontvangen bedragen'),
			self::account('c1', 'mkb-8', '1020', 'ING Zakelijk'),
		];

		$settings = $this->createMock(RegisterLocation::class);
		$settings->method('getRegisterSlug')->willReturn('shillinq');
		$warnings = [];
		$output   = $this->createMock(IOutput::class);
		$output->method('warning')->willReturnCallback(
			static function (string $message) use (&$warnings): void {
				$warnings[] = $message;
			}
		);

		(new BackfillPostingRoles($settings, $this->createMock(LoggerInterface::class), $store->mock($this)))->run($output);

		self::assertCount(1, $warnings, 'only the administration marked in this run is named');
		self::assertStringContainsString('administration mkb-9', $warnings[0]);
		self::assertMatchesRegularExpression('/role\(s\) [^;]*\bbank\b/', $warnings[0]);
		self::assertStringNotContainsString('input-vat', $warnings[0]);
		self::assertStringNotContainsString('advances', $warnings[0]);
	}//end testTheUpgradeNamesRolesLeftUnmarked()

	/**
	 * The seed roles cover every role a chart marks, keyed by number and name.
	 *
	 * @return void
	 */
	public function testSeedRolesAreReadFromTheShippedCharts(): void {
		$store = new InMemoryObjectStore();
		$step  = new BackfillPostingRoles($this->createMock(RegisterLocation::class), $this->createMock(LoggerInterface::class), $store->mock($this));
		$roles = $step->seedRoles();

		self::assertSame('input-vat', $roles['1230']['btw-vordering']);
		self::assertSame('input-vat', $roles['1210']['btw-vordering']);
		self::assertSame(['payables'], array_values(array_unique($roles['5100'])));
		self::assertSame('reinvestment-reserve', $roles['3150']['herinvesteringsreserve']);
	}//end testSeedRolesAreReadFromTheShippedCharts()

	/**
	 * A failure warns and never blocks the upgrade.
	 *
	 * @return void
	 */
	public function testAFailureIsReportedAndLogged(): void {
		$settings = $this->createMock(RegisterLocation::class);
		$settings->method('getRegisterSlug')->willThrowException(new RuntimeException('no register'));
		$output = $this->createMock(IOutput::class);
		$output->expects(self::never())->method('info');
		$output->expects(self::once())->method('warning')->with('Shillinq: marking the posting role accounts failed: no register');

		(new BackfillPostingRoles($settings, $this->createMock(LoggerInterface::class), (new InMemoryObjectStore())->mock($this)))->run($output);
	}//end testAFailureIsReportedAndLogged()

	/**
	 * The lease roles the account rows of an administration were saved with.
	 *
	 * @param InMemoryObjectStore $store          The store.
	 * @param string              $administration The administration.
	 *
	 * @return array<string, string> Role by account number.
	 */
	private static function addedLeaseRoles(InMemoryObjectStore $store, string $administration): array {
		$added = [];
		foreach ($store->savedOf('Account') as $account) {
			if ($account['administrationId'] === $administration && preg_match('/^(lease|rou)-/', $account['postingRole']) === 1) {
				$added[$account['accountNumber']] = $account['postingRole'];
			}
		}

		ksort($added);
		return $added;
	}//end addedLeaseRoles()

	/**
	 * Run the repair over a store and return the warnings it gave.
	 *
	 * @param InMemoryObjectStore $store The store.
	 *
	 * @return list<string>
	 */
	private function runRepair(InMemoryObjectStore $store): array {
		$settings = $this->createMock(RegisterLocation::class);
		$settings->method('getRegisterSlug')->willReturn('shillinq');
		$warnings = [];
		$output   = $this->createMock(IOutput::class);
		$output->method('warning')->willReturnCallback(
			static function (string $message) use (&$warnings): void {
				$warnings[] = $message;
			}
		);
		(new BackfillPostingRoles($settings, $this->createMock(LoggerInterface::class), $store->mock($this)))->run($output);

		return $warnings;
	}//end runRepair()

	/**
	 * An MKB administration seeded before the lease accounts gets them, with their roles, where the number is free.
	 *
	 * @return void
	 */
	public function testTheUpgradeAddsTheMissingLeaseAccounts(): void {
		$store = new InMemoryObjectStore();
		$store->rows['Account'] = [
			self::account('m1', 'mkb-1', '1230', 'BTW-vordering', ['postingRole' => 'input-vat']),
			self::account('m2', 'mkb-1', '2310', 'Vooruitontvangen bedragen', ['postingRole' => 'advances']),
		];

		$this->runRepair($store);

		$added = self::addedLeaseRoles(store: $store, administration: 'mkb-1');
		self::assertContains('lease-liability-current', $added);
		self::assertContains('lease-liability-noncurrent', $added);
		self::assertContains('lease-restoration-obligation', $added);
		self::assertContains('lease-modification-gain-loss', $added);
		self::assertContains('rou-vehicles', $added);
		foreach ($store->savedOf('Account') as $account) {
			self::assertSame([], RegisterSchema::errors(slug: 'Account', object: $account), 'the saved account validates');
		}
	}//end testTheUpgradeAddsTheMissingLeaseAccounts()

	/**
	 * A number already used for something else is not overwritten, and the unmarked role is warned about.
	 *
	 * @return void
	 */
	public function testAUsedNumberIsLeftAloneAndWarnedAbout(): void {
		$store = new InMemoryObjectStore();
		$store->rows['Account'] = [
			self::account('m1', 'mkb-1', '1230', 'BTW-vordering', ['postingRole' => 'input-vat']),
			self::account('m2', 'mkb-1', '2340', 'Iets anders'),
		];

		$warnings = $this->runRepair($store);

		self::assertArrayNotHasKey('2340', self::addedLeaseRoles(store: $store, administration: 'mkb-1'));
		self::assertCount(1, array_filter($warnings, static fn (string $w): bool => str_contains($w, 'account number 2340') === true && str_contains($w, 'lease-liability-current') === true));
		self::assertSame('Iets anders', $store->rows['Account'][1]['name']);
	}//end testAUsedNumberIsLeftAloneAndWarnedAbout()

	/**
	 * A BBV administration gets no lease account.
	 *
	 * @return void
	 */
	public function testABbvAdministrationGetsNoLeaseAccount(): void {
		$store = new InMemoryObjectStore();
		$bbv   = json_decode((string)file_get_contents(__DIR__ . '/../../../lib/Settings/seeds/rgs-bbv.json'), true)['accounts'];
		foreach (array_slice($bbv, 0, 12) as $index => $seed) {
			$store->rows['Account'][] = self::account('b' . $index, 'bbv-1', (string)$seed['accountNumber'], (string)$seed['name']);
		}

		$this->runRepair($store);

		self::assertSame([], self::addedLeaseRoles(store: $store, administration: 'bbv-1'));
	}//end testABbvAdministrationGetsNoLeaseAccount()
}//end class
