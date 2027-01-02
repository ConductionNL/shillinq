## ADDED Requirements

### Requirement: The balance sheet is a report template on the report engine

Shillinq SHALL ship the balance sheet as the report template `statement-balance-sheet` in its register configuration, rendered by OpenRegister's report engine for one administration as of one date, with the reader's rights. Every figure SHALL equal what the former balance sheet code produced for the same books, except the differences the change names. The balance sheet screen, its route, its exports and its schedules SHALL read the engine's render, and the app SHALL keep no balance sheet code of its own.

#### Scenario: The template gives the same figures
- **GIVEN** a fixture of objects and the figures the current balance sheet code produces for it
- **WHEN** the template `statement-balance-sheet` renders through the engine for the same period and filters
- **THEN** every figure equals the old output, or the OpenSpec change names each deliberate difference

#### Scenario: The screen and the route read the engine
- **GIVEN** the balance sheet in shillinq
- **WHEN** a user opens it or a caller asks for its figures or an export
- **THEN** the figures come from the engine (json output, or the engine's csv, xlsx, ods, html and pdf writers), exports and schedules use the engine's, and the user's read rights limit what is counted

#### Scenario: The app's own report code is gone
- **GIVEN** shillinq main after this change
- **WHEN** the tree is searched for `BalanceSheetReportGenerator` and the balance sheet part of `StatementCalculator`
- **THEN** they no longer exist, their routes are removed or answer from the engine render, and gate-119's count for the app is not higher

#### Scenario: Lines stored in an earlier year count on the balance date
@e2e exclude covered by tests/Unit/Reporting/Statement/BalanceSheetTemplatePeriodTest.php (phpunit: the template declares `dateField: postingDate` and `cumulative: true`, no section opts out, and the result sections keep their own bounds); a render against real books needs the engine's cumulative period (ConductionNL/openregister#22343)
- **GIVEN** books whose ledger lines were stored in earlier years than the fiscal year of the balance date
- **WHEN** the template renders for a balance date
- **THEN** every counting line posted up to and including that date is counted, whenever it was stored
- **AND** the running result still counts only the lines posted from the first day of the fiscal year

### Requirement: A ledger line carries its posting date

Every counting ledger line SHALL carry its transaction's posting date as `postingDate` (YYYY-MM-DD), stamped with `accountClass` and `countsInResult`, so a report can count lines up to a date without reading their transactions.

#### Scenario: A ledger line carries its posting date
- **GIVEN** a transaction posted with posting date 2026-03-31T10:00:00+00:00
- **WHEN** its lines are stamped
- **THEN** each line carries `postingDate` 2026-03-31

#### Scenario: A line stamped before it carried a date is dated on its next stamp
- **GIVEN** a line stamped with `accountClass` and `countsInResult` but no `postingDate`
- **WHEN** its transaction is stamped again
- **THEN** the line gets its posting date and nothing else changes

### Requirement: A balance sheet account figure opens the lines of its account

Each account row of the engine balance sheet SHALL open the posted ledger lines of that account, read as GLLine objects from OpenRegister with the reader's rights, so the drill-down of REQ-RFS-003 stays without an app endpoint. The row's key SHALL be the account number. A parent account of the roll-up SHALL list only the lines booked on it directly. This is a deliberate difference from the old drill-down: the page lists every counting line of the account that the reader may read, not yet narrowed to the balance sheet's administration and balance date, because those workspace values do not travel with the route. Narrowing them follows in its own story.

#### Scenario: An account row opens its ledger lines
- **GIVEN** the balance sheet shows account 1300 under Assets
- **WHEN** the user opens that row
- **THEN** the page AccountLedgerLines opens for account 1300 and lists the counting GLLine objects booked on it that the user may read
- **AND** each line opens its transaction
