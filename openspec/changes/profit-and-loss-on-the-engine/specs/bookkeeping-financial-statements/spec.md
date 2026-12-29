## ADDED Requirements

### Requirement: The profit and loss statement is a report template on the engine (REQ-RFS-005)

Shillinq SHALL ship the profit and loss statement as the report template
`statement-profit-and-loss-statement` in OpenRegister's `report-templates` register, and the profit
and loss page, its route, its exports and its schedules SHALL read the engine's render of it. The app
SHALL carry no profit and loss report code of its own.

#### Scenario: The template gives the same figures

- GIVEN a fixture of objects and the figures the current profit and loss statement code produces for it
- WHEN the template `statement-profit-and-loss-statement` renders through the engine for the same period and filters
- THEN every figure equals the old output, or this change names each deliberate difference

#### Scenario: The screen and the route read the engine

- GIVEN the profit and loss statement in shillinq
- WHEN a user opens it or a caller asks for its figures or an export
- THEN the figures come from the engine (json output, or the engine's csv, xlsx, ods, html and pdf writers), exports and schedules use the engine's, and the user's read rights limit what is counted

#### Scenario: The app's own report code is gone

- GIVEN shillinq main after this change
- WHEN the tree is searched for `ProfitLossReportGenerator`, `ProfitLossComparison` and `StatementCalculator::resultsBetween`
- THEN they no longer exist, their routes are removed or answer from the engine render, and gate-119's count for the app is not higher

### Requirement: A result line says on which side of the result it counts (REQ-RFS-006)

The result stamp on a GL line SHALL write `resultSection`: `revenue` when the line's account has type
`revenue`, `expense` when it has type `expenses`. A balance sheet line SHALL carry no `resultSection`.

#### Scenario: A revenue line

- GIVEN a posted GL line on account 8000 of type `revenue`
- WHEN the line is stamped
- THEN its `accountClass` is `pnl` and its `resultSection` is `revenue`

#### Scenario: A balance sheet line

- GIVEN a posted GL line on account 1100 of type `assets`
- WHEN the line is stamped
- THEN its `accountClass` is `balance` and it carries no `resultSection`
