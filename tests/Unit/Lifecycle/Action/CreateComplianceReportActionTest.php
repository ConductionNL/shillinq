<?php

/**
 * Create Compliance Report Action Test
 *
 * @category Tests
 * @package  OCA\Shillinq\Tests\Unit\Lifecycle\Action
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/bookkeeping-schatkistbankieren/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\Shillinq\Tests\Unit\Lifecycle\Action;

use DateTimeImmutable;
use OCA\Shillinq\Lifecycle\Action\CreateComplianceReportAction;
use PHPUnit\Framework\TestCase;

/**
 * The draft report written for an activated treasury account.
 *
 * @covers \OCA\Shillinq\Lifecycle\Action\CreateComplianceReportAction
 */
class CreateComplianceReportActionTest extends TestCase {

	/**
	 * The payload names the account and its administration and starts as a draft.
	 *
	 * @return void
	 */
	public function testTheReportIsADraftForTheAccount(): void {
		$account = ['id' => 'acc-1', 'accountNumber' => 'T1', 'administrationId' => 'adm-1'];
		$report  = CreateComplianceReportAction::reportFor(account: $account, now: new DateTimeImmutable('2026-12-28T07:30:00+00:00'));

		$this->assertSame('CR-T1-20261228073000', $report['reportNumber']);
		$this->assertSame('2026-12', $report['reportPeriod']);
		$this->assertSame('2026-12-28T07:30:00+00:00', $report['generatedAt']);
		$this->assertSame('draft', $report['status']);
		$this->assertSame('adm-1', $report['administrationId']);
		$this->assertSame('acc-1', $report['treasuryAccountId']);
	}//end testTheReportIsADraftForTheAccount()

	/**
	 * An account without a number is named by its id.
	 *
	 * @return void
	 */
	public function testTheReportNumberFallsBackToTheAccountId(): void {
		$account = ['id' => 'acc-9', 'administrationId' => 'adm-1'];
		$report  = CreateComplianceReportAction::reportFor(account: $account, now: new DateTimeImmutable('2026-01-02T03:04:05+00:00'));

		$this->assertSame('CR-acc-9-20260102030405', $report['reportNumber']);
	}//end testTheReportNumberFallsBackToTheAccountId()
}//end class
