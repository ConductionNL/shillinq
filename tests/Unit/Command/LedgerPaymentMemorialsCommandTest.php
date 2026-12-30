<?php

/**
 * Tests for LedgerPaymentMemorialsCommand: the payment memorials check on the command line.
 *
 * @category Test
 * @package  OCA\\Shillinq\\Tests\\Unit\\Command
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

use OCA\Shillinq\Command\LedgerPaymentMemorialsCommand;
use OCA\Shillinq\Service\Bank\PaymentMemorialCheck;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * Exit 0 with nothing listed, 1 with a table of memorials.
 *
 * @spec openspec/changes/ledger-booking-types/tasks.md#task-8
 */
#[CoversClass(LedgerPaymentMemorialsCommand::class)]
final class LedgerPaymentMemorialsCommandTest extends TestCase {

	/**
	 * Nothing listed is safe to switch.
	 *
	 * @return void
	 */
	public function testNoMemorialsExitsZero(): void {
		$tester = $this->tester(rows: []);

		$this->assertSame(0, $tester->execute(['administrationId' => 'adm-gv']));
		$this->assertStringContainsString('No payment memorials', $tester->getDisplay());
	}

	/**
	 * A listed memorial is printed with its amount and exits one.
	 *
	 * @return void
	 */
	public function testAListedMemorialExitsOne(): void {
		$row    = ['id' => 'je-1', 'journalNumber' => 'MEM-1', 'entryDate' => '2026-09-15', 'bankAccount' => '1100', 'controlAccount' => '1310', 'amount' => 1210.5];
		$tester = $this->tester(rows: [$row]);

		$this->assertSame(1, $tester->execute(['administrationId' => 'adm-gv']));
		$this->assertStringContainsString('1210.50', $tester->getDisplay());
		$this->assertStringContainsString('MEM-1', $tester->getDisplay());
		$this->assertStringContainsString('count twice once switched on: 1.', $tester->getDisplay());
	}

	/**
	 * The command over a check that answers the rows for adm-gv.
	 *
	 * @param list<array<string,mixed>> $rows The check's answer.
	 *
	 * @return CommandTester
	 */
	private function tester(array $rows): CommandTester {
		$check = $this->createMock(PaymentMemorialCheck::class);
		$check->expects($this->once())->method('run')->with('adm-gv')->willReturn($rows);

		return new CommandTester(new LedgerPaymentMemorialsCommand($check));
	}
}
