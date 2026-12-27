# Tasks: compliance-report-score

- [x] Check whether OpenRegister's calculation engine evaluates the declared formulas on `ComplianceReport`; it does not (JSON-AST over `@self`, `@ref`, `@aggregate` only), and a rule's pass or fail is not a stored value an aggregate can fold
- [x] Fill the fields from the existing guard seam (`lib/Lifecycle/ComplianceValidator.php`): `criteriaResults()` and `complianceScore()`, written by `GenerateComplianceReportAction` on `activate`
- [x] Tests and the change: `tests/Unit/Lifecycle/ComplianceValidatorReportTest.php`, `tests/Unit/Lifecycle/Action/GenerateComplianceReportActionTest.php`
