<?php

/**
 * Tests for the report half of ComplianceValidator: every rule's result and the score.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\Shillinq\Tests\Unit\Lifecycle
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

namespace OCA\Shillinq\Tests\Unit\Lifecycle;

use OCA\Shillinq\AppInfo\Application;
use OCA\Shillinq\Lifecycle\ComplianceValidator;
use OCA\Shillinq\Tests\Unit\Service\Support\DuckObjectServiceAdapter;
use OCP\IAppConfig;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Scenarios of the compliance-report-score change.
 */
class ComplianceValidatorReportTest extends TestCase {

	/**
	 * Three active rules; the account meets the IBAN and approval rules and fails the segregation rule.
	 *
	 * @return list<array<string,mixed>>
	 */
	private function threeRules(): array {
		return [
			[
				'ruleNumber' => 'BR-001',
				'name' => 'IBAN format',
				'ruleType' => 'iban-format',
				'severity' => 'blocking',
				'isActive' => true,
				'evaluationCriteria' => ['pattern' => '^NL[0-9]{2}[A-Z]{4}[0-9]{10}$'],
			],
			[
				'ruleNumber' => 'BR-002',
				'name' => 'Treasurer approval',
				'ruleType' => 'approval-required',
				'severity' => 'blocking',
				'isActive' => true,
				'evaluationCriteria' => ['requiresTreasurerApproval' => true],
			],
			[
				'ruleNumber' => 'BR-003',
				'name' => 'One account per IBAN',
				'ruleType' => 'segregation',
				'severity' => 'warning',
				'isActive' => true,
				'evaluationCriteria' => ['checkDuplicates' => true],
			],
		];
	}//end threeRules()

	/**
	 * The validator over a store holding the given rules and treasury accounts.
	 *
	 * @param list<array<string,mixed>> $rules    BankingRule rows.
	 * @param list<array<string,mixed>> $accounts TreasuryAccount rows.
	 *
	 * @return ComplianceValidator
	 */
	private function validator(array $rules, array $accounts = []): ComplianceValidator {
		$appConfig = $this->createMock(originalClassName: IAppConfig::class);
		$appConfig->method('getValueString')
			->with(Application::APP_ID, 'register', 'shillinq')
			->willReturn('shillinq');

		$store = new class($rules, $accounts) {

			private string $schema = '';

			/**
			 * @param list<array<string,mixed>> $rules    BankingRule rows.
			 * @param list<array<string,mixed>> $accounts TreasuryAccount rows.
			 */
			public function __construct(private readonly array $rules, private readonly array $accounts) {
			}//end __construct()

			public function setRegister(string $register): static {
				return $this;
			}//end setRegister()

			public function setSchema(string $schema): static {
				$this->schema = $schema;
				return $this;
			}//end setSchema()

			/**
			 * @param array<string,mixed> $params Ignored.
			 *
			 * @return list<array<string,mixed>>
			 */
			public function findAll(array $params = []): array {
				if ($this->schema === 'TreasuryAccount') {
					return $this->accounts;
				}

				return $this->rules;
			}//end findAll()
		};

		return new ComplianceValidator(
			appConfig: $appConfig,
			logger: $this->createMock(originalClassName: LoggerInterface::class),
			objectService: new DuckObjectServiceAdapter($store),
		);
	}//end validator()

	/**
	 * The account under test, approved, with a valid Dutch IBAN.
	 *
	 * @return array<string,mixed>
	 */
	private function account(): array {
		return [
			'id' => 'acct-001',
			'iban' => 'NL91ABNA0417164300',
			'administrationId' => 'adm-1',
			'approvalStatus' => 'approved',
		];
	}//end account()

