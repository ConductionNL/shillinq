<?php

/**
 * Unit tests for LedgerReconcileSourceCommand.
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
 * @spec openspec/changes/ledger-booking-types/tasks.md#task-7
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Command;

use DomainException;
use OCA\Shillinq\Command\LedgerReconcileSourceCommand;
use OCA\Shillinq\Service\Import\SourceLedgerReconciliation;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * The command prints the table and exits on the verdict.
 *
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 */
#[CoversClass(LedgerReconcileSourceCommand::class)]
final class LedgerReconcileSourceCommandTest extends TestCase {

	/**
	 * A proven table exits 0 and prints the amounts in euros.
	 *
	 * @return void
	 */
	public function testAProvenTableExitsZero(): void {
		$row    = ['ledgerId' => 'src:ledger:1', 'year' => '2025', 'derived' => 12100, 'source' => 10000, 'difference' => 2100];
		$row['explainedBy'] = ['unbalanced-mutation'];
		$tester = $this->tester(['rows' => [$row], 'proven' => true, 'findings' => []], ['batchId' => 'batch-1', 'connection' => 'eboekhouden']);

		$this->assertSame(0, $tester->execute(['batchId' => 'batch-1']));
		$this->assertStringContainsString('121.00', $tester->getDisplay());
		$this->assertStringContainsString('unbalanced-mutation', $tester->getDisplay());
		$this->assertStringContainsString('Proven', $tester->getDisplay());
	}

	/**
	 * An unproven table exits 1, and the connection option is passed on.
	 *
	 * @return void
	 */
	public function testAnUnprovenTableExitsOne(): void {
		$tester = $this->tester(['rows' => [], 'proven' => false, 'findings' => []], ['batchId' => 'batch-1', 'connection' => 'acme']);

		$this->assertSame(1, $tester->execute(['batchId' => 'batch-1', '--connection' => 'acme']));
		$this->assertStringContainsString('Not proven', $tester->getDisplay());
	}

	/**
	 * An unknown batch exits 2 with the refusal.
	 *
	 * @return void
	 */
	public function testAnUnknownBatchExitsTwo(): void {
		$reconciliation = $this->createMock(SourceLedgerReconciliation::class);
		$reconciliation->method('run')->willThrowException(new DomainException('No import batch has the id nope.'));
		$tester = new CommandTester(new LedgerReconcileSourceCommand($reconciliation));

		$this->assertSame(2, $tester->execute(['batchId' => 'nope']));
		$this->assertStringContainsString('No import batch has the id nope.', $tester->getDisplay());
	}

	/**
	 * A tester over a reconciliation that expects this request and answers this result.
	 *
	 * @param array<string,mixed>  $result  The reconciliation's answer.
	 * @param array<string,string> $request The request it must get.
	 *
	 * @return CommandTester
	 */
	private function tester(array $result, array $request): CommandTester {
		$reconciliation = $this->createMock(SourceLedgerReconciliation::class);
		$reconciliation->expects($this->once())->method('run')->with($request)->willReturn($result);

		return new CommandTester(new LedgerReconcileSourceCommand($reconciliation));
	}
}//end class
