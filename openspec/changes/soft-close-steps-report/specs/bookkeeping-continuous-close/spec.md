## ADDED Requirements

### Requirement: A soft-close step that does no work SHALL be reported as skipped

The nightly soft close MUST list every step that did no work in the run report's `skippedSteps`, with the step name and the reason, and MUST log it once at warning level. A skipped step MUST NOT be counted as done: it adds nothing to the posting counts, and `trialBalanceComplete` is true only when `TrialBalanceService::compute()` returned a trial balance. The executor MUST reference each service it delegates to by class constant, never by a class-name string.

#### Scenario: The trial balance is generated
@e2e exclude covered by tests/Unit/Service/SoftCloseExecutorTest.php (phpunit)

- **GIVEN** an administration with postings in the period
- **WHEN** `SoftCloseJob` runs the soft close
- **THEN** the trial-balance step calls `TrialBalanceService::compute()` for the administration and period
- **AND** `trialBalanceComplete` is true only when that call returned a trial balance

#### Scenario: A step without a service is reported as skipped
@e2e exclude covered by tests/Unit/Service/SoftCloseExecutorTest.php (phpunit)

- **GIVEN** no lease posting service exists
- **WHEN** the soft close runs
- **THEN** the run report lists the lease-postings step as skipped with the reason "no lease posting service"
- **AND** it is logged once at warning level and not counted as done

#### Scenario: Revenue cut-off without a posting method is reported as skipped
@e2e exclude covered by tests/Unit/Service/SoftCloseExecutorTest.php (phpunit)

- **GIVEN** `RevenueRecognitionService` only computes recognition and has no cut-off posting method
- **WHEN** the soft close runs
- **THEN** the revenue-cutoff step is listed as skipped with that reason and adds no postings

#### Scenario: No step hides behind a class-name string
@e2e exclude covered by tests/Unit/Service/SoftCloseExecutorTest.php (phpunit)

- **GIVEN** `SoftCloseExecutor`
- **WHEN** it is searched for `container->has('` with a class name in a string
- **THEN** there is none: each delegate is referenced by `::class`
