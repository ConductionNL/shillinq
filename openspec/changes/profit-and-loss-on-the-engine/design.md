# Design: profit and loss on the engine

## What the old code computes

`StatementCalculator::resultsBetween(administrationId, from, to)`:

1. Reads every `GLTransaction` of the administration with state `posted` and takes its `postingDate`.
2. Reads every `GLLine` of the administration and keeps a line when `countsInResult` is true, its
   transaction is posted and it has an account number. The line's date is its transaction's date.
3. Keeps the lines of class `pnl` (the account is a profit and loss account) dated from `from` to `to`.
4. Sums the signed amount per account (credit positive, `signedAmount` when stamped, else `amount`
   by `side`), and drops a total under half a cent.
5. Places each account: by its type (`revenue`, `income`, `opbrengsten`, `baten` go to revenue;
   `expense`, `expenses`, `kosten`, `lasten` go to expense), else by the sign of its total. The Account
   schema allows only `revenue` and `expenses` of these, and step 3 reads the stamped `accountClass`
   first, which is `balance` for an untyped account, so on stamped books the sign fallback is not reached.
6. Revenue rows carry the signed sum, expense rows its negation. The result is revenue minus costs,
   rounded to cents.

`ProfitLossComparison::compare` runs the same for the previous period and the same period last year
(`StatementPeriods::comparisonRange`) and adds the difference current minus comparison per row and per
total.

## How the template maps it

| Old step | Template |
| --- | --- |
| 1-2, posted lines that count | `dataSource` GLLine, filter `countsInResult: true`; the stamp writes it only for lines of posted transactions |
| 1, the line's date | `dateField: postingDate`, stamped on the line (story #4283) |
| 3, class `pnl` | filter `accountClass: pnl` |
| one administration | parameter `administrationId`, filter `administrationId: {"$param": "administrationId"}` |
| 4, sum per account | `grouped` sections, `groupBy: accountNumber`, `metric: sum`, `field: signedAmount` |
| 5, revenue or expense | filter `resultSection: revenue` / `expense`, stamped from the account's type (`revenue`, `expenses`, the only result types the Account schema allows) |
| 6, expense shown positive | the expense section sums the expression `0 - signedAmount` (`metric: sumexpr`), so its rows and subtotals are positive |
| tree and subtotals | `rollUp` over `Account`, `key: accountNumber`, `parent: parentAccountNumber`, `label: name`; not yet filtered on the administration, see below |
| result | a `total` section on `signedAmount` over both |
| comparisons | `compareWithPreviousPeriod` and `compareWithPreviousYear` on each section |

## Open points, checked on a live stack before the template is final

- Settled: `signs` maps node keys, so it cannot flip a whole section. The expense section sums `0 - signedAmount`
  instead; the engine rolls the group values up whatever the metric.
- The roll-up's own `filters` are not run through the parameter markers (OpenRegister
  `ReportParameters::withFilters` replaces only a section's `filters`), so a marker there would reach the node read as a literal and match no account. Until the engine replaces
  markers there too, the template reads the tree without an administration filter, and the first node per account number wins. That gives the same tree when the
  administrations share their chart of accounts, and wrong captions or subtotals when they do not (fix: openregister#21469); the figures
  per account stay right because the lines themselves are filtered. Tracked as an OpenRegister story.
- Settled on a live stack (29 Dec 2026): each comparison is its own block of the section, labelled with its
  period, with the same groups and no difference. The screen computes the difference current minus comparison
  per row and per total, as `ProfitLossComparison` did. A quarter (October to December) stepped back to July to
  September.
- Settled on a live stack: `sumexpr` rolls up like `sum` (expenses 300 on a debit line of -300, its parent
  group 300). Seeding needs openregister#21482, because the report-templates schema did not list `sumexpr`.
- Settled on a live stack: without a filter the tree reads the whole chart of accounts, so each roll-up filters
  on `accountType` (`revenue` or `expenses`).
- The screen: since openregister#17529 a widget's `endpointSource` reads one section of a json render by its key
  (`POST /apps/openregister/api/reports/generate`, `format: json`, `section`). A section with comparisons appears once
  per period under the same key, and the engine answers the first, so only the current block is reachable by key.
  The "Result last year" widget and the comparison columns wait on openregister#21500, which adds a `period` to that
  read. The difference current minus comparison is not in the json document, so the account tables need either a
  difference in the engine or a column the widget computes; that is decided when the screen is built.
- `StatementPeriods::comparisonRange` steps back by whole months for a month-aligned period, as the
  engine's `compareWithPreviousPeriod` does; the parity test covers a quarter and a year to date.

## The screen's reads (worked out 2 January 2027, not built yet)

Each stat widget on `FinancialStatementProfitLoss` becomes an engine read, as
OpenRegister's `docs/Features/report-template-json.md` describes it:

```json
"endpointSource": {
  "url": "/apps/openregister/api/reports/generate",
  "method": "POST",
  "params": {
    "templateId": "statement-profit-and-loss-statement",
    "format": "json",
    "section": "revenue",
    "from": "@workspace.dateFrom",
    "to": "@workspace.dateTo"
  },
  "responsePath": "groups"
}
```

The comparison columns read the same section with `"period": "previous-period"` or `"previous-year"`
(openregister#21500, closed). A section's total is its group with key `Total`; the result section has
one group, `Result`.

Open: the template's required parameter `administrationId`. The old endpoint took the active
administration on the server. No manifest in shillinq has a workspace value for it (only
`@object.administrationId` on detail pages), so the page cannot pass it yet. Either the workspace
gets the active administration as a value, or the template takes the reader's active administration
as a parameter default. That is decided, with the library version it needs, before the screen is built.
