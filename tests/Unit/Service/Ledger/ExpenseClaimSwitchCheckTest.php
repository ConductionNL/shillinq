<?php

/**
 * Unit tests for ExpenseClaimSwitchCheck.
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

use OCA\Shillinq\Lifecycle\Action\ExpenseClaimPosting;
use OCA\Shillinq\Service\ExpenseAccountResolver;
use OCA\Shillinq\Service\Ledger\Booking\AccountLedgers;
use OCA\Shillinq\Service\Ledger\Booking\BookingConfiguration;
use OCA\Shillinq\Service\Ledger\Booking\UnbookableEntryLines;
use OCA\Shillinq\Service\Ledger\ExpenseClaimSwitchCheck;
use OCA\Shillinq\Service\RegisterLocation;
use OCA\Shillinq\Tests\Unit\Service\Support\InMemoryObjectServiceStub;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use OCA\Shillinq\Support\Cents;
use OCA\Shillinq\Util\ObjectIdentifier;

/**
 * Approved claims are mapped as the action maps them; a line on an account number without a single account, and a claim that cannot be mapped, are listed.
 *
 * @spec openspec/changes/ledger-booking-types/tasks.md#task-8
 */
#[CoversClass(ExpenseClaimSwitchCheck::class)]
#[UsesClass(AccountLedgers::class)]
#[UsesClass(BookingConfiguration::class)]
#[UsesClass(ExpenseAccountResolver::class)]
#[UsesClass(ExpenseClaimPosting::class)]
#[UsesClass(UnbookableEntryLines::class)]
#[UsesClass(Cents::class)]
#[UsesClass(ObjectIdentifier::class)]
final class ExpenseClaimSwitchCheckTest extends TestCase {

	/**
	 * What the store saved.
	 *
	 * @var list<array<string,mixed>>
	 */
	private array $saved = [];

	/**
	 * The meals account 4440 has no account object, a claim with a missing receipt cannot be mapped, and a posted claim is left out.
	 *
	 * @return void
	 */
	public function testItListsTheLinesAndClaimsTheJournalWouldRefuse(): void {
		$rows = $this->check(inputVat: '')->run(administrationId: 'adm-1');

		$this->assertSame(['claim-1:4440', 'claim-2:'], array_map(static fn (array $row): string => $row['id'].':'.$row['accountNumber'], $rows));
		$this->assertSame('No account carries number 4440.', $rows[0]['reason']);
		$this->assertStringStartsWith('Cannot be mapped, on either path: ', $rows[1]['reason']);
		$this->assertSame('EXP-2', $rows[1]['journalNumber']);
		$this->assertSame([], $this->saved);
	}

	/**
	 * The configured input VAT account is the one the mapped VAT line names, so a number without an account is listed.
	 *
	 * @return void
	 */
	public function testTheConfiguredInputVatAccountIsUsed(): void {
		$rows = $this->check(inputVat: '1999')->run(administrationId: 'adm-1');

		$this->assertContains('claim-1:1999', array_map(static fn (array $row): string => $row['id'].':'.$row['accountNumber'], $rows));
	}

	/**
	 * The check over two approved claims, a posted one, and a chart without the meals account.
	 *
	 * @param string $inputVat The configured input VAT account, '' for the default.
	 *
	 * @return ExpenseClaimSwitchCheck
	 */
	private function check(string $inputVat): ExpenseClaimSwitchCheck {
		$claim   = static fn (string $id, string $state, array $receipts): array => [
			'id' => $id, 'claimNumber' => 'EXP-'.substr($id, -1), 'toDate' => '2026-05-31', 'administrationId' => 'adm-1',
			'currency' => 'EUR', 'receiptIds' => $receipts, 'mileageIds' => [], 'state' => $state,
		];
		$numbers = ['4510', '1230', '2200'];
		$store   = new InMemoryObjectServiceStub(
			data: [
				'ExpenseClaimEntry' => [$claim('claim-1', 'approved', ['r-train', 'r-lunch']), $claim('claim-2', 'approved', ['r-gone']), $claim('claim-3', 'posted', ['r-lunch'])],
				'Receipt' => [
					['id' => 'r-train', 'amount' => 42.8, 'vatAmount' => 3.53, 'category' => 'travel-public', 'administrationId' => 'adm-1'],
					['id' => 'r-lunch', 'amount' => 37.5, 'vatAmount' => 3.1, 'category' => 'meals', 'administrationId' => 'adm-1'],
				],
				'ExpenseCategory' => [
					['id' => 'c-1', 'code' => 'travel-public', 'expenseAccount' => '4510', 'vatDeductionRule' => 'full', 'administrationId' => 'adm-1'],
					['id' => 'c-2', 'code' => 'meals', 'expenseAccount' => '4440', 'vatDeductionRule' => 'none', 'active' => true, 'administrationId' => 'adm-1'],
				],
				'Administration' => [['id' => 'adm-1', 'expensePayableAccount' => '2200']],
				'Account' => array_map(static fn (string $number): array => ['id' => 'acc-'.$number, 'accountNumber' => $number, 'administrationId' => 'adm-1'], $numbers),
			],
			saveSink: $this->saved
		);
		$config   = $this->createMock(IAppConfig::class);
		$config->method('getValueString')->willReturnCallback(static fn (string $app, string $key, string $default = ''): string => ($key === 'ledger_input_vat_account' ? $inputVat : $default));
		$location = $this->createConfiguredMock(RegisterLocation::class, ['getRegisterSlug' => 'shillinq']);

		return new ExpenseClaimSwitchCheck(
			objectService: $store,
			registerLocation: $location,
			expenseAccounts: new ExpenseAccountResolver(objectService: $store, registerLocation: $location),
			appConfig: $config
		);
	}
}
