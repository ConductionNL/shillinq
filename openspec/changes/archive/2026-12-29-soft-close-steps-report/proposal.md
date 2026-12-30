# Proposal: soft-close-steps-report

## Why

The nightly soft close probed three services by class-name strings. Two of the classes do not exist (`Ifrs15\RevenueRecognitionService`, `Ifrs16\LeasePostingService`), and `TrialBalanceService` has no `generate()`, so the trial-balance step did nothing and still reported `trialBalanceComplete: true`. A period could look closed while a step silently did nothing.

## What changes

- The trial-balance step calls `TrialBalanceService::compute()` and reports `trialBalanceComplete` true only when it returned a trial balance.
- The run report gains `skippedSteps`: each step that did no work is listed with its reason, logged once at warning level, and not counted as done.
- Every service the executor looks up is referenced by `::class`, so a wrong name fails static analysis instead of the close.
- The lease-postings step is reported as skipped ("no lease posting service"); an IFRS 16 lease posting service is a feature of its own and out of scope.
- The revenue cut-off step resolves `RevenueRecognitionService`, which only computes recognition (`computeRecurring`) and has no posting method, so the step is reported as skipped with that reason. Posting the period's recognition is a follow-up story.

Source: ConductionNL/shillinq#4330 (from #1116).
