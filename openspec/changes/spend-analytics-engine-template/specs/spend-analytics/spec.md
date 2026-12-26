## MODIFIED Requirements

### Requirement: The spend analytics report is a report template on OpenRegister's engine

The spend analytics report SHALL be the report template `spend-analytics`, shipped in shillinq's register configuration and rendered by OpenRegister's report engine. The app SHALL carry no report code of its own for it.

#### Scenario: The template gives the same figures
- GIVEN a fixture of objects and the figures the current spend analytics report code produces for it
- WHEN the template `spend-analytics` renders through the engine for the same period and filters
- THEN every figure equals the old output, or this change names each deliberate difference (the proposal's "Deliberate differences" lists them)

@e2e exclude the old service is removed in the same change, so a side-by-side comparison cannot run; the engine's figures are covered by tests/Unit/Service/SpendReportEngineTest.php (phpunit) and the template's shape by tests/Unit/Settings/SpendAnalyticsTemplateTest.php (phpunit)

#### Scenario: The screen and the route read the engine
- GIVEN the spend analytics report in shillinq
- WHEN a user opens it or a caller asks for its figures or an export
- THEN the figures come from the engine, exports and schedules use the engine's, and the user's read rights limit what is counted

#### Scenario: The app's own report code is gone
- GIVEN shillinq main after this change
- WHEN the tree is searched for `SpendAnalyticsService` and `SpendAggregation`
- THEN they no longer exist, `SpendAnalyticsController` stays as the thin membership route that answers from the engine render, `SpendAnalyticsServiceInterface` stays as the contract `SpendReportEngine` implements, and gate-119's count for the app is not higher
