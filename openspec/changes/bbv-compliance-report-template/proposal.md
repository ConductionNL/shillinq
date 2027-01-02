# BBV compliance dashboard on the report engine

## Why

The BBV compliance dashboard is computed by shillinq's own code: `BBVDashboardController` (`GET /api/bbv-dashboard`) builds an envelope from `BBVComplianceWidget`, which reads the `BBVProgramme` and `BudgetBBVMapping` objects of one administration, and `ComplianceService` derives each programme's utilisation (`ytdSpend / totalBudget`, or the stored `utilization`) and status (the stored `complianceStatus`, else `unconfigured`), cached per programme and invalidated by `GLTransactionComplianceCacheListener`. OpenRegister's report engine already counts, exports (csv, xlsx, ods, html, pdf, json) and schedules report templates with the reader's rights. Keeping a second report path means two places to fix and no exports or schedules for this report. Story: ConductionNL/shillinq#4298, part of epic ConductionNL/.github#1208 through ConductionNL/shillinq#4281.

## What changes

- Shillinq ships the template `bbv-compliance-dashboard` as a seed object of OpenRegister's `report-templates` schema (`lib/Settings/register.d/reporting-bbv-compliance-dashboard.json`), over `BBVProgramme` for one administration and fiscal year:
  - a `kpis` section: the number of programmes, the sum of `totalBudget` and of `ytdSpend`;
  - a `status` section: programmes per `complianceStatus` (the envelope's `counts`);
  - a `programmes` section: per programme code its budget and year-to-date spend (the programme table).
- A parity test proves the template's figures equal the envelope's `summary`, `counts` and `programmes` for a fixture.
- The dashboard screen (`src/components/Dashboard/BBVComplianceDashboard.vue` and its cards) reads the engine's json render of the template; exports and schedules are the engine's.
- `BBVDashboardController`, `Dashboard/BBVComplianceWidget`, `Service/ComplianceService`, `GLTransactionComplianceCacheListener`, the `/api/bbv-dashboard` route and their tests are removed. The engine renders on request, so the cache and its invalidation listener have nothing left to do.

## Deliberate differences from the old output

To be completed with the parity test. Known so far:

1. **Utilisation is derived, not stored.** The old code prefers a stored `utilization` value over `ytdSpend / totalBudget`. The template derives the ratio from the two sums; a stored value that disagrees with them is not shown.
2. **No cache.** The old envelope could be up to the cache lifetime old; the engine render is always current.

## Open point for the template

`totalBudget`, `ytdSpend`, `utilization` and `complianceStatus` are not stored on `BBVProgramme`: they are computed at query time by the schema's `x-openregister-aggregations` block (`bookkeeping-waterschappen-bbv-variant-02-aggregation-compliance`), as sums over the general ledger weighted by each `BudgetBBVMapping`'s allocation percentage. A template whose `dataSource` is `BBVProgramme` can only sum those values if the engine reads the aggregated properties of the objects it counts. What the engine offers (OpenRegister `feature/refactoring`, `lib/Search/Service/Reporting`): a per-object product of two number fields (`ReportFieldProduct`, a SUMPRODUCT) and a relation path `<relation>.<field>` that reads one field of one related object in the same register (`ReportRelationPaths`); a one-to-many relation and a nested path are refused. So a template over `GLLine` can weight each line's amount by a factor read through a to-one relation, but not by the allocation of a `BudgetBBVMapping` that points at the line's account from the other side. The next step confirms whether a `GLLine` (or its `Account`) can reach its mapping through a to-one relation; when it cannot, the weighting becomes a dependency story in openregister (a weighted sum over a one-to-many relation), and this story waits on it.

## Out of scope

The budget mapping pages (`/api/budget-mappings`), which are data screens rather than report output, and the BBV annual statements (ConductionNL/shillinq#5082).
