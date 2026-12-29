# Trial balance on the report engine

## Why

The trial balance is computed by shillinq's own `TrialBalanceReportGenerator`, called through `ReportGenerationService`, `ReportCatalogue` and `ReportingController`. OpenRegister's report engine already counts, exports (csv, xlsx, ods, html, pdf, json) and schedules report templates with the reader's rights. Keeping a second report path in shillinq means two places to fix and no schedules or rights for this report. Story: ConductionNL/shillinq#4285, part of epic ConductionNL/.github#1208 through ConductionNL/shillinq#4281.

## What changes

- Shillinq ships the template `statement-trial-balance` as a seed object of OpenRegister's `report-templates` schema (`lib/Settings/register.d/reporting-statement-trial-balance.json`). It sums `GLLine.amount` per `accountNumber` and `side` (a cross table) and per side, for one administration and one period, without elimination lines.
- A parity test proves the template's debit, credit and side totals equal the generator's for a fixture.
- The trial balance screen, its route, exports and schedules read the engine render.
- `TrialBalanceReportGenerator`, its catalogue entry and its tests are removed.

## Deliberate differences from the old output

1. **No balance column.** The old CSV writes `debit - credit` per account. The engine's cross table writes a `Total` column (debit + credit) and has no per-group difference between two filtered sums yet. The balance follows from the two columns; it comes back as a column when the engine offers a conditional aggregate per group (openregister#21335 adds conditions, openregister#17318 computed metrics per group).
2. **The period is a required parameter.** The old generator read every line when no period was given. The template requires `administrationId` and `periodId`, so a render always names what it counts. A `GLLine` carries no date of its own (the posting date sits on its `GLTransaction`), while the engine narrows every render on a date field, `@self.created` when the template names none. Until the engine can render a template without a date window, a caller renders this template over a date range that holds every line (for example 2000-01-01 to today) and lets `periodId` choose the lines. That also means the engine's relative schedule periods (previous month, quarter) do not fit this report yet; the engine story for period-free templates is ConductionNL/openregister#21551.
3. **Malformed lines.** The old code kept a line whose `eliminationFlag` was a non-boolean value and skipped lines without an account number. The template keeps only lines whose `eliminationFlag` is `false` (the schema's default) and shows an empty account number as its own row. Both are data the `GLLine` schema does not allow.
4. **Account names.** The old CSV printed the account name from `Account`. The cross table shows the account number; the name comes with the roll-up over the chart of accounts in the balance sheet story (ConductionNL/shillinq#4283).

## Out of scope

The reporting screen and the shared generator classes (ConductionNL/shillinq#4292), and the general ledger report (ConductionNL/shillinq#4286).
