## ADDED Requirements

### Requirement: The trial balance SHALL be a report template on OpenRegister's report engine

Shillinq SHALL ship the trial balance as the report template `statement-trial-balance` in OpenRegister's `report-templates` register, and SHALL carry no report code of its own for it.

#### Scenario: The template gives the same figures
- GIVEN a fixture of `GLLine` objects and the figures the current trial balance code produces for it
- WHEN the template `statement-trial-balance` renders through the engine for the same administration and period
- THEN every debit, credit and side total equals the old output, and the change names each deliberate difference
- @e2e exclude a figures contract with no screen of its own; covered by tests/Unit/Settings/TrialBalanceReportTemplateTest.php::testTheTemplateGivesTheSameFigures

#### Scenario: The screen and the route read the engine
- GIVEN the trial balance in shillinq
- WHEN a user opens it or a caller asks for its figures or an export
- THEN the figures come from the engine (json output, or the engine's csv, xlsx, ods, html and pdf writers), exports and schedules use the engine's, and the user's read rights limit what is counted

#### Scenario: The app's own report code is gone
- GIVEN shillinq main after this change
- WHEN the tree is searched for `TrialBalanceReportGenerator`
- THEN it no longer exists, its catalogue entry and route are removed or answer from the engine render, and gate-119's count for the app is not higher
