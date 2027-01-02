## ADDED Requirements

### Requirement: The compliance report explains its result (REQ-SCHATKIST-012)

The compliance report saved on activation SHALL say why each failed rule failed, SHALL carry no score when no rule was evaluated, and SHALL NOT declare formulas that OpenRegister does not evaluate.

#### Scenario: A failed rule says why
@e2e exclude covered by tests/Unit/Lifecycle/ComplianceValidatorTest.php::testAFailedRuleCarriesAReasonPerRuleType (phpunit)

- **GIVEN** a treasury account that fails a compliance rule
- **WHEN** `CreateComplianceReportAction` saves the draft report on activation
- **THEN** that rule's entry in `criteriaResults` MUST carry a `reason` saying why it failed, next to its `status` and `evaluatedAt`
- **AND** an entry that passed MUST carry no `reason`.

#### Scenario: No rule applies
@e2e exclude covered by tests/Unit/Lifecycle/Action/CreateComplianceReportActionTest.php::testAReportWithoutRulesHasNoScoreAndSaysSo (phpunit)

- **GIVEN** an account for which no compliance rule applies
- **WHEN** the report is saved
- **THEN** `complianceScore` MUST be null, not 0.0 and not 100
- **AND** the report MUST carry an `evaluationNote` saying no rule was evaluated.

#### Scenario: The register declares no unevaluated formula
@e2e exclude covered by tests/Unit/Scenario/DeclarativeCalcRefsImperativeScenarioTest.php::testComplianceReportScoringStaysImperative (phpunit)

- **GIVEN** the register of the schatkistbankieren capability
- **WHEN** the `ComplianceReport` schema is read
- **THEN** it MUST carry no `x-openregister-calculations` formula for `complianceScore` or `criteriaResults`.
