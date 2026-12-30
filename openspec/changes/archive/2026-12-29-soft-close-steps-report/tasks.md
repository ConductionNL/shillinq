# Tasks: soft-close-steps-report

- [x] 1.1 Trial balance through `TrialBalanceService::compute()`; complete only when it returned a trial balance.
- [x] 1.2 `skippedSteps` in the run report, with a warning log per skipped step.
- [x] 1.3 Replace the class-name strings with `::class` (FX revaluation, trial balance; the two nonexistent classes are gone).
- [x] 1.4 Lease postings and revenue cut-off reported as skipped with their reason.
- [x] 2.1 Unit tests in `SoftCloseExecutorTest` for each scenario.
- [x] 3.1 Revenue cut-off posting through `RevenueRecognitionService` (built by ConductionNL/shillinq#4367, PR #4425, merged).
- [x] 3.2 Archive this change after the merge.
