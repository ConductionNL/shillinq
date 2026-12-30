<?php

/**
 * ReconciliationService: the difference rules of the parallel-run report.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Service\Import
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/administration-import-migration/spec.md#requirement-req-aim-013--a-reconciliation-report-shall-compare-trial-balances-per-period
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters

namespace OCA\Shillinq\Tests\Unit\Service\Import;

use OCA\Shillinq\Kernel\Contracts\TrialBalanceServiceInterface;
use OCA\Shillinq\Service\Import\ReconciliationService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * REQ-AIM-013.
 */
#[CoversClass(\OCA\Shillinq\Service\Import\ReconciliationService::class)]
final class ReconciliationServiceTest extends TestCase {

	/**
	 * The service over a trial balance with the given movements per account.
	 *
	 * @param array<string,array{0:float,1:float}> $movements Account => [debit, credit].
	 *
	 * @return ReconciliationService
	 */
	private function service(array $movements): ReconciliationService {
		$rows = [];
		foreach ($movements as $account => [$debit, $credit]) {
			$rows[] = ['accountNumber' => (string)$account, 'debitMovement' => $debit, 'creditMovement' => $credit];
		}

		$trialBalance = $this->createMock(TrialBalanceServiceInterface::class);
		$trialBalance->method('compute')->with('adm-1', '2026-11')->willReturn(['data' => $rows, 'total' => count($rows)]);

		return new ReconciliationService(trialBalance: $trialBalance);
	}//end service()

	/**
	 * REQ-AIM-013: balances that agree for every code read reconciled.
	 *
	 * @return void
	 */
	public function testAReconciledPeriod(): void {
		$service = $this->service(['1100' => [0.0, 50.0], '4000' => [50.0, 0.0], '8000' => [0.0, 121.0], '0500' => [0.0, 0.0]]);

		$report = $service->reconcile(['administrationId' => 'adm-1', 'periodId' => '2026-11'], ['1100' => -50.0, '4000' => 50, '8000' => '-121.00']);

		$this->assertSame('2026-11', $report['periodId']);
		$this->assertTrue($report['reconciled']);
		$this->assertSame(['1100', '4000', '8000'], array_column($report['rows'], 'code'), 'an unused account is not listed');
		$this->assertSame([0.0, 0.0, 0.0], array_column($report['rows'], 'difference'));

	}//end testAReconciledPeriod()

	/**
	 * A drift on one code, and codes found on one side only, are not reconciled.
	 *
	 * @return void
	 */
	public function testADriftAndOneSidedCodesAreShown(): void {
		$service = $this->service(['8000' => [0.0, 990.0], '9999' => [12.5, 0.0]]);

		$report = $service->reconcile(['administrationId' => 'adm-1', 'periodId' => '2026-11'], ['8000' => -1000.0, '1300' => 7.1]);

		$this->assertFalse($report['reconciled']);
		$this->assertSame(
			[
				['code' => '1300', 'side' => 'source-only', 'sourceBalance' => 7.1, 'shillinqBalance' => 0.0, 'difference' => 7.1],
				['code' => '8000', 'side' => 'both', 'sourceBalance' => -1000.0, 'shillinqBalance' => -990.0, 'difference' => -10.0],
				['code' => '9999', 'side' => 'shillinq-only', 'sourceBalance' => 0.0, 'shillinqBalance' => 12.5, 'difference' => -12.5],
			],
			$report['rows']
		);

	}//end testADriftAndOneSidedCodesAreShown()

	/**
	 * Cents are compared, so a float that is not exact in binary still reconciles.
	 *
	 * @return void
	 */
	public function testAmountsAreComparedInCents(): void {
		$service = new ReconciliationService(trialBalance: $this->createMock(TrialBalanceServiceInterface::class));

		$this->assertTrue($service->compare(['1100' => (int)round((0.1 + 0.2) * 100)], ['1100' => 30])['reconciled']);
		$this->assertSame(['reconciled' => true, 'rows' => []], $service->compare([], []));

	}//end testAmountsAreComparedInCents()
}//end class
