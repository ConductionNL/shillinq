# Bounded catch-up holds the older missed periods

Story: ConductionNL/shillinq#4474. Spec: `openspec/specs/recurring-invoicing/spec.md` (REQ-RIN-004).

## Decision (refinement, 27 Dec 2026)

An auto-issue profile that missed several periods issues the newest missed period in the next
scheduled run. The older ones go into a `heldPeriods` array on the profile (billing period, period
start, period end, held at). `nextRunDate` moves past the newest, so later runs do not issue the
held periods. Issuing or skipping a held period removes it from the array; issuing creates the
invoice for that period.

## Tasks

- [x] Hold the older missed periods instead of advancing through them (`MissedPeriodHold`, called by `RecurringInvoiceGenerator::runScheduled`)
- [x] `heldPeriods` declared on the RecurringInvoiceProfile schema
- [x] Unit test for the run (`MissedPeriodHoldTest`)
- [x] Issue or skip one held period (`RecurringInvoiceGenerator::decideHeldPeriod`, `MissedPeriodHoldTest`)
- [x] A route for it, and the held periods shown on the profile detail with issue and skip actions
