## ADDED Requirements

### Requirement: The financial dashboard is a report template on the engine

Shillinq SHALL ship a report template `financial-dashboard` in its register configuration, as a
seed object of OpenRegister's `report-templates` register with `app: shillinq`. The template SHALL
count `GLLine` rows whose transaction is posted (`transactionId.state: posted`), dated by their
transaction's `postingDate`. Its section `ledgerByClass` SHALL sum `amount` per account type
(`accountRef.accountType`, rows `revenue` and `expenses`) split by `side`; its section
`cashMovements` SHALL sum `amount` per `side` over lines on accounts with
`cashFlowCategory: cash`. The dashboard's turnover, costs, margin and cash figures SHALL be read
from the template's render, so the reader's rights limit what is counted, and exports and
schedules SHALL be the engine's. The template's section `cashPosition` SHALL sum the same cash
lines per `side` without a date window (`dateField: none`), for the all-time cash position. The
open debtors figure SHALL come from the template `financial-open-receivables` (customer invoices in
`issued` or `overdue`), and the open creditors figure from `financial-open-payables` (AP
transactions in an open state) plus `financial-open-supplier-invoices` (approved supplier invoices
without an AP transaction, in euro cents), all without a date window.

#### Scenario: The template gives the same figures

- **GIVEN** a fixture of objects and the figures the current financial dashboard code produces for it
- **WHEN** the template `financial-dashboard` renders through the engine for the same period and filters
- **THEN** every figure equals the old output, or this change names each deliberate difference
- @e2e exclude a report computation, no screen of its own; asserted by the parity test of task 3

#### Scenario: The screen and the route read the engine

- **GIVEN** the financial dashboard in shillinq
- **WHEN** a user opens it or a caller asks for its figures or an export
- **THEN** the figures come from the engine (json output, or the engine's csv, xlsx, ods, html and
  pdf writers), exports and schedules use the engine's, and the user's read rights limit what is
  counted
- @e2e exclude covered by the dashboard's Playwright suite once task 4 points the screen at the engine

#### Scenario: The app's own report code is gone

- **GIVEN** shillinq main after this change
- **WHEN** the tree is searched for `FinancialDashboardController`, `FinancialDashboardService` and
  `FinancialSeriesCalculator`
- **THEN** they no longer exist, their routes are removed or answer from the engine render, and
  gate-119's count for the app is not higher
- @e2e exclude a property of the source tree, asserted by the gate run
