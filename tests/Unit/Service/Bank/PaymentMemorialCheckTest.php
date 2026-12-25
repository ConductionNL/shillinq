<?php

/**
 * Tests for PaymentMemorialCheck: the read-only check before the payment posting is switched on.
 *
 * @category Test
 * @package  OCA\\Shillinq\\Tests\\Unit\\Service\\Bank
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

namespace OCA\Shillinq\Tests\Unit\Service\Bank;

use OCA\Shillinq\Service\Bank\MatchControlAccounts;
use OCA\Shillinq\Service\Bank\PaymentMemorialCheck;
use OCA\Shillinq\Service\Ledger\Booking\BookingConfiguration;
use OCA\Shillinq\Service\Ledger\Booking\PaymentMemorials;
use OCA\Shillinq\Service\RegisterLocation;
use OCA\Shillinq\Tests\Unit\Service\Support\InMemoryObjectServiceStub;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * The check reads one administration's bank accounts, control accounts, periods and posted entries, and writes nothing.
 *
 * @spec openspec/changes/ledger-booking-types/tasks.md#task-8
 */
#[CoversClass(PaymentMemorialCheck::class)]
#[CoversClass(MatchControlAccounts::class)]
#[UsesClass(BookingConfiguration::class)]
#[UsesClass(PaymentMemorials::class)]
final class PaymentMemorialCheckTest extends TestCase {

	/**
	 * What the store saved.
	 *
	 * @var list<array<string,mixed>>
	 */
	private array $saved = [];

	/**
	 * A marked receivables account and the configured payables default are both control accounts; other administrations are left out.
	 *
	 * @return void
	 */
	public function testItListsPaymentsOnMarkedAndConfiguredControlAccounts(): void {
		$rows = $this->check(settings: [])->run(administrationId: 'adm-gv');

		$this->assertSame(['je-ap', 'je-ar'], array_column($rows, 'id'));
		$this->assertSame(['2000', '1310'], array_column($rows, 'controlAccount'));
		$this->assertSame([], $this->saved);
	}

	/**
	 * A configured payables account replaces the default, so a memorial on 2000 is no longer a payment.
	 *
	 * @return void
	 */
	public function testTheConfiguredControlAccountReplacesTheDefault(): void {
		$rows = $this->check(settings: ['ledger_ap_control_account' => '1600'])->run(administrationId: 'adm-gv');

		$this->assertSame(['je-ar'], array_column($rows, 'id'));
	}

	/**
	 * The check over an in-memory register of two administrations.
	 *
	 * @param array<string,string> $settings The app settings.
	 *
	 * @return PaymentMemorialCheck
	 */
	private function check(array $settings): PaymentMemorialCheck {
		$entry  = static fn (string $id, string $admin, string $control): array => [
			'id' => $id, 'journalNumber' => 'MEM-'.$id, 'entryDate' => '2026-09-15', 'journalType' => 'manual', 'state' => 'posted', 'administrationId' => $admin,
			'lines' => [['accountNumber' => '1100', 'side' => 'debit', 'amount' => 50.0], ['accountNumber' => $control, 'side' => 'credit', 'amount' => 50.0]],
		];
		$store  = new InMemoryObjectServiceStub(
			[
				'BankAccount' => [['id' => 'ba-1', 'ledgerAccountNumber' => '1100', 'administrationId' => 'adm-gv'], ['id' => 'ba-2', 'ledgerAccountNumber' => '', 'administrationId' => 'adm-gv']],
				'Account' => [['id' => 'a-1', 'accountNumber' => '1310', 'controlAccountFor' => 'receivables', 'administrationId' => 'adm-gv'], ['id' => 'a-2', 'accountNumber' => '2110', 'controlAccountFor' => 'vat', 'administrationId' => 'adm-gv']],
				'FiscalPeriod' => [['id' => 'p-9', 'state' => 'open', 'startDate' => '2026-09-01', 'endDate' => '2026-09-30', 'administrationId' => 'adm-gv']],
				'JournalEntry' => [$entry('je-ar', 'adm-gv', '1310'), $entry('je-ap', 'adm-gv', '2000'), $entry('je-vat', 'adm-gv', '2110'), $entry('je-other', 'adm-x', '1310')],
			],
			$this->saved
		);
		$config = $this->createMock(IAppConfig::class);
		$config->method('getValueString')->willReturnCallback(static fn (string $app, string $key, string $default = ''): string => ($settings[$key] ?? $default));

		return new PaymentMemorialCheck(objectService: $store, registerLocation: $this->createConfiguredMock(RegisterLocation::class, ['getRegisterSlug' => 'shillinq']), appConfig: $config);
	}
}
