# Proposal: balance-sheet-published-state

## Why
The `register.d/bookkeeping-titel-9-jaarrekening.json` fragment is the only place BalanceSheet is defined (the legacy copy with its lifecycle went in v0.7.8), and its `status` enum held only `draft` and `final`. Creating a sheet with status `published` was refused, so the publish transition of REQ-FS-003 had nothing to land on and a published sheet could not be protected. Story ConductionNL/shillinq#4978.

## What changes
- `status` holds `draft`, `final`, `published` and `archived`; the schema is version 0.2.0.
- The schema declares the lifecycle: `finalise` (draft to final), `publish` (final to published) and `archive` (published to archived).
- The schema declares the refusal as an `x-openregister-validations` rule with `"on": "update"` that reads `$before` and `$after`, which is where OpenRegister enforces it (the lifecycle's own `validations` block only describes it): while the current status is `published`, a change of any field (or of the status to anything but `archived`) is refused with "immutable published statement". Audit metadata is not a schema field, so it is not touched.

## Decision
The four-state enum wins over the two-state one: design D2 ties draft and final to the annual report, and published and archived follow it. They do not contradict.

## Out of scope
A PHP guard. The declarative `validations.onUpdate` condition is the same mechanism the Location schema uses for its immutable code.
