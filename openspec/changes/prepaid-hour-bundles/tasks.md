# Tasks: prepaid-hour-bundles

## 1. Schema

- [x] 1.1 `register.d/prepaid-hour-bundles.json`: `poolKind`, `purchasedHours`, `bundles[]`, `openingBalanceHours`, `lowBalanceThresholdHours`, `externalReference` on `RetainerPool`.
- [x] 1.2 `retainer-billing-engine.json`: drop `periodEnd`, `poolAmount`, `retainerRate` from `RetainerPool.required` and `drawdownRate`, `drawdownAmount` from `RetainerDrawdown.required`; both schemas to 0.2.0.
- [x] 1.3 Move `<version>` and record the register versions (`tests/fixtures/register-versions.lock.json`).
- [x] 1.4 PHPUnit: the fragment declares the prepaid fields and a prepaid pool validates without end date or price.

## 2. Balance

- [ ] 2.1 Pool detail: remaining hours for a prepaid pool (`purchasedHours` - `drawnHours`) and the low-balance badge (REQ-RETN-014).
- [ ] 2.2 Pool index: a `poolKind` filter and a remaining-hours column.

## 3. Draw-down from humaniq

- [ ] 3.1 An approved humaniq time entry on a client or project with an active prepaid pool materialises a `RetainerDrawdown` (REQ-RETN-002 applies unchanged; confirm the drawdown listener selects prepaid pools without a period end).

## 4. Data

- [x] 4.1 Load the Jira strippenkaarten with the migration importer's `strippenkaart` pipeline and read the counts back.
  - 20 Dec 2026, sandbox stack (Nextcloud 35, OpenRegister main, this branch): 18 prepaid pools and 1,046 drawdowns written through the historic import and read back in full. It found that bundles need negative hours for a correction, so `bundles[].hours` has no minimum.
