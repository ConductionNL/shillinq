<?php

/**
 * Unit tests for LedgerJournalSwitchCheckCommand.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Command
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

namespace OCA\Shillinq\Tests\Unit\Command;

use OCA\Shillinq\Command\LedgerJournalSwitchCheckCommand;
use OCA\Shillinq\Service\Ledger\ExpenseClaimSwitchCheck;
use OCA\Shillinq\Service\Ledger\JournalSwitchCheck;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * Exit 0 with nothing listed, 1 with a table of refused lines.
 *
 * @spec openspec/changes/ledger-booking-types/tasks.md#task-8
 */
#[CoversClass(LedgerJournalSwitchCheckCommand::class)]
final class LedgerJournalSwitchCheckCommandTest extends TestCase {

	/**
	 * Nothing listed is safe to switch.
	 *
	 * @return void
	 */
	public function testNothingListedExitsZero(): void {
		$tester = $this->tester(rows: []);

		$this->assertSame(0, $tester->execute(['administrationId' => 'adm-1']));
		$this->assertStringContainsString('names one ledger', $tester->getDisplay());
	}

	/**
	 * A listed line is printed with its reason and exits one.
	 *
	 * @return void
	 */
	public function testAListedLineExitsOne(): void {
		$row    = ['id' => 'je-1', 'journalNumber' => 'MEM-1', 'accountNumber' => '9999', 'reason' => 'No account carries number 9999.'];
		$tester = $this->tester(rows: [$row]);

		$this->assertSame(1, $tester->execute(['administrationId' => 'adm-1']));
		$this->assertStringContainsString('MEM-1', $tester->getDisplay());
		$this->assertStringContainsString('No account carries number 9999.', $tester->getDisplay());
		$this->assertStringContainsString('refuse once switched on: 1.', $tester->getDisplay());
	}

	/**
	 * With --expense-claims only the expense claim check runs.
	 *
	 * @return void
	 */
	public function testTheExpenseClaimOptionRunsTheClaimCheck(): void {
		$journal = $this->createMock(JournalSwitchCheck::class);
		$journal->expects($this->never())->method('run');
		$claims = $this->createMock(ExpenseClaimSwitchCheck::class);
		$row    = ['id' => 'claim-1', 'journalNumber' => 'EXP-1', 'accountNumber' => '4440', 'reason' => 'No account carries number 4440.'];
		$claims->expects($this->once())->method('run')->with('adm-1')->willReturn([$row]);
		$tester = new CommandTester(new LedgerJournalSwitchCheckCommand($journal, $claims));

		$this->assertSame(1, $tester->execute(['administrationId' => 'adm-1', '--expense-claims' => true]));
		$this->assertStringContainsString('EXP-1', $tester->getDisplay());
	}

	/**
	 * The command over a check that answers the rows for adm-1.
	 *
	 * @param list<array<string,string>> $rows The check's answer.
	 *
	 * @return CommandTester
	 */
	private function tester(array $rows): CommandTester {
		$check = $this->createMock(JournalSwitchCheck::class);
		$check->expects($this->once())->method('run')->with('adm-1')->willReturn($rows);

		return new CommandTester(new LedgerJournalSwitchCheckCommand($check, $this->createMock(ExpenseClaimSwitchCheck::class)));
	}
}
