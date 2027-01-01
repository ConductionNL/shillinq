## MODIFIED Requirements

### Requirement: REQ-SCHATKIST-006: `ComplianceReport` SHALL declare compliance snapshots with automated scoring and regulatory export

Each `criteriaResults` entry MUST carry a `reason`: a sentence saying why a rule failed, and null when the rule passed. `ComplianceReport` MUST NOT declare `x-openregister-calculations`; `CreateComplianceReportAction` writes `complianceScore` and `criteriaResults` from `ComplianceValidator`.

#### Scenario: The report carries each rule's result

- **GIVEN** an administration with active banking rules, one of which a treasury account fails
- **WHEN** the account is activated and its compliance report is generated
- **THEN** `criteriaResults` lists every rule with `status` and `reason`, and the failing rule's `reason` says why

#### Scenario: A passing rule has no reason

- **GIVEN** a rule the account meets
- **WHEN** the report is generated
- **THEN** that entry's `reason` is null
