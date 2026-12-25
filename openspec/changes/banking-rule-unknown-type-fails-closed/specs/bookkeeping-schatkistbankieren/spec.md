## ADDED Requirements

### Requirement: A banking rule without a check fails closed (REQ-SCHATKIST-011)

An active `BankingRule` (REQ-SCHATKIST-003) whose `ruleType` the validator has no check for (`transaction-limit`, `reporting-period`) SHALL fail when a `TreasuryAccount` in its administration is evaluated for activation. The log SHALL name the rule and say its rule type has no check yet. A failed rule of `severity` `blocking` SHALL block activation; a failed rule of any other severity SHALL be logged and SHALL NOT block it.

#### Scenario: A rule type without a check fails closed
@e2e exclude covered by tests/Unit/Lifecycle/ComplianceValidatorTest.php::testABlockingRuleTypeWithoutACheckBlocksActivation (phpunit)

- GIVEN an active blocking `BankingRule` with `ruleType` `transaction-limit` or `reporting-period`
- WHEN a `TreasuryAccount` in its administration is evaluated for activation
- THEN the rule fails, activation is blocked, and the log names the rule and says its rule type has no check yet

#### Scenario: A non-blocking rule of such a type does not block
@e2e exclude covered by tests/Unit/Lifecycle/ComplianceValidatorTest.php::testAWarningRuleTypeWithoutACheckDoesNotBlock (phpunit)

- GIVEN the same rule with `severity` `warning`
- WHEN the account is evaluated
- THEN the rule is logged as failed, and activation is not blocked by it
