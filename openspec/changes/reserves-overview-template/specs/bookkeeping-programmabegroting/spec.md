## MODIFIED Requirements

### Requirement: Reserves have a multi-year overview (REQ-PSRI-002)

A multi-year overview SHALL show, per reserve and year, the opening balance, additions, withdrawals
and closing balance for the year asked for and the four years after it. The figures SHALL come from the
report template `reserves-overview` rendered by OpenRegister's report engine, limited to the
administration the user may read. Shillinq SHALL carry no report code of its own for it.

#### Scenario: The template gives the same figures

- **GIVEN** a fixture of reserves and mutations and the figures the former overview code produced for it
- **WHEN** the template `reserves-overview` renders through the engine for the same year and administration
- **THEN** every figure equals the former output, or `design.md` names each deliberate difference

#### Scenario: The screen and the route read the engine

- **GIVEN** the reserves overview in Shillinq
- **WHEN** a user opens it, or a caller asks for its figures or an export
- **THEN** the figures come from the engine (json for the screen; csv, xlsx, ods, html and pdf for exports and schedules)
- **AND** the user's read rights limit what is counted

#### Scenario: The app's own report code is gone

- **GIVEN** Shillinq main after this change
- **WHEN** the tree is searched for `ReserveOverviewController` and `ReserveBalances::overview`
- **THEN** they no longer exist, and the route `/api/v1/public-sector/reserves/overview` is removed or answers from the engine render
