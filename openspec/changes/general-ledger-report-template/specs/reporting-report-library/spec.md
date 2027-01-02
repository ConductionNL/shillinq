## MODIFIED Requirements

### Requirement: The general ledger report SHALL give one card per account with a running balance

Shillinq SHALL ship the general ledger report as the report template `statement-general-ledger-report` in OpenRegister's `report-templates` register, and SHALL carry no report code of its own for it. The catalogue entry `general-ledger` MUST name that template and offer csv, xlsx, ods, html and pdf; generating it MUST render the template through OpenRegister's report engine with the administration and period as parameters. The template MUST list every `GLLine` of the administration and period as a row with account number, line number, transaction id, description, side and amount, sorted by account number, and MUST give each account's debit and credit total, whose difference is the account's closing running balance. The period is required; the engine lists and counts with the read rights of whoever renders the report.

#### Scenario: The template gives the same figures
- **GIVEN** a fixture of `GLLine` objects and the report the removed `GeneralLedgerReportGenerator` produced for it
- **WHEN** the template `statement-general-ledger-report` renders through the engine for the same administration and period
- **THEN** every line of the old report SHALL be a row of the template, each account's debit and credit total SHALL equal the old card's, and their difference SHALL equal the card's last running balance, and the change names each deliberate difference

@e2e exclude a figures contract with no screen of its own; covered by tests/Unit/Settings/GeneralLedgerReportTemplateTest.php::testTheTemplateListsTheSameLines and ::testTheTemplateGivesTheSameTotalsPerAccount (phpunit)

#### Scenario: Period filter narrows the lines
- **WHEN** a user generates `general-ledger` for period `P2026-03`
- **THEN** only `GLLine` objects with that `periodId` SHALL be listed or counted

@e2e exclude covered by tests/Unit/Settings/GeneralLedgerReportTemplateTest.php::testThePeriodParameterNarrowsTheLines (phpunit)

#### Scenario: The screen and the route read the engine
- **GIVEN** the general ledger report in shillinq
- **WHEN** a user opens it or a caller asks for its figures or an export
- **THEN** the file SHALL come from the engine's writers (csv, xlsx, ods, html or pdf), exports and schedules SHALL use the engine's, and the user's read rights SHALL limit what is listed and counted

@e2e exclude covered by tests/Unit/Reporting/EngineTemplateReportTest.php::testTheGeneralLedgerEntryNamesItsTemplate (phpunit)

#### Scenario: The app's own report code is gone
- **GIVEN** shillinq main after this change
- **WHEN** the tree is searched for `GeneralLedgerReportGenerator`
- **THEN** it SHALL no longer exist, and its catalogue entry SHALL answer from the engine render

@e2e exclude a code-absence contract; covered by tests/Unit/Reporting/ReportGeneratorCatalogueContractTest.php (phpunit), which lists the generators the service discovers
