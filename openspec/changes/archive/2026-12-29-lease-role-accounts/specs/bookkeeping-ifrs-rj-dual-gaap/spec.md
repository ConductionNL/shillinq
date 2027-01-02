## ADDED Requirements

### Requirement: A lease journal line resolves to a ledger account of the administration's chart (REQ-DGAAP-012)

Every subtype an IFRS 16 lease journal line carries, and the opening retained-earnings catch-up of a full retrospective transition, SHALL be a posting role. A lease line SHALL resolve to the account an installation-wide override names, else the account the administration's chart marks for the role, else, for a chart that marks no role at all, the RGS 3.5 MKB default. A chart that marks roles but not this one SHALL be refused naming the role.

#### Scenario: A lease journal line resolves to the chart's account

- **GIVEN** an administration whose chart maps the role `lease-liability-noncurrent` to an account
- **WHEN** a lease journal line with subtype `lease-liability-noncurrent` is resolved
- **THEN** it names that account

#### Scenario: Without a mapping the MKB default applies

- **GIVEN** an administration whose chart maps none of the lease roles
- **WHEN** the right-of-use subtype `rou-vehicles` is resolved
- **THEN** it names the default account `ChartRoleAccounts::DEFAULTS` gives for it

#### Scenario: Opening retained earnings has a role

- **GIVEN** the full retrospective transition of shillinq#4337
- **WHEN** its catch-up line is resolved
- **THEN** it names the chart's opening retained-earnings account
