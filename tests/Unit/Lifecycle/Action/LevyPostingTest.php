<?php

/**
 * Unit tests for LevyPosting.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Lifecycle\Action
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/levy-posting-journal-entry/tasks.md#task-2
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Lifecycle\Action;

use OCA\Shillinq\Lifecycle\Action\LevyPosting;
use OCA\Shillinq\Lifecycle\Action\MaterialiseGlTransactionAction;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * A posted levy assessment becomes a balanced two-line manual journal entry (REQ-WSB-004).
 *
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 */
class LevyPostingTest extends TestCase {

	/**
	 * The purification levy of the scenario: 1500.00 debited and credited, manual, one line each side.
	 *
	 * @return void
	 */
	public function testPurificationLevyBecomesTwoBalancedManualLines(): void {
		$posting = [
			'levyType' => 'zuiveringsheffing',
			'assessmentYear' => 2026,
			'assessmentAmount' => 1500.00,
			'debitAccountNumber' => '1300',
			'creditAccountNumber' => '8100',
		];

		$mapped = (new LevyPosting())->map(posting: $posting, sourceId: 'lp-1');

		self::assertSame('manual', $mapped['header']['journalType']);
		self::assertSame('LEVY-lp-1', $mapped['header']['transactionNumber']);
		self::assertCount(2, $mapped['lines']);
		self::assertSame(['1300', 'debit', 150000], [$mapped['lines'][0]['accountNumber'], $mapped['lines'][0]['side'], $mapped['lines'][0]['cents']]);
		self::assertSame(['8100', 'credit', 150000], [$mapped['lines'][1]['accountNumber'], $mapped['lines'][1]['side'], $mapped['lines'][1]['cents']]);
	}//end testPurificationLevyBecomesTwoBalancedManualLines()

	/**
	 * An amount with cents is kept to the cent on both sides.
	 *
	 * @return void
	 */
	public function testAmountKeepsItsCentsOnBothSides(): void {
		$posting = ['assessmentAmount' => '1234.57', 'debitAccountNumber' => '1300', 'creditAccountNumber' => '8100'];

		$mapped = (new LevyPosting())->map(posting: $posting, sourceId: 'lp-2');

		self::assertSame(123457, $mapped['lines'][0]['cents']);
		self::assertSame(123457, $mapped['lines'][1]['cents']);
	}//end testAmountKeepsItsCentsOnBothSides()

	/**
	 * A posting without an amount is refused instead of booking an empty entry.
	 *
	 * @return void
	 */
	public function testRefusesAZeroAmount(): void {
		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('no assessment amount');

		(new LevyPosting())->map(posting: ['assessmentAmount' => 0, 'debitAccountNumber' => '1300', 'creditAccountNumber' => '8100'], sourceId: 'lp-3');
	}//end testRefusesAZeroAmount()

	/**
	 * A posting that names no credit account is refused, naming the missing accounts.
	 *
	 * @return void
	 */
	public function testRefusesAMissingAccount(): void {
		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('names no debit and credit account');

		(new LevyPosting())->map(posting: ['assessmentAmount' => 10, 'debitAccountNumber' => '1300'], sourceId: 'lp-4');
	}//end testRefusesAMissingAccount()

	/**
	 * The ledger action accepts the levy posting as a source, so the declared transition does not abort.
	 *
	 * @return void
	 */
	public function testTheLedgerActionSupportsTheLevyPostingSource(): void {
		self::assertContains('WaterBoardLevyPosting', MaterialiseGlTransactionAction::SUPPORTED_SOURCES);
	}//end testTheLedgerActionSupportsTheLevyPostingSource()

	/**
	 * The register declares that action on the post transition by class name, with the levy source.
	 *
	 * @return void
	 */
	public function testTheRegisterBooksTheLevyOnPost(): void {
		$register = json_decode((string)file_get_contents(__DIR__ . '/../../../../lib/Settings/shillinq_register.json'), true);
		$lifecycle = $register['components']['schemas']['WaterBoardLevyPosting']['x-openregister-lifecycle'];
		$action = $lifecycle['transitions']['post']['actions'][0];

		self::assertSame(MaterialiseGlTransactionAction::class, $action['action']);
		self::assertSame('WaterBoardLevyPosting', $action['actionParameters']['sourceSchema']);
		self::assertArrayNotHasKey('hooks', $lifecycle);
	}//end testTheRegisterBooksTheLevyOnPost()
}//end class
