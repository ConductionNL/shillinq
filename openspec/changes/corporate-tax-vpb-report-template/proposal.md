# Corporate tax (Vpb) report on the report engine

## Why

The corporate tax (Vpb) report is computed by shillinq's own `TaxReportService`, `TaxReportCalculator` and `VpbStatementRun`, and served by `TaxReportController` on `GET /api/tax-reports/{year}/{quarter}` and `GET /api/tax-reports/{year}` (about 1,000 lines). OpenRegister's report engine already counts, exports (csv, xlsx, ods, html, pdf, json) and schedules report templates with the reader's rights. Keeping a second report path means two places to fix, and no exports, schedules or read rights for this report. Story: ConductionNL/shillinq#4296, part of epic ConductionNL/.github#1208 through ConductionNL/shillinq#4281. The engine features it needs, hierarchy roll-ups with sign rules (openregister#17174) and arithmetic between metrics (openregister#17178), are merged.

## What the old code computes

For one administration and one period (a quarter; the annual figure sums the four quarters):

- It reads the `GLTransaction`s of the administration in the period, then the `GLLine`s of the period whose `transactionId` is one of those transactions, skipping elimination lines and lines without an account number.
- Each line takes `accountType` and the account name from its `Account` (matched on `accountNumber`) and `taxTreatment` from the line itself.
- The absolute amount of each line goes into one bucket: `special` when `taxTreatment` is `special`, `nonOperating` when it is `nonDeductible`, else `revenue` or `operating` by the account type.
- It returns `revenue`, `operatingExpenses`, `nonOperating`, `specialDeductions`, `netTaxableIncome` (from `VpbStatementRun::netCents()`), `untaggedCount` (tax-relevant lines without a `taxTreatment`) and a breakdown per account. The annual route adds `estimatedLiability` (19% up to 200,000, 25.8% above).

## What changes

- Shillinq ships the template `corporate-tax-vpb-report` as a seed object of OpenRegister's `report-templates` schema in `lib/Settings/register.d/`, as `statement-trial-balance` does. Parameters: `administrationId`, `periodId` (the quarter) or a fiscal year.
- A parity test proves the template's buckets, net taxable income and per-account breakdown equal `TaxReportCalculator::aggregate()` on a fixture.
- The tax report screen and the two routes read the engine render; exports and schedules are the engine's.
- `TaxReportService`, `TaxReportCalculator`, `VpbStatementRun`, `TaxReportServiceInterface`, `TaxReportController`, their routes and their tests are removed.

## Open points for the build

Point 1 is settled on this branch: `GlLineResultStamps` already looks up each line's account type to set `accountClass`, so it now stamps `accountType` on the line as well (read-only, nullable, declared in `bookkeeping-vpb-corporate-tax.json`). The `StampGlLineResults` repair step runs on every repair and fills it on lines posted before this change. The template can then group by `accountType` and `taxTreatment` on `GLLine` alone.


1. **The bucket depends on the Account's type.** A `GLLine` carries `accountNumber`, not `accountType`. The template needs the engine to group or filter by a field of the related `Account`, or the line has to carry the type. There is a precedent for the second: `reporting-segment-results.json` adds `accountClass`, `countsInResult` and `signedAmount` to `GLLine` for the segment report. The next step is to check whether the engine can group by a related `Account` field after openregister#17174, and otherwise add `accountType` to `GLLine` the same way, set when the line is posted and backfilled by a repair step.
2. **The transaction filter.** The old code keeps only lines of transactions of the administration. The template filters `GLLine` on `administrationId` and `periodId`, as the trial balance does; a difference, if any, is named here.
3. **Buckets and net income as computed metrics.** OpenRegister's rapportage-bi-export spec (requirement "Calculated metrics MUST combine aggregations per group and annualise") lets a `metric` section carry an expression over conditional aggregations, as in `COUNT(status='won') / COUNT(*) * 100`. The four buckets and `netTaxableIncome` (revenue - operating + nonOperating - special) can be written that way; `ReportMetricExpression` in openregister accepts one condition per aggregation: `SUM(field, other='value')` or `!=`. The buckets need two (account type and tax treatment): `special` and `nonOperating` are single-condition sums on `taxTreatment`, but `revenue` and `operating` must leave out the lines tagged `special` or `nonDeductible`. Two ways to try first: a section per bucket with its own `filters` (if sections take filters; `taxTreatment` defaults to `normal`, so a blank value should not occur in stored data), or netting, for example `SUM(amount, accountType='revenue')` minus the revenue share of the special and non-deductible sums, which again needs two conditions. If neither works, a dependency story in openregister asks for more than one condition per aggregation.
4. **Estimated liability.** The bracket arithmetic (19% and 25.8% around 200,000) needs the engine's arithmetic between metrics (openregister#17178) with a conditional; if the engine cannot express a bracket, the liability stays a named difference.

## Deliberate differences from the old output

The templates are `corporate-tax-vpb-report` (one quarter, by `periodId`) and `corporate-tax-vpb-annual-report` (one fiscal year, by `fiscalYearId`). The four buckets are total sections with their own filters; net taxable income is the sum of the new `GLLine.taxableIncomeEffect` calculation, so no engine change was needed (open points 1 to 3 are settled this way). `TaxReportCalculatorTest`'s figures, recorded on a fixture, equal the templates' (`CorporateTaxVpbReportTemplateTest`). Differences:

- **Administration and period filter.** The template selects `GLLine` on `administrationId` and `periodId` directly, not through the administration's transactions.
- **Untagged count.** `untaggedCount` is gone: `taxTreatment` defaults to `normal`, so stored lines are never untagged.
- **Account name, account type and treatment per account.** The per-account section gives the amount per account number only.
- **Estimated liability.** The annual route's bracket arithmetic (19% up to 200,000, 25.8% above) is not in the templates; the engine has no bracket. It is a separate story if the report must show it.
- **Routes.** `GET /api/tax-reports/{year}/{quarter}` and `GET /api/tax-reports/{year}` are removed, with their OpenAPI entries, Newman requests and performance budgets; callers render the templates through `POST /api/reports/generate`.
- **Screen.** The manifest page `VpbReports` lists `QuarterlyTaxStatement` objects, which nothing stored, so it shows no engine figures yet; pointing it at the engine is the next step.
