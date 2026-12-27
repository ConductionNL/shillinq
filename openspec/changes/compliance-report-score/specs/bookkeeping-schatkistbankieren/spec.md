## MODIFIED Requirements

### Requirement: REQ-SCHATKIST-006: `ComplianceReport` SHALL declare compliance snapshots with automated scoring and regulatory export

`complianceScore` and `criteriaResults` MUST be written when a treasury account is activated, from the same rule evaluation the activation guard uses (`ComplianceValidator`, the ADR-031 exception path): a rule's result depends on the account and cannot be declared as a calculation. Every active BankingRule of the administration MUST be evaluated; a failing rule MUST NOT stop the others. Each `criteriaResults` entry MUST carry `ruleNumber`, `ruleName`, `ruleType`, `passed`, `severity` and `reason` (null when the rule passed). `complianceScore` MUST be the share of passing rules as a percentage rounded to two decimals, and MUST be null when the administration has no active rules. No `ComplianceReportService.php` or `ComplianceScoringService.php` is added.

#### Scenario: The report carries each rule's result

- **GIVEN** an administration with three active banking rules, two of which a treasury account meets
- **WHEN** the account is activated and its compliance report is generated
- **THEN** `criteriaResults` lists the three rules with `passed`, `severity` and `reason`

#### Scenario: The report carries its score

- **GIVEN** the same report
- **WHEN** it is read
- **THEN** `complianceScore` is 66.67 (two of three active rules pass)

#### Scenario: No rules, no false score

- **GIVEN** an administration without active banking rules
- **WHEN** a report is generated
- **THEN** `criteriaResults` is empty and `complianceScore` is null
