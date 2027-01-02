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
   **Chosen (to build):** `CashFlowCalculator` takes the credit movement of a fixed-assets account that some `FixedAsset` names as `accumulatedDepreciationAccountNumber` (or `accumulatedDepAccountNumber`) out of investing and adds it back under operating; debits on that account stay in investing. The stamp from question 3 carries this too: a credit line on such an account is stamped `cashFlowCategory: "depreciation"` instead of `fixed-assets`. The investing section then leaves it out through its existing filter, and a `depreciation` metric section sums `signedAmount` over `cashFlowCategory: "depreciation"`; a credit is positive in `signedAmount`, so that sum is the add-back as the old code shows it. `GlLineResultStamps` reads the depreciation account numbers once per administration per call chain, like the account types.
2. Whether the engine's period window can give the balance up to the day before `from` (opening cash) in the same render, or the opening cash comes from a second section with its own date filter.
3. The unclassified section. `CashFlowCalculator` puts every balance account whose `cashFlowCategory` is empty or unknown under "Niet ingedeeld", per account. The engine cannot select those rows through the relation `accountRef.cashFlowCategory`: a relation-path filter accepts only `eq`, `ne`, `gt`, `gte`, `lt`, `lte` and `in`, and drops a row whose related value is empty (openregister `report-relation-path-filters`). A calculated metric's condition takes a plain field of the row, not a relation path (`ReportMetricExpression`). **Chosen:** stamp the account's category on the line, as `accountClass` already is. `GlLineResultStamps` reads the account once per call chain; it also writes `cashFlowCategory` on each GLLine: the account's category when it is one of `cash`, `working-capital`, `fixed-assets`, `financing`, `equity`, else `unclassified`. The template then filters every section on the line's own `cashFlowCategory` (no relation read at all), and the unclassified section is an ordinary grouped section with `cashFlowCategory: "unclassified"`. Lines posted before the stamp get it from the existing restamp path (`stampTransaction` patches any line whose stamp differs), run once by a repair step.

4. Year-closing entries. The old code leaves out the lines of a transaction with `journalType: closing`. A data-source filter `transactionId.journalType: {"ne": "closing"}` is allowed, but the engine's relation filter lets an empty related value meet no operator (`ReportRelationRowFilter::meets`), so it would also drop lines whose transaction has no `journalType`. The property defaults to `manual` (`abstract-gltransaction-types.json`), so only transactions saved before that default could lack it. Settle with the parity test: if such transactions exist, stamp a closing flag on the line in `GlLineResultStamps`, as with the category.

Checked on openregister main (2 Jan 2027): `$param` markers are bound inside operator filters (`ReportParameters::replace` recurses), so `{"gte": {"$param": "from"}}` works in a section filter.

## Deliberate differences

Named in this change as the template is built and the parity test runs.

## Out of scope

The reporting screen and the shared generator classes (ConductionNL/shillinq#4292).
