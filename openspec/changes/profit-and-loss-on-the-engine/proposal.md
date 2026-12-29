# The profit and loss statement is a report template on the engine

## Why

Shillinq computes its profit and loss statement in its own code: `StatementCalculator::resultsBetween`
sums the posted result lines per account, `ProfitLossComparison` adds the previous period and the same
period last year, `ProfitLossReportGenerator` writes the document and `FinancialStatementController`
answers `GET /api/statements/profit-and-loss`. OpenRegister's report engine now does all of that for any
app: grouped sections with roll-ups along the chart of accounts, sign rules, period comparisons, the
csv, xlsx, ods, html, pdf and json writers, schedules, and the reader's rights on every object it counts
(openregister#17174 and its siblings, all merged). Keeping a second implementation means two sets of
figures that can drift, and report code the app is meant not to carry (ShillinQ story #4284, epic
ConductionNL/.github#1208 through #4281).

## What changes

- A ledger line says on which side of the result it counts. The result stamp that already writes
  `accountClass`, `countsInResult` and `signedAmount` on a GL line also writes `resultSection`:
  `revenue` for an account of type `revenue`, `expense` for one of type `expenses`, and nothing on a
  balance sheet line. Together with the line's `postingDate`
  (added for the balance sheet, story #4283), the engine can select and split the lines itself.
- Shillinq ships the template `statement-profit-and-loss-statement` as a seed object of OpenRegister's
  `report-templates` register: one administration, a period on `postingDate`, a revenue section and an
  expense section that roll up along the chart of accounts (`parentAccountNumber`), and the
  result. The previous period and the same period last year come from the engine's
  `compareWithPreviousPeriod` and `compareWithPreviousYear`.
- The profit and loss page, the route `GET /api/statements/profit-and-loss`, its exports and its
  schedules read the engine's render of that template.
- `ProfitLossReportGenerator`, `ProfitLossComparison` and the profit and loss path of
  `StatementCalculator` are removed with their tests, once a parity test on a fixture shows the
  template gives the same figures.

## Deliberate differences

- **An account without a type.** The old code's own fallback placed an untyped account by the sign of
  its total, but only for a line without a stamp: the stamp already classes an untyped account as a
  balance sheet account (`accountClass: balance`), so on stamped books it never reached the profit and
  loss statement. The template follows the stamp. The parity test includes such an account to show
  both give the same figures.
- **Row order.** Rows come in chart-of-accounts tree order with a subtotal per account group, instead
  of a flat list sorted by account number.

## Out of scope

- The reporting screen and the shared generator classes (`AbstractStatementReportGenerator`,
  `StatementRun`, `AccountBucket`): the last SH-1 story, #4292.
- The balance sheet, trial balance and the other statements: their own stories under #4281.
