# Proposal: spend-analytics-engine-template

## Why

The spend analytics report is app code: `SpendAnalyticsController` (304 lines), `SpendAnalyticsService` (521 lines) and `SpendAnalyticsPanel.vue` (1,451 lines). OpenRegister's report engine now renders report templates, runs exports and schedules, and binds run-time parameters into filters (openregister#17169). Keeping a second report path in shillinq means two places to fix, and no schedule or export for this report.

## What changes

- The four views (spend by supplier, category, cost centre and period) become the report template `spend-analytics` in shillinq's register configuration. Each view is a grouped section over the same sources the service reads today: APTransaction `sum(totalAmount)` by `vendorId`, and GLLine `sum(amount)` by `accountNumber`, `costCenterCode` and `periodId`.
- The administration and the period come in as run-time parameters bound into the section filters.
- The screen and the route read the engine's render (json for the screen, csv, xlsx, ods, html and pdf for exports). Exports and schedules use the engine's.
- The service, controller, interface, their tests and the routes are removed. The panel shrinks to a thin reader of the engine output.

## Out of scope

Cross-tab views (supplier by period): the engine's grouping is still single-field.

## Deliberate points to settle in the parity test

- The GL-backed views raise when the GLLine administration backfill gate is shut (`assertGlScopeIsEnforceable`). The template must keep that behaviour or the change must name why it is dropped.
- The supplier view sums gross totals, the others sum posted expense debits. They stay labelled distinctly.

## Decisions (rn-2, 26 Dec 2026)

- **The membership check stays, as a thin route.** The engine's `POST /api/reports/generate` binds `administrationId` as a plain parameter and limits the read to the caller's organisation and read rights. Many administrations live in one organisation, so the engine alone would let a member of administration A ask for administration B's figures. The route `GET /api/analytics/spend` therefore stays as one method that checks the caller's membership (`canAccess`) and the GLLine backfill gate, then answers from the engine's render. It holds no report code: no grouping, no summing, no shaping.
- **The backfill gate stays in that route.** The GL-backed sections must still refuse while the backfill is unproven, because a filter on a half-backfilled column answers a silent zero. The refusal is the route's, so the template stays pure configuration.
- **The report has no period.** The old report sums all time. Until the engine allows a template without a period, the route passes the widest `dateRange` (`1970-01-01` to `9998-12-31`, so the engine's exclusive end stays a valid date in every store); an OpenRegister story can later let a template declare that it has no period.
- **What goes.** `SpendAnalyticsService`, `SpendAnalyticsServiceInterface`, `SpendAggregation` and their tests, and the shaping in the controller. The controller keeps the guard.

## Deliberate differences from the old report (rn-6, 26 Dec 2026)

The parity test was written, passed against the old service, and was removed together with it, so these are named here instead:

- Every section also filters on the record's `_created` date through the engine's period (the widest period, `1970-01-01` to `9998-12-31`); the old aggregation had no date filter.
- The register is `shillinq` in the template; the old code read the `register` app setting through `RegisterSlug`.
- The engine limits the count to the caller's read rights; the old runner call did not.
- The old non-empty `administrationId` check in the service is gone; the controller's membership check and the engine's required `administrationId` parameter replace it.
