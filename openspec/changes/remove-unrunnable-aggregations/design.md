# Design: remove the aggregations the engine cannot run

## Decisions

### D1: Remove the sample aggregation, keep TransactionSampleService

Options were an engine operation in OpenRegister, an OpenRegister story to add one, or removal. OpenRegister main (27 Dec 2026) has no `deterministic-sample` operation and does not read `guard`, `fallbackGuard` or `engineLimitFallback` on an aggregation. Shillinq already draws the reproducible sample in `TransactionSampleService` (REQ-REK-002), served at `GET /api/audit/sample`, and the working-paper template reads that endpoint. Both declarations are removed; nothing in `src/` or `lib/` read them.

### D2: Remove the rate-lookup aggregation, keep RateCardResolver

The engine does not read `tierPrecedence`, so `resolveRate` could never pick the most specific rate. `RateCardResolver` and `RateQuery` resolve a rate today and are what billing calls. The declaration is removed.

### D3: A register test keeps it that way

`RegisterAggregationReferencesTest` walks every aggregation of the base register and the fragments. It fails on a string that names an `OCA\Shillinq\...` class (with or without `::method`) whose file does not exist, and on an operation or key in its list of things the engine does not run (`deterministic-sample`, `tierPrecedence`). Descriptions are skipped, because they mention classes in prose. Run against main's register, both checks fail on exactly the three declarations this change removes.

The known-unrun list is short on purpose: it holds what was checked against the engine. It is not a full list of the engine's operations.