	/**
	 * Scenario: The report carries each rule's result.
	 *
	 * @return void
	 */
	public function testEveryActiveRuleHasAResultWithPassedSeverityAndReason(): void {
		$sibling = ['id' => 'acct-002', 'iban' => 'NL91ABNA0417164300', 'administrationId' => 'adm-1'];
		$results = $this->validator(rules: $this->threeRules(), accounts: [$this->account(), $sibling])
			->criteriaResults(account: $this->account());

		self::assertSame(['BR-001', 'BR-002', 'BR-003'], array_column($results, 'ruleNumber'));
		self::assertSame([true, true, false], array_column($results, 'passed'));
		self::assertSame(['blocking', 'blocking', 'warning'], array_column($results, 'severity'));
		self::assertSame('One account per IBAN', $results[2]['ruleName']);
		self::assertSame('segregation', $results[2]['ruleType']);
		self::assertNull($results[0]['reason']);
		self::assertSame('Another treasury account in the administration has the same IBAN.', $results[2]['reason']);
	}//end testEveryActiveRuleHasAResultWithPassedSeverityAndReason()

	/**
	 * A failing first rule does not stop the others from being evaluated.
	 *
	 * @return void
	 */
	public function testAFailingRuleDoesNotStopTheRest(): void {
		$account = array_merge($this->account(), ['iban' => 'not-an-iban', 'approvalStatus' => 'pending']);
		$results = $this->validator(rules: $this->threeRules(), accounts: [$account])->criteriaResults(account: $account);

		self::assertCount(3, $results);
		self::assertSame([false, false, true], array_column($results, 'passed'));
		self::assertSame('The IBAN does not match the pattern the rule requires.', $results[0]['reason']);
		self::assertSame("The account needs a treasurer's approval it does not have.", $results[1]['reason']);
	}//end testAFailingRuleDoesNotStopTheRest()

	/**
	 * A rule type without a check fails with a reason that says so.
	 *
	 * @return void
	 */
	public function testAnUncheckedRuleTypeFailsWithItsReason(): void {
		$rule = ['ruleNumber' => 'BR-009', 'name' => 'Future check', 'ruleType' => 'balance-cap', 'isActive' => true];
		$results = $this->validator(rules: [$rule])->criteriaResults(account: $this->account());

		self::assertFalse($results[0]['passed']);
		self::assertSame('blocking', $results[0]['severity']);
		self::assertSame('This rule type has no check yet, so the rule fails.', $results[0]['reason']);
	}//end testAnUncheckedRuleTypeFailsWithItsReason()

	/**
	 * Scenario: The report carries its score (two of three rules pass).
	 *
	 * @return void
	 */
	public function testTwoOfThreeRulesScore6667(): void {
		$sibling = ['id' => 'acct-002', 'iban' => 'NL91ABNA0417164300', 'administrationId' => 'adm-1'];
		$validator = $this->validator(rules: $this->threeRules(), accounts: [$this->account(), $sibling]);

		self::assertSame(66.67, $validator->complianceScore(results: $validator->criteriaResults(account: $this->account())));
	}//end testTwoOfThreeRulesScore6667()

	/**
	 * Scenario: No rules, no false score.
	 *
	 * @return void
	 */
	public function testNoRulesGiveNoResultsAndANullScore(): void {
		$validator = $this->validator(rules: []);
		$results = $validator->criteriaResults(account: $this->account());

		self::assertSame([], $results);
		self::assertNull($validator->complianceScore(results: $results));
	}//end testNoRulesGiveNoResultsAndANullScore()

	/**
	 * An account without an administration has no rules to report on.
	 *
	 * @return void
	 */
	public function testAnAccountWithoutAdministrationHasNoResults(): void {
		$account = array_merge($this->account(), ['administrationId' => '']);

		self::assertSame([], $this->validator(rules: $this->threeRules())->criteriaResults(account: $account));
	}//end testAnAccountWithoutAdministrationHasNoResults()

	/**
	 * Every rule passing scores 100.
	 *
	 * @return void
	 */
	public function testAllPassingScores100(): void {
		$validator = $this->validator(rules: $this->threeRules(), accounts: [$this->account()]);

		self::assertSame(100.0, $validator->complianceScore(results: $validator->criteriaResults(account: $this->account())));
	}//end testAllPassingScores100()
}//end class
