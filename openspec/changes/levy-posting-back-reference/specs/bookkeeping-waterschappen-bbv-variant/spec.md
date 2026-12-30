## MODIFIED Requirements

### Requirement: REQ-WSB-004 The system SHALL declare a `WaterBoardLevyPosting` register for the three sector-specific belastingen

#### Scenario: A posted levy points to its journal entry

- **GIVEN** a `WaterBoardLevyPosting` with an assessment amount and both accounts
- **WHEN** it moves to `posted`
- **THEN** its `journalEntryId` holds the id of the GLTransaction that `MaterialiseGlTransactionAction` wrote

<!-- @e2e exclude the back-reference is written inside the lifecycle action, covered by LevyPostingTest::testAFirstPostingBooksATransactionAndPointsToIt, testAPostedLevyPointsToTheTransactionBookedForIt and testALevyWithATransactionIdCopiesItToJournalEntryId; no UI or route of its own -->
