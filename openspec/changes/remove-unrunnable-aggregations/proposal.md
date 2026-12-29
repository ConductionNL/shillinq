# Remove the aggregations the engine cannot run

## Why

Two aggregations in the register describe work OpenRegister's aggregation engine does not do. The `steekproef` sample on GLTransaction is declared twice: in `shillinq_register.json` with an `engineLimitFallback` naming `OCA\Shillinq\Audit\SteekproefSampler`, a class that does not exist, and in the rekenkamer audit-pack fragment with a `deterministic-sample` operation the engine has no implementation for. The `resolveRate` lookup on RateSchedule depends on `tierPrecedence`, which the engine does not read either. Nothing calls them, and they make the register look as if it carries behaviour it does not.

Shillinq already does both jobs in code that runs and is tested: `TransactionSampleService` draws the reproducible sample (REQ-REK-002, `GET /api/audit/sample`), and `RateCardResolver` with `RateQuery` resolves a rate.

## What changes

- Remove both `steekproef` declarations and the `resolveRate` declaration, and with them the `engineLimitFallback` key that names a missing class. The register version goes to 0.7.9.
- The `steekproef-werkpapier` docudesk template no longer names an aggregation; it already reads its data from `GET /api/audit/sample`.
- A register test loads the base register and every fragment and fails when an aggregation names a shillinq class that does not exist, or uses an operation or key the engine is known not to run.

## Out of scope

- Other aggregations whose operations the engine may not run. The test lists what is known; adding to that list is its own story.
- Aggregations declared both in the base register and in a fragment (`ledenraadpleging`, `VatReturn.rubrieken`): the fragment overrides by merge, which is a separate question.

## Story

ConductionNL/shillinq#4343 (source ConductionNL/shillinq#1100).
