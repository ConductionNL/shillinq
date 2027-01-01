<?php

/**
 * Unit tests for CommitmentCarryOverService.
 *
 * The year-end carry-over moves the open lines of open commitments to the next
 * year and lists the programmes whose next-year budget cannot hold them.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Service\Commitment
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Service\Commitment;

use OCA\Shillinq\Service\Commitment\CommitmentCarryOverService;
use OCA\Shillinq\Service\Commitment\CommitmentLedger;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * preview() and execute() over a scripted commitment ledger.
 *
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 */
#[CoversClass(CommitmentCarryOverService::class)]
final class CommitmentCarryOverServiceTest extends TestCase {

	/**
	 * Only open lines of open commitments are previewed, summed per programme.
	 *
	 * @return void
	 */
	public function testThePreviewHoldsOnlyOpenLinesOfOpenCommitments(): void {
		$ledger  = $this->ledger(budget: ['id' => 'b-1'], free: 500);
		$service = new CommitmentCarryOverService(ledger: $ledger);

		$preview = $service->preview(administrationId: 'adm-1', fromYear: 2026);

		self::assertSame(2026, $preview['fromYear']);
		self::assertSame(2027, $preview['toYear']);
		self::assertSame(['l-1', 'l-2'], array_column($preview['lines'], 'lineId'));
		self::assertSame(400, $preview['total']);
		self::assertSame([], $preview['shortfalls']);
	}//end testThePreviewHoldsOnlyOpenLinesOfOpenCommitments()

	/**
	 * A programme whose next-year free budget is too small is listed with its shortfall.
	 *
	 * @return void
	 */
	public function testAShortfallIsListedPerProgramme(): void {
		$service = new CommitmentCarryOverService(ledger: $this->ledger(budget: ['id' => 'b-1'], free: 150));

		$preview = $service->preview(administrationId: 'adm-1', fromYear: 2026);

		self::assertCount(1, $preview['shortfalls']);
		self::assertSame('P1', $preview['shortfalls'][0]['programme']);
		self::assertSame(400, $preview['shortfalls'][0]['carried']);
		self::assertSame(150, $preview['shortfalls'][0]['free']);
		self::assertSame(250, $preview['shortfalls'][0]['shortfall']);
		self::assertSame(['C-1', 'C-2'], $preview['shortfalls'][0]['commitments']);
	}//end testAShortfallIsListedPerProgramme()

	/**
	 * A programme without a next-year budget has nothing free.
	 *
	 * @return void
	 */
	public function testAProgrammeWithoutABudgetHasNothingFree(): void {
		$service = new CommitmentCarryOverService(ledger: $this->ledger(budget: null, free: 999));

		$preview = $service->preview(administrationId: 'adm-1', fromYear: 2026);

		self::assertSame(0, $preview['shortfalls'][0]['free']);
		self::assertSame(400, $preview['shortfalls'][0]['shortfall']);
	}//end testAProgrammeWithoutABudgetHasNothingFree()

	/**
	 * Executing carries each open line: a new line next year, the old one closed, budgets and movements adjusted.
	 *
	 * @return void
	 */
	public function testExecuteCarriesEveryOpenLine(): void {
		$ledger = $this->ledger(budget: ['id' => 'b-1'], free: 500, expecting: true);
		$ledger->expects(self::exactly(2))->method('create')->willReturnOnConsecutiveCalls('n-1', 'n-2');
		$ledger->expects(self::exactly(2))->method('patch')->with(
			'CommitmentLine',
			self::logicalOr('l-1', 'l-2'),
			['remaining_committed' => 0, 'afgesloten' => true]
		);
		$ledger->expects(self::exactly(4))->method('adjustBudget');
		$ledger->expects(self::exactly(4))->method('movement')->with(
			self::anything(),
			'carried_forward',
			self::anything(),
			self::anything()
		);

		$service = new CommitmentCarryOverService(ledger: $ledger);

		$result = $service->execute(administrationId: 'adm-1', fromYear: 2026, user: 'alice');

		self::assertSame(400, $result['total']);
	}//end testExecuteCarriesEveryOpenLine()

	/**
	 * A run over a year with no open line writes nothing.
	 *
	 * @return void
	 */
	public function testAYearWithoutOpenLinesWritesNothing(): void {
		$ledger = $this->createMock(CommitmentLedger::class);
		$ledger->method('records')->willReturn([]);
		$ledger->expects(self::never())->method('create');
		$ledger->expects(self::never())->method('patch');
		$ledger->expects(self::never())->method('movement');

		$result = (new CommitmentCarryOverService(ledger: $ledger))->execute(administrationId: 'adm-1', fromYear: 2026, user: 'alice');

		self::assertSame(0, $result['total']);
		self::assertSame([], $result['lines']);
	}//end testAYearWithoutOpenLinesWritesNothing()

	/**
	 * A commitment line of programme P1 in 2026.
	 *
	 * @param string $id         The line id.
	 * @param string $commitment The commitment number.
	 * @param int    $remaining  What is still committed.
	 * @param bool   $closed     Whether the line is closed.
	 *
	 * @return array<string,mixed>
	 */
	private static function line(string $id, string $commitment, int $remaining, bool $closed=false): array {
		return [
			'id'                  => $id,
			'administrationId'    => 'adm-1',
			'commitment'          => $commitment,
			'programme'           => 'P1',
			'remaining_committed' => $remaining,
			'afgesloten'          => $closed,
			'financialYear'       => 2026,
		];
	}//end line()

	/**
	 * A ledger holding two open commitments, one closed one, and lines of each.
	 *
	 * @param array<string,mixed>|null $budget The next-year budget, or null for none.
	 * @param int                      $free      What the budget has free.
	 * @param bool                     $expecting Whether the test sets call expectations, so a mock is needed.
	 *
	 * @return CommitmentLedger
	 */
	private function ledger(?array $budget, int $free, bool $expecting=false): CommitmentLedger {
		$commitments = [
			['commitmentNumber' => 'C-1', 'status' => 'committed'],
			['commitmentNumber' => 'C-2', 'status' => 'partially_paid'],
			['commitmentNumber' => 'C-3', 'status' => 'closed'],
		];
		$lines       = [
			self::line(id: 'l-1', commitment: 'C-1', remaining: 100),
			self::line(id: 'l-2', commitment: 'C-2', remaining: 300),
			self::line(id: 'l-3', commitment: 'C-3', remaining: 50),
			self::line(id: 'l-4', commitment: 'C-1', remaining: 0),
			self::line(id: 'l-5', commitment: 'C-1', remaining: 70, closed: true),
		];

		$ledger = $this->createStub(CommitmentLedger::class);
		if ($expecting === true) {
			$ledger = $this->createMock(CommitmentLedger::class);
		}

		$ledger->method('records')->willReturnCallback(
			static function (string $schema, array $filters) use ($commitments, $lines): array {
				if ($schema === 'Commitment') {
					return $commitments;
				}

				return $lines;
			}
		);
		$ledger->method('budget')->willReturn($budget);
		$ledger->method('free')->willReturn($free);

		return $ledger;
	}//end ledger()
}//end class
