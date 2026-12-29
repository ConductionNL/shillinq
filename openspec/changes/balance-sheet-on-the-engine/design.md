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
