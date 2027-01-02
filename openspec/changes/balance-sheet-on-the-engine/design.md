# Design: the balance sheet on the report engine

## What the old code computes

`StatementCalculator::balancesAsOf(administrationId, asOf)`:

1. Sums the signed amount (credit positive) of every counting ledger line of a balance account, from the beginning of the books up to and including `asOf`. A line counts while its transaction is posted and not reversed; its date is its transaction's posting date.
2. Places each account by its account type in assets, liabilities or equity; an account with another type goes to liabilities when its sum is credit and to assets when it is debit. Assets are shown debit positive.
3. Adds two equity lines from the profit and loss lines: the result of all earlier years ("Resultaat voorgaande boekjaren") when it is not zero, and the running result of the fiscal year to `asOf` ("Resultaat lopend boekjaar") while the year is open or the result is not zero.
4. Totals each part, the liabilities plus equity, and the difference.

## The template

The template lives in shillinq's register configuration as a seed object of OpenRegister's `report-templates` register (as humaniq's `wpm-report` does), with `app: shillinq`.

- Parameters: `administrationId` (string, required) and `asOf` (date, required).
- Data source: `GLLine` filtered on `administrationId`, `countsInResult: true`, and `postingDate` up to `asOf`.
- Sections, each `grouped` on `accountNumber` with `metric: sum` on `signedAmount`, rolled up along the chart of accounts (`rollUp` on `Account`, key `accountNumber`, parent `parentAccountNumber`, label `name`):
  - `assets`: `accountClass: balance` and the asset account types, sign `-1` so assets read debit positive.
  - `equity`: the equity account types.
  - `liabilities`: the liability account types.
  - `result-earlier` and `result-running`: `total` sections on `accountClass: pnl` over the two date windows.
- Totals and the balance check come from the sections' totals.

## Prerequisite in this change: a line carries its posting date

The engine filters and groups on the objects of one schema. A ledger line has no date of its own; its date is its transaction's posting date, so the engine could not count a line "up to `asOf`". `GlLineResultStamps` already copies `accountClass` and `countsInResult` onto each line when its transaction is posted or reversed; it now copies `postingDate` too. A line stamped before this change gets its date the next time it is stamped. Existing books are dated by the repair step `StampGlLineResults`, which already stamps every posted and reversed transaction on each upgrade and now compares the date too.

## Deliberate differences, to be confirmed by the parity test

- An account whose type is none of the balance types is placed by the sign of its sum in the old code. A template section cannot place a row by its own sum, so such an account is shown under a section of its own, "Niet ingedeeld". The parity test names every fixture account this affects; a correctly typed chart has none.
- Rows come in chart-of-accounts tree order with subtotals per account group, where the old code listed accounts in number order without groups.

## The screen, the route, exports and schedules (task 6)

Everything reads OpenRegister's generic render, `POST /apps/openregister/api/reports/generate`, with `templateId: statement-balance-sheet` (the slug resolves) and `parameters: { administrationId, asOf, yearStart }`. The engine counts with the reader's rights, so shillinq adds no access check of its own.

- **Screen.** The manifest page `BalanceSheet` is today an index of stored `BalanceSheet` objects. It becomes a `dashboard` page with one widget per section (`assets`, `liabilities`, `equity`, `unclassified`, `result-earlier`, `result-running`). Each widget's `endpointSource` posts `format: json` and `section: <key>` with the three parameters, and reads `responsePath: groups` (rows with their roll-up subtotals). The administration and the balance date come from the page's filters; `yearStart` is the first day of the fiscal year the date falls in. The totals and the balance check are the sections' own totals.
- **Exports.** The page's export action posts the same request with `format` `csv`, `xlsx`, `ods`, `html` or `pdf`, without `section`, and the engine's writer answers the download. shillinq keeps no writer for this report.
- **Schedules.** A scheduled balance sheet is an engine schedule of this template with its parameter values in the schedule's options, as any other report template.
- **Route.** `GET /api/statements/balance-sheet` (`financialStatement#balanceSheet`) is removed in task 7, with the method and its tests, not kept as a proxy: a caller asks the engine directly. The `BalanceSheet` schema and its detail page stay: checked in task 7, the annual accounts still read stored balance sheet objects (`AnnualReportGuard`, `ConsolidationGuard`), so they are part of the Titel 9 annual accounts, not of this report's code.

## Parity result (task 5)

Rendered on Nextcloud 35 with OpenRegister of 30 December 2026 for the Van Dijk books as of 30 September 2026: assets 174,000 (1100 Bank), liabilities 36,000 (1600 Crediteuren), equity 90,000 (0500) plus the running result 48,000, the result of earlier years 0, difference 0. Every figure equals the old code's. A fully typed chart leaves the unclassified section empty, and with one account per group the tree order equals the number order, so neither deliberate difference shows on this fixture.

One finding while rendering: a section's `postingDate` filter replaces the data source's, so `result-running` first counted the sale of 2 October. The section now carries both bounds, `gte yearStart` and `lte asOf`.

## Open: the request period (found on the sandbox, 30 Dec 2026)

`/api/reports/generate` requires a period (`year`, `from` and `to`, or `dateRange`), and the engine narrows every section's filter by it on the template's `dateField`, which defaults to the object's creation date (`ReportPeriod::narrow`, `ReportSectionSource::$dateField`). A balance sheet counts every line up to `asOf`, whenever it was stored, so a creation-date window drops older lines on real books. The parity render did not show it because the fixture was stored the same year it was rendered for. Setting `dateField: postingDate` is not enough either: the period's bounds are merged over the section's own `postingDate` bounds, so `result-running` would lose its `gte yearStart`. Decided (2 Jan 2027): the engine story, ConductionNL/openregister#22343 (PR ConductionNL/openregister#22350), adds `cumulative: true`, which caps only the upper end of the date field and keeps a section's own bounds. The template sets `dateField: postingDate` and `cumulative: true`, and `BalanceSheetTemplatePeriodTest` holds it to that. Until the engine PR merges the engine ignores the key, so this change waits on it; the parity render with lines stored in an earlier year is redone once it is in.
