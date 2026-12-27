# Proposal: compliance-report-score

## Why

A treasurer reads a ComplianceReport to see why a treasury account passed or failed its compliance check. The schema declares `complianceScore` and `criteriaResults` as `x-openregister-calculations` with formula strings (`COUNT(... WHERE ...)`, `EVAL_ALL(...)`) that OpenRegister's calculation engine does not evaluate: the engine reads JSON-AST expressions over `@self`, `@ref` and `@aggregate` values. A rule's pass or fail is not a stored value of a BankingRule; it depends on the account (its IBAN, its siblings, its approval), so it cannot be folded by an aggregate either. Nothing writes a ComplianceReport today, so both fields stay empty.

## What changes

- `ComplianceValidator`, the activation guard's seam, gains `criteriaResults()` (every active rule evaluated, no short-circuit, each with `passed`, `severity` and a `reason` when it fails) and `complianceScore()` (passing share as a percentage with two decimals, null without rules).
- A lifecycle action, `GenerateComplianceReportAction`, runs on the TreasuryAccount `activate` transition and saves a draft ComplianceReport with both fields.
- The undeclarable `x-openregister-calculations` blocks on ComplianceReport are removed; the fields' descriptions say who writes them. `complianceScore` is nullable.

## Impact

- `lib/Lifecycle/ComplianceValidator.php`, `lib/Lifecycle/Action/GenerateComplianceReportAction.php`.
- `lib/Settings/shillinq_register.json`, `lib/Settings/register.d/bookkeeping-schatkistbankieren.json`.
- ADR-031: this is its exception path, a single guard seam instead of a declaration, no new service.
- Tracks ConductionNL/shillinq#4312 (source ConductionNL/shillinq#1096).
