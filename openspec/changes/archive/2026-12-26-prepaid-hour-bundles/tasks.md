# Tasks: prepaid-hour-bundles

## 1. Schema

- [x] 1.1 `register.d/prepaid-hour-bundles.json`: `poolKind`, `purchasedHours`, `bundles[]`, `openingBalanceHours`, `lowBalanceThresholdHours`, `externalReference` on `RetainerPool`.
- [x] 1.2 `retainer-billing-engine.json`: drop `periodEnd`, `poolAmount`, `retainerRate` from `RetainerPool.required` and `drawdownRate`, `drawdownAmount` from `RetainerDrawdown.required`; both schemas to 0.2.0.
- [x] 1.3 Move `<version>` and record the register versions (`tests/fixtures/register-versions.lock.json`).
- [x] 1.4 PHPUnit: the fragment declares the prepaid fields and a prepaid pool validates without end date or price.

## 2. Balance

- [x] 2.1 Pool detail: remaining hours for a prepaid pool (`purchasedHours` - `drawnHours`) and the low-balance badge (REQ-RETN-014).
  - `remainingHours` and `lowBalance` are materialised calculations on RetainerPool over the `drawnHours` aggregate-reference (design D6); the detail shows kind, purchased, remaining, the low-balance badge, threshold, opening balance and external reference. PHPUnit: `PrepaidHourBundlesFragmentTest::testTheBalanceFollowsTheScenarios`; the expressions were also run through OpenRegister's own `CalculationEvaluator` (5 / low, -2, 40, null for a periodic pool).
  - The pool detail's Drawdowns list filtered on `@object.poolId` (the business key), while the drawdown's `poolId` is the pool's OpenRegister id (the guard and the import both say so): it now filters on `@objectId`.
- [x] 2.2 Pool index: a `poolKind` filter and a remaining-hours column (plus a low-balance filter and a Kind column).

## 3. Draw-down from humaniq

- [x] 3.0 `RetainerGuard`: a prepaid pool activates without a period (client required, no overlap check) and a drawdown on a prepaid pool materialises in hours without a rate or an amount. Before this, `activate` refused every pool without `periodEnd` and `materialize` every drawdown without both figures, so no prepaid pool could be drawn down through its lifecycle.
- [x] 3.1 An approved humaniq time entry on a client or project with an active prepaid pool materialises a `RetainerDrawdown` (REQ-RETN-002 applies unchanged; confirm the drawdown listener selects prepaid pools without a period end).
  - FINDING (24 Dec 2026): shillinq has no such listener today. `RetainerDrawdown`'s description names a "TimeEntry create lifecycle hook", but nothing in `lib/` writes a drawdown; the only writer is the historic import. Building it is the open part of this task: on humaniq's approved time entry, find the client's (and project's) active pool, prefer a periodic pool whose period holds the date, else the active prepaid pool, and write the drawdown (hours only for a prepaid pool). The writer should also save the pool afterwards so its materialised balance (design D6) moves with it.
  - Built 24 Dec 2026 (decision coordinator 04:11:45Z: match order project pool, then the pipelinq client's single pool; more than one or none = nothing, logged): `PrepaidDrawdownListener` on humaniq `TimeEntry` create/update/delete, `PrepaidDrawdownWriter` (one materialized drawdown per entry, hours only, `DRW-<entry>`; reversed on un-approve or delete; the pool is saved again after each so its D6 balance moves), `PrepaidPoolMatcher`, and the match rules as configuration in `register.d/prepaid-hour-bundles.json` (`x-shillinq-drawdown-sources`, read by `PrepaidDrawdownRules`). REQ-RETN-015. PHPUnit `PrepaidDrawdownTest`. Left: an entry on a pipelinq ticket (not a client) does not resolve the ticket's client yet, and periodic pools are not drawn by this writer (only prepaid).

## 4. Data

- [x] 4.1 Load the Jira strippenkaarten with the migration importer's `strippenkaart` pipeline and read the counts back.
  - 20 Dec 2026, sandbox stack (Nextcloud 35, OpenRegister main, this branch): 18 prepaid pools and 1,046 drawdowns written through the historic import and read back in full. It found that bundles need negative hours for a correction, so `bundles[].hours` has no minimum.
