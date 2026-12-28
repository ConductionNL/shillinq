## MODIFIED Requirements

### Requirement: REQ-LBT-011 A missing role is refused by name

#### Scenario: A BBV administration books its input VAT

- **GIVEN** an administration seeded from `rgs-bbv.json`
- **WHEN** a caller of `postDirect` resolves the input VAT role
- **THEN** the chart marks account 1150 for it, carried by exactly one account, and the posting books

#### Scenario: A role BBV has no account for stays refused by name

- **GIVEN** a role for which the BBV chart has no fitting account
- **WHEN** a caller resolves it
- **THEN** it is refused naming the role and the administration, and the seed documents why that role stays unmarked
