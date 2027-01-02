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
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Lifecycle\LifecycleActionContext;
use OCA\Shillinq\Kernel\Contracts\RegisterLocationInterface;
use OCA\Shillinq\Lifecycle\Action\CreateComplianceReportAction;
use OCA\Shillinq\Lifecycle\ComplianceValidator;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The draft report written for an activated treasury account.
 */
#[CoversClass(\OCA\Shillinq\Lifecycle\Action\CreateComplianceReportAction::class)]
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

	/**
	 * The score is the share of passing rules, and no rules at all means no score.
	 *
	 * @return void
	 */
	public function testTheScoreIsTheShareOfPassingRules(): void {
		$results = [['status' => 'pass'], ['status' => 'fail'], ['status' => 'pass']];

		$this->assertSame(66.67, CreateComplianceReportAction::scoreOf(criteriaResults: $results));
		$this->assertNull(CreateComplianceReportAction::scoreOf(criteriaResults: []));
		$this->assertSame(0.0, CreateComplianceReportAction::scoreOf(criteriaResults: [['status' => 'fail']]));
	}//end testTheScoreIsTheShareOfPassingRules()

	/**
	 * A report for an account no rule applies to has no score, and says no rule was evaluated.
	 *
	 * @return void
	 */
	public function testAReportWithoutRulesHasNoScoreAndSaysSo(): void {
		$base   = ['reportNumber' => 'CR-1', 'status' => 'draft'];
		$report = CreateComplianceReportAction::withResults(report: $base, criteriaResults: []);

		$this->assertNull($report['complianceScore']);
		$this->assertSame([], $report['criteriaResults']);
		$this->assertSame('No compliance rule applies to this account, so no rule was evaluated and there is no score.', $report['evaluationNote']);

		$scored = CreateComplianceReportAction::withResults(report: $base, criteriaResults: [['status' => 'pass']]);
		$this->assertSame(100.0, $scored['complianceScore']);
		$this->assertArrayNotHasKey('evaluationNote', $scored);
	}//end testAReportWithoutRulesHasNoScoreAndSaysSo()

	/**
	 * The report carries the results and the score computed from them.
	 *
	 * @return void
	 */
	public function testTheReportCarriesTheResultsAndTheScore(): void {
		$results = [['ruleNumber' => 'R1', 'status' => 'pass'], ['ruleNumber' => 'R2', 'status' => 'fail']];
		$base    = CreateComplianceReportAction::reportFor(account: ['id' => 'a'], now: new DateTimeImmutable('2026-01-02T03:04:05+00:00'));
		$report  = CreateComplianceReportAction::withResults(report: $base, criteriaResults: $results);

		$this->assertSame($results, $report['criteriaResults']);
		$this->assertSame(50.0, $report['complianceScore']);
	}//end testTheReportCarriesTheResultsAndTheScore()

	/**
	 * Scenario: Compliance score is auto-calculated from passing rules.
	 *
	 * Five rules, four pass and one fails: the score is 80, all five rules are listed in order
	 * with their outcome, and the report is still a draft.
	 *
	 * @return void
	 */
	public function testFourPassingRulesOutOfFiveScoreEightyAndListAllFive(): void {
		$results = [
			['ruleNumber' => 'R1', 'status' => 'pass'],
			['ruleNumber' => 'R2', 'status' => 'pass'],
			['ruleNumber' => 'R3', 'status' => 'fail'],
			['ruleNumber' => 'R4', 'status' => 'pass'],
			['ruleNumber' => 'R5', 'status' => 'pass'],
		];
		$base   = CreateComplianceReportAction::reportFor(account: ['id' => 'a'], now: new DateTimeImmutable('2026-01-02T03:04:05+00:00'));
		$report = CreateComplianceReportAction::withResults(report: $base, criteriaResults: $results);

		$this->assertSame(80.0, $report['complianceScore']);
		$this->assertSame($results, $report['criteriaResults']);
		$this->assertSame('draft', $report['status']);
	}//end testFourPassingRulesOutOfFiveScoreEightyAndListAllFive()

	/**
	 * The rules are evaluated before the service is scoped to ComplianceReport, because the
	 * validator scopes the same shared service to BankingRule; the report is saved under its own schema.
	 *
	 * @return void
	 */
	public function testTheReportIsSavedUnderItsOwnSchemaAfterTheRulesAreEvaluated(): void {
		$calls = [];

		$validator = $this->createMock(ComplianceValidator::class);
		$validator->method('criteriaResults')->willReturnCallback(
			function () use (&$calls): array {
				$calls[] = 'evaluate';
				return [['ruleNumber' => 'R1', 'status' => 'pass']];
			}
		);

		$objects = $this->createMock(ObjectServiceInterface::class);
		$objects->method('setRegister')->willReturnCallback(function () use (&$calls, $objects) {
			$calls[] = 'register';
			return $objects;
		});
		$objects->method('setSchema')->willReturnCallback(function (string|int $schema) use (&$calls, $objects) {
			$calls[] = 'schema:'.$schema;
			return $objects;
		});
		$saved = [];
		$objects->method('saveObject')->willReturnCallback(function (array $object) use (&$calls, &$saved) {
			$calls[] = 'save';
			$saved   = $object;
			return $this->createMock(\OCA\OpenRegister\Contract\ObjectEntityInterface::class);
		});

		$location = $this->createMock(RegisterLocationInterface::class);
		$location->method('getRegisterSlug')->willReturn('shillinq');

		$account = ['id' => 'acc-1', 'accountNumber' => 'T1', 'administrationId' => 'adm-1'];
		$result  = (new CreateComplianceReportAction($objects, $location, $validator))->execute(
			new LifecycleActionContext(objectData: $account, previousData: [], parameters: [], actionName: 'x')
		);

		$this->assertSame($account, $result);
		$this->assertSame(['evaluate', 'register', 'schema:ComplianceReport', 'save'], $calls);
		$this->assertSame(100.0, $saved['complianceScore']);
		$this->assertSame('pass', $saved['criteriaResults'][0]['status']);
	}//end testTheReportIsSavedUnderItsOwnSchemaAfterTheRulesAreEvaluated()
}//end class
