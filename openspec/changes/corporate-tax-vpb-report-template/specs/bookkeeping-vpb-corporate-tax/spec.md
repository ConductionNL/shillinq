## ADDED Requirements

### Requirement: The corporate tax (Vpb) report is a report template on the engine

Shillinq SHALL ship the corporate tax (Vpb) report as the report template `corporate-tax-vpb-report`, rendered by OpenRegister's report engine, and SHALL carry no report code of its own for it.

#### Scenario: The template gives the same figures
- **GIVEN** a fixture of objects and the figures the current corporate tax (Vpb) report code produces for it
- **WHEN** the template `corporate-tax-vpb-report` renders through the engine for the same period and filters
- **THEN** every figure equals the old output, or this change names each deliberate difference

@e2e exclude a server-side computation with no screen of its own; covered by tests/Unit/Settings/CorporateTaxVpbReportTemplateTest.php (phpunit)

#### Scenario: The screen and the route read the engine
- **GIVEN** the corporate tax (Vpb) report in shillinq
- **WHEN** a user opens it or a caller asks for its figures or an export
- **THEN** the figures come from the engine (json output, or the engine's csv, xlsx, ods, html and pdf writers), exports and schedules use the engine's, and the user's read rights limit what is counted

@e2e exclude the engine render is server-side and the screen is not pointed at it yet (shillinq#4296 stays open for that step); covered for the figures by tests/Unit/Settings/CorporateTaxVpbReportTemplateTest.php (phpunit)

#### Scenario: The app's own report code is gone
- **GIVEN** shillinq main after this change
- **WHEN** the tree is searched for `TaxReportController`, `TaxReportCalculator`, `TaxReportService` and `VpbStatementRun`
- **THEN** they no longer exist, their routes are removed or answer from the engine render, and gate-119's count for the app is not higher

@e2e exclude a removal of server-side code with no screen of its own; checked by searching the tree for the four class names, which the review of the removal steps does
