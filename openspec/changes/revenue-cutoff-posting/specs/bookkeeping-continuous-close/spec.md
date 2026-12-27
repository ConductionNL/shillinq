## ADDED Requirements

### Requirement: The revenue cut-off step posts through the recognition service

The soft close's revenue-cutoff step MUST call `RevenueRecognitionService::postCutoff()` for the run's
administration and period and add the entries it posted to `revenuePostings` and `postingCount`. When
the service is absent, or returns a reason it could not post, the step MUST be listed in `skippedSteps`
with that reason and logged once at warning level.

#### Scenario: Without accounts the step is skipped with its reason

- **GIVEN** no accrued-revenue and revenue accounts are configured
- **WHEN** the soft close runs
- **THEN** `skippedSteps` lists revenue-cutoff with the reason "no accrued-revenue and revenue accounts configured for the revenue cut-off" and no entry is written

@e2e exclude covered by tests/Unit/Service/Revenue/RevenueCutoffPostingTest.php::testWithoutAccountsTheStepIsSkippedWithItsReason (phpunit)
