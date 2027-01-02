## MODIFIED Requirements

### Requirement: REQ-EMU-003 EMU-saldo per CBS-template

The system SHALL present the calculated EMU balance in the exact format of the CBS EMU survey, with all required intermediate rows, rendered by OpenRegister's report engine from the template `emu-balance-report`.

#### Scenario: The template gives the same figures
- **GIVEN** a fixture of `EMUReport` and `EMUAdjustment` objects and the ten rows `renderCbsTussenregels()` produces for it
- **WHEN** the template `emu-balance-report` renders through the engine for the same report
- **THEN** every row equals the old output

#### Scenario: The screen and the export read the engine
- **GIVEN** the EMU balance report in shillinq
- **WHEN** a user opens it or exports it
- **THEN** the rows come from the engine render, the export is one of the engine's writers, and the user's read rights limit which adjustments are counted

#### Scenario: The app's own report code is gone
- **GIVEN** shillinq main after this change
- **WHEN** the tree is searched for `renderCbsTussenregels` and `sumByType`
- **THEN** neither exists, and gate-119's count for the app is not higher
