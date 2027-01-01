<?php

/**
 * Unit tests for LeaseTransitionPosting and PostLeaseTransitionAction.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Service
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

namespace OCA\Shillinq\Tests\Unit\Service;

use DomainException;
use OCA\OpenRegister\Lifecycle\LifecycleActionContext;
use OCA\Shillinq\Lifecycle\Action\PostLeaseTransitionAction;
use OCA\Shillinq\Service\Asset\AssetRecords;
use OCA\Shillinq\Service\LeaseAmortizationCalculator;
use OCA\Shillinq\Service\LeaseRecognitionService;
use OCA\Shillinq\Service\LeaseTransitionPosting;
use OCA\Shillinq\Service\LeaseTransitionWizard;
use OCA\Shillinq\Service\Ledger\ChartRoleAccounts;
use OCA\Shillinq\Service\Ledger\LeaseLineAccounts;
use OCA\Shillinq\Service\LeaseRouSubtype;
use OCA\Shillinq\Support\Cents;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * The transition run computes the wizard's result for the administration's active leases and posts it.
 *
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 */
#[CoversClass(LeaseTransitionPosting::class)]
#[CoversClass(PostLeaseTransitionAction::class)]
#[UsesClass(LeaseAmortizationCalculator::class)]
#[UsesClass(LeaseRecognitionService::class)]
#[UsesClass(LeaseRouSubtype::class)]
#[UsesClass(LeaseTransitionWizard::class)]
#[UsesClass(Cents::class)]
final class LeaseTransitionPostingTest extends TestCase {

	/**
	 * The register stub.
	 *
	 * @var AssetRecords&MockObject
	 */
	private AssetRecords&MockObject $records;

	/**
	 * The journal the run posted.
	 *
	 * @var array<string,mixed>
	 */
	private array $journal = [];

	/**
	 * The posting under test.
	 *
	 * @var LeaseTransitionPosting
	 */
	private LeaseTransitionPosting $posting;

	/**
	 * Wire the real wizard with a stubbed register and chart.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$calculator = new LeaseAmortizationCalculator();
		$wizard     = new LeaseTransitionWizard(
			recognitionService: new LeaseRecognitionService(calculator: $calculator),
			calculator: $calculator,
		);

		$this->records = $this->createMock(AssetRecords::class);
		$this->records->method('postJournal')->willReturnCallback(
			function (array $journal): string {
				$this->journal = $journal;
				return 'journal-1';
			}
		);

		$leaseAccounts = $this->createMock(LeaseLineAccounts::class);
		$leaseAccounts->method('accountForLine')->willReturnCallback(
			static fn (array $line, string $administrationId): string => 'acc-' . $line['leaseAccountSubtype']
		);
		$roleAccounts = $this->createMock(ChartRoleAccounts::class);
		$roleAccounts->method('accountFor')->willReturn('3210');

		$this->posting = new LeaseTransitionPosting(
			records: $this->records,
			wizard: $wizard,
			leaseAccounts: $leaseAccounts,
			roleAccounts: $roleAccounts,
		);

	}//end setUp()

	/**
	 * One active lease.
	 *
	 * @return array<string,mixed>
	 */
	private function lease(): array {
		return [
			'id' => 'lease-1',
			'leaseNumber' => 'VH-T-001',
			'assetClass' => 'vehicle',
			'classification' => 'IFRS16-capitalised',
			'nonCancellableTermMonths' => 36,
			'paymentFrequency' => 'monthly',
			'paymentTiming' => 'in-arrears',
			'basePaymentAmount' => 1000.0,
			'paymentCurrency' => 'EUR',
			'ibrPercent' => 4.0,
			'status' => 'active',
		];

	}//end lease()

	/**
	 * The debit and credit totals of the posted journal in cents.
	 *
	 * @return array{debit:int,credit:int}
	 */
	private function journalTotals(): array {
		$totals = ['debit' => 0, 'credit' => 0];
		foreach ($this->journal['lines'] as $line) {
			$totals[$line['side']] += (int)round($line['amount'] * 100);
		}

		return $totals;

	}//end journalTotals()

	/**
	 * A modified retrospective run recognises the active leases, posts a balanced entry and records it.
	 *
	 * @return void
	 */
	public function testModifiedRetrospectiveRunPostsBalancedOpeningEntry(): void {
		$this->records->expects($this->once())->method('records')
			->with('LeaseContract', ['administrationId' => 'adm-1', 'status' => 'active'])
			->willReturn([$this->lease()]);

		$saved = $this->posting->post(
			transition: ['id' => 't-1', 'administrationId' => 'adm-1', 'transitionDate' => '2026-01-01', 'method' => 'modified-retrospective']
		);

		$totals = $this->journalTotals();
		$this->assertSame($totals['debit'], $totals['credit']);
		$this->assertGreaterThan(0, $totals['debit']);
		$this->assertSame('journal-1', $saved['journalEntryId']);
		$this->assertSame(1, $saved['leaseCount']);
		$this->assertSame(0.0, (float)$saved['openingRetainedEarningsAdjustment']);
		$this->assertGreaterThan(0.0, (float)$saved['totalRouAsset']);
		$this->assertSame('2026-01-01', $this->journal['entryDate']);
		$this->assertSame('adm-1', $this->journal['administrationId']);
		$this->assertStringStartsWith('acc-', $this->journal['lines'][0]['accountNumber']);

	}//end testModifiedRetrospectiveRunPostsBalancedOpeningEntry()

