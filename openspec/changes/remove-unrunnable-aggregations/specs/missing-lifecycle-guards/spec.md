# Delta: missing-lifecycle-guards

## MODIFIED Requirements

### Requirement: REQ-LCG-004: Two false guard declarations that referenced dead, unconsumed JSON keys MUST be removed rather than implemented
The system MUST NOT declare the `steekproef` aggregation on GLTransaction or the `resolveRate` aggregation on RateSchedule, in the base register or in any fragment. OpenRegister's aggregation engine runs neither: it has no `deterministic-sample` operation, does not read `tierPrecedence`, and never reads a `guard`, `fallbackGuard` or `engineLimitFallback` key. `TransactionSampleService` draws the reproducible sample and `RateCardResolver` resolves a rate, so removing the declarations removes no behaviour.

#### Scenario: The dead fallbackGuard/guard keys no longer appear in the register source
@e2e exclude covered by tests/Unit/Scenario/SourceInvariantScenariosTest.php::testTheDeadGuardKeysAreGoneFromTheTwoAggregations (phpunit)
- GIVEN `lib/Settings/shillinq_register.json` and `lib/Settings/register.d/add-shillinq-rekenkamer-audit-pack.json`
- WHEN their aggregations are inspected
- THEN neither declares `RateSchedule.resolveRate` nor `GLTransaction.steekproef`

#### Scenario: The audit sample runs or is gone
@e2e exclude a register declaration, not browser behaviour; covered by tests/Unit/Settings/RegisterAggregationReferencesTest.php::testNoAggregationNamesAMissingClass and ::testNoAggregationUsesWhatTheEngineDoesNotRun (phpunit), and the working paper's data source by tests/Unit/Settings/AuditPackTemplatesTest.php::testSteekproefNamesTheSampleData
- GIVEN the `steekproef` aggregation on GLTransaction in `lib/Settings/shillinq_register.json` and in `lib/Settings/register.d/add-shillinq-rekenkamer-audit-pack.json`
- WHEN the register is loaded
- THEN no `steekproef` declaration is left, and the steekproef working paper reads its data from `GET /api/audit/sample`
- AND no `engineLimitFallback`, `guard` or `fallbackGuard` key names a class that does not exist

#### Scenario: The rate lookup runs or is gone
@e2e exclude a register declaration, not browser behaviour; covered by tests/Unit/Settings/RegisterAggregationReferencesTest.php::testNoAggregationUsesWhatTheEngineDoesNotRun (phpunit), and the lookup itself by tests/Unit/Service/RateCardResolverTest.php
- GIVEN the `resolveRate` aggregation on RateSchedule, which declares `tierPrecedence`
- WHEN a rate is looked up for a user, role, project, client and date
- THEN the aggregation is gone and `RateCardResolver` returns the most specific rate
