# Cash flow statement on the report engine

## Why

The cash flow statement is computed by shillinq's own `CashFlowCalculator` (indirect method), called through `FinancialStatementController`, `AnnualAccountsReportGenerator` and the reporting catalogue. OpenRegister's report engine already computes, exports (csv, xlsx, ods, html, pdf, json) and schedules report templates with the reader's rights, and now has the roll-ups with sign rules (openregister#17174) and arithmetic between metrics (openregister#17178) this statement needs. Story: ConductionNL/shillinq#4287, part of epic ConductionNL/.github#1208 through ConductionNL/shillinq#4281.

## What the old code computes

For one administration and a date range `from`..`to`, over the counting ledger lines (posted, not reversed, not closing lines), with the line date taken from its transaction:

1. **Result**: the sum of the signed amounts of profit and loss lines in the range.
2. **Per balance account** outside cash: the net movement in the range, placed by the account's `cashFlowCategory`: `working-capital` under operating, `fixed-assets` under investing, `financing` and `equity` under financing, anything else under unclassified.
3. **Depreciation**: the credit movement of fixed-asset accounts that are depreciation accounts is taken out of the investing row and added back under operating.
4. **Cash**: the change is minus the net movement of `cash` accounts in the range; the opening cash is minus their balance up to the day before `from`; the difference between the cash change and the sum of the sections is shown.
5. **Drill-down**: `lines(key)` lists the ledger lines behind the result row, the depreciation row or an account row.

## What changes

- Shillinq ships the template `statement-cash-flow-statement` as a seed object of OpenRegister's `report-templates` schema (`lib/Settings/register.d/reporting-statement-cash-flow-statement.json`), with `administrationId`, `from` and `to` as required parameters, over `GLLine` with `countsInResult: true`:
  - the date through the relation `transactionId.postingDate` (report relation paths), so the range selects lines by their transaction's date;
  - a roll-up on `accountRef.cashFlowCategory` into the operating, investing and financing sections (sign rule: the statement shows cash in as positive, so each movement is the negated `signedAmount`);
  - the result as the sum of `signedAmount` over lines with `accountClass: pnl`;
  - the depreciation add-back as the conditional sum of credit movements on depreciation accounts (the depreciation account flag has to be a field the engine can read; see open questions);
  - the cash change and the opening cash as sums over `accountRef.cashFlowCategory = cash`, the opening one over the engine's earlier period window;
  - the difference as arithmetic between those metrics.
- A parity test proves on a fixture that every section row, the result, the depreciation, the section totals, the cash change, the opening cash and the difference equal `CashFlowCalculator`'s.
- `FinancialStatementController`'s cash flow route and `AnnualAccountsReportGenerator` read the engine render; the drill-down reads the engine's `rows` section with the same filter.
- `CashFlowCalculator`, `CashFlowStatementRecord` and their tests are removed.

## Open questions, settled while building

1. Which field marks a depreciation account. The old code collects them from the fixed asset categories (`depreciationAccounts`). If no field on `Account` says it, the template needs one (an `isDepreciationAccount` flag kept by the asset category save), or the add-back stays a named difference.
2. Whether the engine's period window can give the balance up to the day before `from` (opening cash) in the same render, or the opening cash comes from a second section with its own date filter.

## Deliberate differences

Named in this change as the template is built and the parity test runs.

## Out of scope

The reporting screen and the shared generator classes (ConductionNL/shillinq#4292).
