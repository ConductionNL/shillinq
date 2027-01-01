# Compliance report: a reason per failed rule

## Why
The compliance report written on activation (CreateComplianceReportAction) lists each rule as pass or fail, but not why a rule failed. A treasurer cannot see what to fix. The register also still declares `x-openregister-calculations` on ComplianceReport, which OpenRegister does not evaluate and which main's action replaced.

## What changes
- `ComplianceValidator::criteriaResults()` adds a `reason` to every entry: a sentence for a failing rule, null for a passing one.
- The unevaluated `x-openregister-calculations` block is removed from ComplianceReport, and the schema descriptions say the action writes the fields.

## Out of scope
No second action. The score stays as main computes it (100 when no rules apply).
