# Tasks: spend-analytics-engine-template

## 1. Template

- [x] 1.1 Write the template `spend-analytics` in `lib/Settings/register.d/`: four grouped sections, administration and period as run-time parameters.
- [ ] 1.2 Parity test: old service against the template on a fixture. Not kept: the old service is removed in this change, so each difference is named in the proposal instead ("Deliberate differences") and scenario 1 carries a reasoned `@e2e exclude`.

## 2. Screen and route

- [x] 2.1 Point the screen, route, exports and schedules at the engine render.
- [x] 2.2 Keep the GLLine backfill gate behaviour, or name why it goes. Decided: it stays, in the thin route (see proposal, Decisions).

## 3. Removal

- [x] 3.1 Remove `SpendAnalyticsService`, `SpendAnalyticsServiceInterface` binding, `SpendAggregation` and their tests; the controller keeps the membership guard. The interface stays as the contract `SpendReportEngine` implements.
- [x] 3.1b `SpendAnalyticsPanel.vue` is already a thin reader: it does no aggregation and reads the `{ groups, total, backend }` payload that `SpendReportEngine` returns unchanged, so it needs no edit.
- [ ] 3.2 Archive this change into `openspec/specs/spend-analytics/` after the merge.
