# bookkeeping-bbv-compliance (delta)

## ADDED Requirements

### Requirement: REQ-BBV-014 Moving an administration into BBV mode maps every account

An administration moving into BBV mode SHALL get a proposed RGS-decentraal code for every
ledger account without one, and the move SHALL NOT finish while an account has neither a code
nor a proposal (the mapping step of REQ-BBV-001). The move is the self-transition `enterBbv` of the Administration lifecycle;
it sets `bbvCompliance` on the administration.

#### Scenario: The migration proposes a code per account
@e2e exclude a server-side rule (computation, validation, authorisation or storage) with no screen of its own; covered by tests/Unit/Lifecycle/Action/ProposeRgsCodesActionTest.php and tests/Unit/Guard/RgsMappingGuardTest.php (phpunit)

- **GIVEN** an administration with ledger accounts without `rgsDecentraalCode`
- **WHEN** it is moved into BBV mode
- **THEN** every account gets a proposed D-code from `RgsAccountMapper`, and the move does not finish while an account has none
