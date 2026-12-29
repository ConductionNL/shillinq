<?php

/**
 * Unit tests for JournalSwitchCheck.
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

use OCA\Shillinq\Service\Ledger\Booking\AccountLedgers;
use OCA\Shillinq\Service\Ledger\Booking\BookingConfiguration;
use OCA\Shillinq\Service\Ledger\Booking\UnbookableEntryLines;
use OCA\Shillinq\Service\Ledger\JournalSwitchCheck;
use OCA\Shillinq\Service\RegisterLocation;
use OCA\Shillinq\Tests\Unit\Service\Support\InMemoryObjectServiceStub;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * The check reads one administration's accounts and its draft and pending entries, and writes nothing.
 *
 * @spec openspec/changes/ledger-booking-types/tasks.md#task-8
 */
#[CoversClass(JournalSwitchCheck::class)]
#[UsesClass(AccountLedgers::class)]
#[UsesClass(BookingConfiguration::class)]
#[UsesClass(UnbookableEntryLines::class)]
final class JournalSwitchCheckTest extends TestCase {

	/**
	 * What the store saved.
	 *
	 * @var list<array<string,mixed>>
	 */
	private array $saved = [];

	/**
	 * Only open entries of the administration are scanned; posted ones and other administrations are left out.
	 *
	 * @return void
	 */
	public function testItListsOpenEntriesOfTheAdministration(): void {
		$entry = static fn (string $id, string $state, string $admin): array => [
			'id' => $id, 'journalNumber' => 'MEM-'.$id, 'state' => $state, 'administrationId' => $admin,
			'lines' => [['accountNumber' => '4000', 'side' => 'debit', 'amount' => 5.0], ['accountNumber' => '9999', 'side' => 'credit', 'amount' => 5.0]],
		];
		$store = new InMemoryObjectServiceStub(
			[
				'Account' => [['id' => 'a-4000', 'accountNumber' => '4000', 'administrationId' => 'adm-1'], ['id' => 'x-9999', 'accountNumber' => '9999', 'administrationId' => 'adm-x']],
				'JournalEntry' => [$entry('je-d', 'draft', 'adm-1'), $entry('je-p', 'pending', 'adm-1'), $entry('je-posted', 'posted', 'adm-1'), $entry('je-x', 'draft', 'adm-x')],
			],
			$this->saved
		);
		$check = new JournalSwitchCheck(objectService: $store, registerLocation: $this->createConfiguredMock(RegisterLocation::class, ['getRegisterSlug' => 'shillinq']));

		$rows = $check->run(administrationId: 'adm-1');

		$this->assertSame(['je-d', 'je-p'], array_column($rows, 'id'));
		$this->assertSame(['9999', '9999'], array_column($rows, 'accountNumber'));
		$this->assertSame([], $this->saved);
	}
}