	/**
	 * A full retrospective run posts a balanced entry too.
	 *
	 * @return void
	 */
	public function testFullRetrospectiveRunPostsBalancedOpeningEntry(): void {
		$this->records->method('records')->willReturn([$this->lease()]);

		$saved = $this->posting->post(
			transition: ['id' => 't-2', 'administrationId' => 'adm-1', 'transitionDate' => '2026-01-01', 'method' => 'full-retrospective']
		);

		$totals = $this->journalTotals();
		$this->assertSame($totals['debit'], $totals['credit']);
		$this->assertSame('IFRS 16 transition (full-retrospective)', $this->journal['description']);
		$this->assertSame('journal-1', $saved['journalEntryId']);

	}//end testFullRetrospectiveRunPostsBalancedOpeningEntry()

	/**
	 * Without an active lease nothing is posted.
	 *
	 * @return void
	 */
	public function testRunWithoutActiveLeaseIsRefused(): void {
		$this->records->method('records')->willReturn([]);
		$this->records->expects($this->never())->method('postJournal');

		$this->expectException(DomainException::class);
		$this->posting->post(transition: ['administrationId' => 'adm-1', 'transitionDate' => '2026-01-01', 'method' => 'modified-retrospective']);

	}//end testRunWithoutActiveLeaseIsRefused()

	/**
	 * A posting over a wizard whose recognition leaves the entry 150.00 short on the credit side.
	 *
	 * @param string $method The method the wizard reports.
	 *
	 * @return LeaseTransitionPosting
	 */
	private function postingWithUnbalancedWizard(string $method): LeaseTransitionPosting {
		$wizard = $this->createStub(LeaseTransitionWizard::class);
		$wizard->method('compute')->willReturn(
			[
				'method' => $method,
				'transitionDate' => '2026-01-01',
				'totalRouAsset' => 1150.0,
				'totalLeaseLiability' => 1000.0,
				'openingRetainedEarningsAdjustment' => -150.0,
				'disclosureNoteSeed' => 'seed',
				'recognitions' => [
					[
						'recognition' => [
							'journalLines' => [
								['side' => 'debit', 'amount' => 1150.0, 'narrative' => 'ROU asset', 'leaseAccountSubtype' => 'rou'],
								['side' => 'credit', 'amount' => 1000.0, 'narrative' => 'Lease liability', 'leaseAccountSubtype' => 'liability'],
							],
						],
					],
				],
			]
		);

		$leaseAccounts = $this->createStub(LeaseLineAccounts::class);
		$leaseAccounts->method('accountForLine')->willReturn('acc');
		$roleAccounts = $this->createStub(ChartRoleAccounts::class);
		$roleAccounts->method('accountFor')->willReturn('3210');

		return new LeaseTransitionPosting(records: $this->records, wizard: $wizard, leaseAccounts: $leaseAccounts, roleAccounts: $roleAccounts);

	}//end postingWithUnbalancedWizard()

	/**
	 * A full retrospective run posts the catch-up that balances the entry on opening retained earnings.
	 *
	 * @return void
	 */
	public function testFullRetrospectiveCatchUpGoesToOpeningRetainedEarnings(): void {
		$this->records->method('records')->willReturn([$this->lease()]);

		$this->postingWithUnbalancedWizard(method: 'full-retrospective')->post(
			transition: ['id' => 't-4', 'administrationId' => 'adm-1', 'transitionDate' => '2026-01-01', 'method' => 'full-retrospective']
		);

		$catchUp = end($this->journal['lines']);
		$this->assertSame('3210', $catchUp['accountNumber']);
		$this->assertSame('credit', $catchUp['side']);
		$this->assertSame(150.0, (float)$catchUp['amount']);
		$totals = $this->journalTotals();
		$this->assertSame($totals['debit'], $totals['credit']);

	}//end testFullRetrospectiveCatchUpGoesToOpeningRetainedEarnings()

	/**
	 * A modified retrospective run whose entries do not balance is refused and posts nothing.
	 *
	 * @return void
	 */
	public function testUnbalancedModifiedRetrospectiveRunIsRefused(): void {
		$this->records->method('records')->willReturn([$this->lease()]);
		$this->records->expects($this->never())->method('postJournal');

		$this->expectException(DomainException::class);
		$this->postingWithUnbalancedWizard(method: 'modified-retrospective')->post(
			transition: ['administrationId' => 'adm-1', 'transitionDate' => '2026-01-01', 'method' => 'modified-retrospective']
		);

	}//end testUnbalancedModifiedRetrospectiveRunIsRefused()

	/**
	 * The action hands the record to the posting and returns what it returns.
	 *
	 * @return void
	 */
	public function testActionReturnsThePostedRecord(): void {
		$this->records->method('records')->willReturn([$this->lease()]);
		$action  = new PostLeaseTransitionAction(posting: $this->posting);
		$record  = ['id' => 't-3', 'administrationId' => 'adm-1', 'transitionDate' => '2026-01-01', 'method' => 'modified-retrospective'];

		$result = $action->execute(context: $this->contextWith(record: $record));

		$this->assertSame('journal-1', $result['journalEntryId']);
		$this->assertSame('t-3', $result['id']);

	}//end testActionReturnsThePostedRecord()

	/**
	 * A lifecycle context carrying the record as its object data.
	 *
	 * @param array<string,mixed> $record The record.
	 *
	 * @return LifecycleActionContext
	 */
	private function contextWith(array $record): LifecycleActionContext {
		return new LifecycleActionContext(objectData: $record, previousData: [], parameters: [], actionName: 'run');

	}//end contextWith()
}//end class
