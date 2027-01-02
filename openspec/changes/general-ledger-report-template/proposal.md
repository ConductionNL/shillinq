# General ledger report on the report engine

## Why

The general ledger report (grootboekkaarten) is written by shillinq's own `GeneralLedgerReportGenerator`, called through `ReportGenerationService`, `ReportCatalogue` and `ReportingController`. OpenRegister's report engine already lists, counts, exports (csv, xlsx, ods, html, pdf, json) and schedules report templates with the reader's rights. A second report path in shillinq means two places to fix, csv as the only format, and no read rights on the lines. Story: ConductionNL/shillinq#4286, part of epic ConductionNL/.github#1208 through ConductionNL/shillinq#4281.

## What changes

- Shillinq ships the template `statement-general-ledger-report` as a seed object of OpenRegister's `report-templates` schema (`lib/Settings/register.d/reporting-statement-general-ledger-report.json`). For one administration and one period it lists every `GLLine` as a row (account, line, transaction, description, side, amount), sorted by account number (the engine's `rows` section, openregister#17163), and sums `amount` per `accountNumber` and `side` (a cross table), which gives each account's debit and credit total.
- A parity test proves on a fixture that the template lists the same lines as the generator, that each account's debit and credit totals equal the card's, and that their difference equals the card's closing running balance.
- The catalogue entry `general-ledger` names the template (`engineTemplate`) and offers csv, xlsx, ods, html and pdf. `ReportGenerationService` answers it with `EngineTemplateReport`, built for the trial balance (shillinq#4285), so the reporting screen, the accountant portal pack and shillinq's schedules all read the engine render.
- `GeneralLedgerReportGenerator`, its golden test and its scenario test are removed. The requirement on the general ledger card in `reporting-report-library` is replaced.

## Deliberate differences from the old output

1. **No running balance per line.** The old CSV carried a running balance down each card. The engine's `rows` section shows field values only and has no cumulative column. The accounts section gives each card's debit and credit total; their difference is the card's closing balance, which the old card showed on its last line. A running balance per line comes back when the engine offers a cumulative column.
2. **Amount and side instead of debit and credit columns.** The old CSV split each amount into a debit and a credit column. The rows show the line's `amount` and `side` as stored; a column per side needs a conditional value per row, which the engine does not offer yet.
3. **Order within an account.** The old CSV sorted lines within an account by line number and then transaction id. The engine sorts on one field, the account number; within an account the lines keep the order in which the engine reads them.
4. **The period is a required parameter.** The old generator read every line of the administration when no period was given. The template requires `administrationId` and `periodId`, so a render always names what it lists. A `GLLine` has no date of its own, so the template sets `dateField: none` (openregister#21551) and `periodId` alone chooses the lines.
5. **No date column.** The old CSV wrote `postingDate`, else `valueDate`, of the line. The `GLLine` schema carries neither (the posting date sits on the `GLTransaction`), so that column was empty for every line the schema allows.
6. **Account names and lines without an account.** The old CSV printed the account name from `Account` and listed lines without an account number under `(unassigned)`. The rows show the account number, and a line without one sorts last with an empty account. The name comes with the roll-up over the chart of accounts in the balance sheet story (ConductionNL/shillinq#4283).
7. **A limit.** The engine lists at most 50,000 lines per render and says so in the output when it cuts the list. The old CSV had no limit.

## Out of scope

The reporting screen and the shared generator classes (ConductionNL/shillinq#4292).
