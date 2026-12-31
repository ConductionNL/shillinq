# Trial balance on the report engine

## Why

The trial balance is computed by shillinq's own `TrialBalanceReportGenerator`, called through `ReportGenerationService`, `ReportCatalogue` and `ReportingController`. OpenRegister's report engine already counts, exports (csv, xlsx, ods, html, pdf, json) and schedules report templates with the reader's rights. Keeping a second report path in shillinq means two places to fix and no schedules or rights for this report. Story: ConductionNL/shillinq#4285, part of epic ConductionNL/.github#1208 through ConductionNL/shillinq#4281.

## What changes

- Shillinq ships the template `statement-trial-balance` as a seed object of OpenRegister's `report-templates` schema (`lib/Settings/register.d/reporting-statement-trial-balance.json`). It sums `GLLine.amount` per `accountNumber` and `side` (a cross table) and per side, for one administration and one period, without elimination lines.
- A parity test proves the template's debit, credit and side totals equal the generator's for a fixture.
- The catalogue entry `trial-balance` names the template (`engineTemplate`). `ReportGenerationService` answers such an entry with `EngineTemplateReport`, which renders through OpenRegister's `ScheduledTemplateReportInterface` with the request's administration and period as parameters. The reporting screen, the accountant portal pack and shillinq's schedules all generate through that service, so they all read the engine render, in csv, xlsx, ods, html and pdf.
- `TrialBalanceReportGenerator` and its golden entry are removed; the shared data-access tests use a probe of the same shape.

## Deliberate differences from the old output

1. **No balance column.** The old CSV writes `debit - credit` per account. The engine's cross table writes a `Total` column (debit + credit) and has no per-group difference between two filtered sums yet. The balance follows from the two columns; it comes back as a column when the engine offers a conditional aggregate per group (openregister#21335 adds conditions, openregister#17318 computed metrics per group).
2. **The period is a required parameter.** The old generator read every line when no period was given. The template requires `administrationId` and `periodId`, so a render always names what it counts. A `GLLine` carries no date of its own (the posting date sits on its `GLTransaction`), so the template sets `dateField: none` (ConductionNL/openregister#21551, built in openregister#21554): the engine then applies no date window and `periodId` alone chooses the lines.
3. **Malformed lines.** The old code kept a line whose `eliminationFlag` was a non-boolean value and skipped lines without an account number. The template keeps only lines whose `eliminationFlag` is `false` (the schema's default) and shows an empty account number as its own row. Both are data the `GLLine` schema does not allow.
4. **Account names.** The old CSV printed the account name from `Account`. The cross table shows the account number; the name comes with the roll-up over the chart of accounts in the balance sheet story (ConductionNL/shillinq#4283).

## Out of scope

The reporting screen and the shared generator classes (ConductionNL/shillinq#4292), and the general ledger report (ConductionNL/shillinq#4286).

## Depends on

ConductionNL/openregister#21551 (openregister#21554). Without it the engine narrows the render on `@self.created` over the previous month and the figures are wrong, so this change merges after it.
