# The financial dashboard is a report template on OpenRegister's engine

## Why

Shillinq computes its financial dashboard in its own code: `FinancialDashboardController`,
`FinancialDashboardService` and `FinancialSeriesCalculator`, about 2,000 lines. They read every
`Account`, `GLTransaction` and `GLLine` into PHP and add them up there. OpenRegister's report engine
already computes, exports and schedules figures with the reader's rights. Moving the dashboard onto
the engine removes that code and gives the dashboard csv, xlsx, ods, html and pdf exports and
schedules for free (story ConductionNL/shillinq#4303).

## What changes

- Shillinq ships a report template `financial-dashboard` in its register configuration
  (`lib/Settings/register.d/financial-dashboard-report-template.json`), as a seed object in
  OpenRegister's `report-templates` register. Shillinq owns it (`app: shillinq`).
- The template counts posted `GLLine` rows. A line has no date or state of its own, so the template
  dates and filters it through its transaction (`transactionId.postingDate`,
  `transactionId.state: posted`), and classifies it through its account (`accountRef.accountType`,
  `accountRef.cashFlowCategory`).
- The dashboard screen, its routes, exports and schedules read the template's render.
- The old classes, their routes and their tests are removed once every figure comes from the engine.

## How the figures map

| Dashboard figure | Old code | Template section |
| --- | --- | --- |
| Turnover | credit minus debit on revenue accounts | `ledgerByClass`, row `revenue`: credit cell minus debit cell |
| Costs | debit minus credit on expense accounts | `ledgerByClass`, row `expenses`: debit cell minus credit cell |
| Margin, margin % | turnover minus costs, over turnover | from `ledgerByClass` (see "Engine needs") |
| Cash in, cash out | debit and credit lines on liquid accounts | `cashMovements`, groups `debit` and `credit` |
| Monthly series | the same figures per calendar month | the same sections per month (see "Engine needs") |

## Deliberate differences

- **Liquid accounts.** The old code calls an asset account liquid when its number starts with `10`
  or its name contains bank, kas or cash. The template uses the account's own
  `cashFlowCategory: cash`, the field the cash flow statement already reads. An account named
  "Kas" without that category no longer counts as cash; the chart of accounts check flags it.
- **Cash per line.** The old code splits each liquid line into in or out by its signed movement. The
  template sums debit lines as cash in and credit lines as cash out. The two agree because a
  `GLLine` amount is never negative (the schema sets `minimum: 0`).
- **Rounding.** The engine rounds once per section, the old code once per month figure. Totals over
  a range can differ by a cent from the sum of the rounded months.

## Engine needs (not yet in OpenRegister)

- A series whose date reads a relation path counts per bucket today; the monthly series needs it to
  **sum a field per bucket**, split by `columnBy`. Until then the screen renders the template once
  per month of the window.
- A calculated metric sums a field over all rows; margin needs a **conditional sum**
  (`SUM(amount, side='credit')`). Until then margin is derived from the two `ledgerByClass` cells.
- Billable hours come from humaniq, another app's register; they stay on humaniq's own report and
  are not part of this template.

## Out of scope

The open debtors and creditors tables and the cash position per bank account are their own
templates, in a follow-up step of the same story.

## As built so far

- `FinancialDashboardService::series()` renders the template once per month of the window and
  takes its figures from `FinancialDashboardTemplateRender`; it no longer reads accounts,
  transactions or lines itself. `summary()` sums the same monthly figures for the current and the
  previous window (turnover and margin); billable hours stay on humaniq's entries.
- When OpenRegister, the engine or the template is missing, both answer flat zeros and log an
  error, as the ledger reads did, so the dashboard degrades instead of failing.
- The chart widgets read `/api/dashboard/financial-series` instead of computing the ledger series
  in the browser from schemas fetched with a 2,000-object limit.
- Still on the old code: open debtors, open creditors and the cash position in `summary()`, and
  the administration-scoped `widgetFigures()`. The template has no administration filter yet, so
  moving those is a follow-up step of this story.
