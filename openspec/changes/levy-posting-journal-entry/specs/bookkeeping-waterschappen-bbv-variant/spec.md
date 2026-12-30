## MODIFIED Requirements

### Requirement: REQ-WSB-004 The system SHALL declare a `WaterBoardLevyPosting` register for the three sector-specific belastingen

#### Scenario: The schema has English names

- **GIVEN** the register after this change
- **WHEN** its schemas are listed
- **THEN** `WaterBoardLevyPosting` carries `levyType`, `assessmentYear`, `rateBasis`, `rate`, `assessmentAmount` and `journalEntryId`, and objects stored under `WaterschapHeffingPosting` are moved by the schema rename step

#### Scenario: A purification levy assessment materialises a balanced journal entry

- **GIVEN** the water board administration with the levy-posting schema declared
- **WHEN** a `WaterBoardLevyPosting` with `levyType: 'zuiveringsheffing'` and `assessmentAmount: 1500.00` is saved with `state: 'posted'`
- **THEN** a `JournalEntry` of subtype `manual` exists with a balanced two-line transaction, and it references the posting through `sourceReference`
