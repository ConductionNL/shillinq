# Design: prepaid-hour-bundles

## D1. Extend RetainerPool, do not add a schema

A strippenkaart draws down by time entry exactly like a retainer pool (`RetainerDrawdown`, `drawnHours`). A separate `PrepaidCard` schema would duplicate the drawdown, its aggregation and its audit trail. One `poolKind` field keeps one consumption model; the periodic-only parts (rollover, true-up) simply do not apply to a prepaid pool.

## D2. Hours are the unit, price is optional

The source of the first data set (Jira) records hours bought and no price. A prepaid pool therefore counts in hours (`purchasedHours`, `RetainerDrawdown.hoursOrAmount`), and a bundle's `price` is optional. When a price is known the pool's `poolAmount` can still carry the money value.

## D3. Bundles are a list on the pool

A top-up adds a bundle to the pool and its hours to `purchasedHours`. Keeping the bundles on the pool (not as their own schema) is enough for the history the card needs (what was bought when) and keeps the balance a single read. `validUntil` per bundle records validity where a contract has it; expiry handling is not automated in this change.

## D4. Balance and low-balance signal

remaining = `purchasedHours` - `drawnHours` (the existing aggregation over materialized drawdowns). The pool is "low" when remaining <= `lowBalanceThresholdHours`; the pool detail page shows that as a status badge. `openingBalanceHours` records what a migration carried over; it is informational because the drawdowns of the source system are imported too.

## D5. Required fields relaxed in the schema, kept in the spec

OpenRegister's JSON Schema `required` cannot depend on `poolKind`, and fragments merge `required` lists by concatenation, so the relaxation is made in `retainer-billing-engine.json` itself. REQ-RETN-001 still requires the period, amount and rate for a periodic pool.

## D6. The balance is materialised from an aggregate-reference

`remainingHours` and `lowBalance` are `x-openregister-calculations` on RetainerPool over an `x-openregister-aggregate-refs.drawnHours` (sum of `hoursOrAmount` of the pool's materialized drawdowns, filtered on `@self.id`). That keeps the logic in the schema (ADR-031) and makes both fields filterable and sortable on the index. Like every aggregate-reference it is a save-time snapshot: OpenRegister re-saves the readers of a `@ref` when the referenced object changes, not the readers of an aggregate. So the balance moves when the pool is saved (the drawdown writer of task 3.1 does that) or when `occ openregister:rematerialise-calculations shillinq RetainerPool` runs. A live refresh of aggregate readers belongs in OpenRegister, for every app.

ADRs: 022 (aggregations, not services), 031 (schema-declared logic), 037 (register fragments), 107 (hours live in humaniq; shillinq consumes them).
