## ADDED Requirements

### Requirement: The soft close posts the period's recognised revenue once

`RevenueRecognitionService::postCutoff(administrationId, periodId)` MUST post the administration's
recognised recurring revenue of the yyyy-mm period as one journal entry, debit the configured
accrued-revenue account and credit the configured revenue account, dated on the period's last day.
Each entry MUST carry `sourceDocumentUri` `revenue-cutoff/<administrationId>/<periodId>`. When the
period already carries the amount, nothing MUST be posted; when it carries another amount, that amount
MUST be reversed and the new amount posted fresh (REQ-IFRS15-007). Without both accounts configured, or
for a period that is not a month, nothing MUST be posted and the reason MUST be returned.

#### Scenario: The period's recognition is posted

- **GIVEN** sales order lines with recurring revenue falling in the period
- **WHEN** the soft close runs
- **THEN** the revenue-cutoff step posts the period's recognition through `RevenueRecognitionService::postCutoff()`, reports how many entries it posted in `revenuePostings`, and is not listed in `skippedSteps`

@e2e exclude covered by tests/Unit/Service/Revenue/RevenueCutoffPostingTest.php::testTheSoftClosePostsThePeriodsRecognition (phpunit; a nightly background job, no UI or route)

#### Scenario: A rerun posts nothing twice

- **GIVEN** the period's recognition was already posted
- **WHEN** the soft close runs again
- **THEN** no second entry is written

@e2e exclude covered by tests/Unit/Service/Revenue/RevenueCutoffPostingTest.php::testARerunPostsNothingTwice (phpunit; a nightly background job, no UI or route)

#### Scenario: A changed amount is reversed and posted fresh

- **GIVEN** the period carries an earlier cut-off of EUR 1,500
- **WHEN** the recognition is now EUR 1,200
- **THEN** a reversal of EUR 1,500 and a fresh entry of EUR 1,200 are posted, and a further rerun posts nothing

@e2e exclude covered by tests/Unit/Service/Revenue/RevenueCutoffPostingTest.php::testAChangedAmountIsReversedAndPostedFresh (phpunit)
