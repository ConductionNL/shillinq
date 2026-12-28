# segregation-control-real-check Specification

**Status**: done
**Scope**: shillinq
**OpenSpec changes**:
- segregation-control-real-check (2026-07-14, archived)

## Purpose

Fixes a fabricated compliance-control result: `ComplianceValidator::
evaluateRule()` hardcoded `'segregation' => true` for the `segregation`-type
`BankingRule` criterion evaluated on every `TreasuryAccount` `activate`/
`monitor`/`reactivate` lifecycle transition (REQ-SCHATKIST-005). Per
REQ-SCHATKIST-003/-010 and the register.d precondition text
(`lib/Settings/register.d/bookkeeping-schatkistbankieren.json:208`),
`segregation` means no other `TreasuryAccount` within the same
administration may share this account's IBAN — a real, seeded, blocking
criterion that was previously never actually checked. See
`openspec/changes/archive/2026-07-14-segregation-control-real-check/design.md`
for the full evidence trail and design rationale.

## Requirements

### Requirement: REQ-SCR-001: The segregation BankingRule criterion MUST be evaluated against real TreasuryAccount data, never fabricated

`ComplianceValidator::evaluateRule()` MUST NOT return a hardcoded result for
`ruleType=segregation`. It MUST delegate to a real check that queries
`TreasuryAccount` records in the account's `administrationId` and determines
whether another account shares its IBAN.

#### Scenario: The segregation arm no longer hardcodes true
- **GIVEN** `lib/Lifecycle/ComplianceValidator.php`
- **WHEN** `evaluateRule()`'s `match` statement is inspected
- **THEN** the `'segregation'` arm MUST call a real evaluation method, not a literal `true`

@e2e exclude: backend-only lifecycle-guard business logic with no dedicated UI surface to drive; covered by PHPUnit unit tests exercising the real evaluation method plus a source-inspection assertion. Proven by tests/Unit/Lifecycle/ComplianceValidatorTest.php::testTheSegregationArmCallsARealEvaluationMethodAndIsNotALiteralTrue (phpunit)

### Requirement: REQ-SCR-002: The segregation check MUST report an honest pass, fail, or indeterminate result — never a fabricated pass

The segregation check MUST return one of three honest results for a given `TreasuryAccount` and its administration's active `BankingRule` records:
- **fail** (deny) when another `TreasuryAccount` in the same
  `administrationId` has the same `iban`, logging the conflicting
  account id(s), the IBAN, and the administration.
- **pass** (allow) when no other `TreasuryAccount` in the
  administration shares the IBAN, or when `evaluationCriteria.
  checkDuplicates` is explicitly `false`.
- **indeterminate**, logged distinctly from a fail/violation, and
  fail-closed (deny) when the account has no IBAN/administrationId to check
  against, or when the underlying `TreasuryAccount` lookup fails — never a
  pass.

#### Scenario: Duplicate IBAN within the same administration is rejected
- **GIVEN** a `TreasuryAccount` with IBAN `NL91ABNA0417164300` already exists in administration `adm-1`
- **AND** a `BankingRule` with `ruleType=segregation`, `severity=blocking`, `evaluationCriteria: { checkDuplicates: true }` is active for `adm-1`
- **WHEN** a second `TreasuryAccount` with the same IBAN in the same administration attempts the `activate` transition
- **THEN** `ComplianceValidator::isCompliant()` MUST return `false`
- **AND** the denial MUST be logged with both account references, the IBAN, and the administration

@e2e exclude covered by tests/Unit/Lifecycle/ComplianceValidatorTest.php::testTheDuplicateIbanDenialIsLoggedWithBothAccountsTheIbanAndTheAdministration (phpunit)

#### Scenario: No duplicate IBAN passes
- **GIVEN** the same active `segregation` `BankingRule`
- **AND** no other `TreasuryAccount` in the administration shares this account's IBAN
- **WHEN** the account attempts the `activate` transition
- **THEN** `ComplianceValidator::isCompliant()` MUST return `true` for this criterion

@e2e exclude covered by tests/Unit/Lifecycle/ComplianceValidatorTest.php::testSegregationRulePassesWhenNoDuplicateIban (phpunit)

#### Scenario: Missing data or a lookup failure is indeterminate, not a pass
- **GIVEN** the same active `segregation` `BankingRule`
- **AND** either the account under evaluation has no `iban`, or the `TreasuryAccount` lookup throws
- **WHEN** the account attempts the `activate` transition
- **THEN** `ComplianceValidator::isCompliant()` MUST return `false`
- **AND** the log entry MUST be distinguishable from a genuine duplicate-IBAN violation (labelled "indeterminate")

@e2e exclude: backend-only compliance-control logic, no dedicated UI surface; covered by PHPUnit unit tests proving the bad path (duplicate), the good path (no duplicate), and both no-data paths (missing IBAN, lookup failure).

### Requirement: REQ-SCR-003: Other hardcoded/always-true results in ComplianceValidator and sibling validators MUST be surfaced, not silently fixed out-of-scope

This change MUST perform a sweep of `ComplianceValidator.php` and sibling `*Validator.php`/`lib/Standards/`/`lib/Service/*Compliance*` files for other fabricated always-true results and report any finding, without silently bundling an unrelated fix into this change.

#### Scenario: The default-arm fabrication for unimplemented ruleTypes is filed, not fixed here
- **GIVEN** a `BankingRule` whose `ruleType` has no check yet (`transaction-limit` or `reporting-period`, declared in the REQ-SCHATKIST-003 enum)
- **WHEN** `ComplianceValidator::isCompliant()` evaluates it
- **THEN** the rule MUST fail closed, not pass: `evaluateRule()`'s `default` arm calls `failUncheckedRuleType()`, which returns `false`
- **AND** a warning naming the rule number and rule type MUST be logged

@e2e exclude: backend-only compliance-control logic, no UI surface; proven by tests/Unit/Lifecycle/ComplianceValidatorTest.php::testARuleTypeWithoutACheckFailsClosedAndIsLogged (phpunit)


## Notes

- Functiescheiding (segregation-of-duties in the preparer≠approver sense)
  is a separate, already-real concept in this app under
  `bookkeeping-ccm-rule-engine` (REQ-CCM-005, `CcmSegregationMatrix`) and is
  not touched by this change.
- shillinq#442 tracks the sibling `default => true` fabrication for
  `transaction-limit`/`reporting-period` ruleTypes, explicitly out of scope
  here.
