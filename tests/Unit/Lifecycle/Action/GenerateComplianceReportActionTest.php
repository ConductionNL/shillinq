<?php

/**
 * Tests for GenerateComplianceReportAction.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\Shillinq\Tests\Unit\Lifecycle\Action
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/compliance-report-score/specs/bookkeeping-schatkistbankieren/spec.md
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Lifecycle\Action;

use DateTimeImmutable;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\OpenRegister\Lifecycle\LifecycleActionContext;
use OCA\Shillinq\Lifecycle\Action\GenerateComplianceReportAction;
use OCA\Shillinq\Lifecycle\ComplianceValidator;
use OCP\IAppConfig;
use PHPUnit\Framework\TestCase;

/**
 * The report an activation writes.
 */
class GenerateComplianceReportActionTest extends TestCase {

	/**
	 * Two of three rules pass.
	 *
	 * @return list<array<string,mixed>>
	 */
	private function results(): array {
		return [
			['ruleNumber' => 'BR-001', 'ruleName' => 'IBAN format', 'ruleType' => 'iban-format', 'passed' => true, 'severity' => 'blocking', 'reason' => null],
			['ruleNumber' => 'BR-002', 'ruleName' => 'Approval', 'ruleType' => 'approval-required', 'passed' => true, 'severity' => 'blocking', 'reason' => null],
			['ruleNumber' => 'BR-003', 'ruleName' => 'One per IBAN', 'ruleType' => 'segregation', 'passed' => false, 'severity' => 'warning', 'reason' => 'Another treasury account in the administration has the same IBAN.'],
		];
	}//end results()

	/**
	 * The action over a validator that returns the given results.
	 *
	 * @param list<array<string,mixed>> $results    What criteriaResults returns.
	 * @param ObjectServiceInterface    $objectService The store.
	 *
	 * @return GenerateComplianceReportAction
	 */
	private function action(array $results, ObjectServiceInterface $objectService): GenerateComplianceReportAction {
		$validator = $this->createMock(originalClassName: ComplianceValidator::class);
		$validator->method('criteriaResults')->willReturn($results);
		$validator->method('complianceScore')->willReturnCallback(
			static fn (array $given): ?float => ($given === [] ? null : 66.67)
		);
		$appConfig = $this->createMock(originalClassName: IAppConfig::class);
		$appConfig->method('getValueString')->willReturn('shillinq');

		return new GenerateComplianceReportAction(validator: $validator, objectService: $objectService, appConfig: $appConfig);
	}//end action()

	/**
	 * The report carries the account, the period, the draft status, the results and the score.
	 *
	 * @return void
	 */
	public function testTheReportCarriesResultsAndScore(): void {
		$action = $this->action(results: $this->results(), objectService: $this->createMock(originalClassName: ObjectServiceInterface::class));
		$report = $action->report(
			account: ['id' => 'acct-001', 'administrationId' => 'adm-1'],
			now: new DateTimeImmutable('2026-12-27T21:30:00+00:00')
		);

		self::assertSame('CR-20261227-213000-acct-001', $report['reportNumber']);
		self::assertSame('2026-12', $report['reportPeriod']);
		self::assertSame('2026-12-27T21:30:00+00:00', $report['generatedAt']);
		self::assertSame('acct-001', $report['treasuryAccountId']);
		self::assertSame('adm-1', $report['administrationId']);
		self::assertSame('draft', $report['status']);
		self::assertSame($this->results(), $report['criteriaResults']);
		self::assertSame(66.67, $report['complianceScore']);
	}//end testTheReportCarriesResultsAndScore()

	/**
	 * Without rules the report has no results and a null score, never 0.
	 *
	 * @return void
	 */
	public function testNoRulesGiveANullScore(): void {
		$action = $this->action(results: [], objectService: $this->createMock(originalClassName: ObjectServiceInterface::class));
		$report = $action->report(account: ['id' => 'acct-001', 'administrationId' => 'adm-1'], now: new DateTimeImmutable());

		self::assertSame([], $report['criteriaResults']);
		self::assertNull($report['complianceScore']);
	}//end testNoRulesGiveANullScore()

	/**
	 * Executing saves one ComplianceReport in the app's register and returns the account unchanged.
	 *
	 * @return void
	 */
	public function testExecuteSavesOneReportAndReturnsTheAccount(): void {
		$saved = [];
		$objectService = $this->createMock(originalClassName: ObjectServiceInterface::class);
		$objectService->expects(self::once())->method('saveObject')->willReturnCallback(
			function (array $object, ObjectSaveOptions $options) use (&$saved) {
				$saved = ['object' => $object, 'register' => $options->target->register, 'schema' => $options->target->schema];
				return $this->createStub(originalClassName: \OCA\OpenRegister\Contract\ObjectEntityInterface::class);
			}
		);
		$account = ['id' => 'acct-001', 'administrationId' => 'adm-1', 'lifecycleState' => 'active'];

		$returned = $this->action(results: $this->results(), objectService: $objectService)
			->execute(new LifecycleActionContext(objectData: $account, previousData: [], parameters: [], actionName: GenerateComplianceReportAction::class));

		self::assertSame($account, $returned);
		self::assertSame('shillinq', $saved['register']);
		self::assertSame('ComplianceReport', $saved['schema']);
		self::assertSame('acct-001', $saved['object']['treasuryAccountId']);
		self::assertSame(66.67, $saved['object']['complianceScore']);
	}//end testExecuteSavesOneReportAndReturnsTheAccount()
}//end class
