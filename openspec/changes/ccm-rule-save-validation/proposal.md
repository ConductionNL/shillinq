# Proposal: a CCM rule is validated on save and a new rule starts disabled

## Why

The rule engine can validate a rule's logic, but nothing called it when a rule was saved, so a rule with an unknown operator was stored. A new custom rule also started enabled, so an untested rule could run against real postings.

## What changes

- A save precondition on `CcmRule` (`CcmRuleSaveGuard::ruleLogicIsValid`) refuses a rule whose `ruleLogic` the engine rejects.
- `CcmRule.enabled` defaults to false. The shipped seed rules all set `enabled` themselves, so none changes.
- `CcmRule` schema version 0.2.0, app version 0.6.0-beta.18.

## Out of scope

Trend analysis and SOX deficiencies in the audit-committee report (separate story).
