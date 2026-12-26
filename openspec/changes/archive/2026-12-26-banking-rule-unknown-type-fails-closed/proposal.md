# Proposal: banking-rule-unknown-type-fails-closed

## Why

`ComplianceValidator::evaluateRule()` answered "pass" for any rule type it has no check for (`transaction-limit`, `reporting-period`). A treasury account could be activated on a compliance rule that never ran. No seed rule uses those types today, so nothing that runs now changes; the change stops the next one from passing silently.

## What changes

- A rule whose type has no check fails, and the log names the rule and says its type has no check yet.
- A blocking rule of such a type blocks activation. A warning rule is logged as failed and does not block.
- Real checks for `transaction-limit` and `reporting-period` are separate work.

Source: ConductionNL/shillinq#1099. Story: ConductionNL/shillinq#4310.
