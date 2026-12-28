## MODIFIED Requirements

### Requirement: REQ-CF-016: PDF export for bank/accountant meetings

The system MUST export the 13-week cashflow forecast for a bank or accountant meeting through the report template `cash-flow-forecast`, which shillinq ships in its register configuration and OpenRegister's report engine renders. The export SHALL include the week-by-week horizon table (inflows, outflows, net, closing balance, buffer status), the top 5 customers by outstanding receivables with their payment behaviour, and the recurring costs breakdown. Shillinq SHALL carry no report code of its own for it.

#### Scenario: The template gives the same figures

- **GIVEN** a fixture of a horizon, its weeks, its receivables projections and the administration's recurring costs, and the figures the old cash flow export produced for it
- **WHEN** the template `cash-flow-forecast` renders through the engine for the same horizon and administration
- **THEN** every figure equals the old output, or this change names the difference

#### Scenario: The screen and the route read the engine

- **GIVEN** the cash flow forecast screen in shillinq
- **WHEN** a user exports it, or a caller asks for its figures or an export
- **THEN** the figures come from the engine (json, or the engine's csv, xlsx, ods, html and pdf writers), exports and schedules are the engine's, and the user's read rights limit what is counted

#### Scenario: The app's own report code is gone

- **GIVEN** shillinq main after this change
- **WHEN** the tree is searched for `CashflowReport`, `CashflowExportService`, `CashflowPdfRenderer` and `CashflowExportController`
- **THEN** they no longer exist, `POST /api/cashflow/export-pdf` is removed, and gate-119's count for the app is not higher
