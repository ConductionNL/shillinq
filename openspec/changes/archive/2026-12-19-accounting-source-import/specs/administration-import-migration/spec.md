## ADDED Requirements

### Requirement: REQ-AIM-011 — An import batch SHALL take its staged structure from an integriq accounting source

An ImportBatch with `sourceKind: accounting-source` MUST read ledger accounts, relations and journals through the named integriq connection, in the same normalised structure the auditfile parser produces, and MUST then run the unchanged mapping, dry-run and posting steps. shillinq MUST NOT call the accounting package directly.

#### Scenario: A live pull runs through the normal lifecycle
@e2e exclude a server-side pipeline step; covered by PHPUnit with a fake accounting source
- **GIVEN** an ImportBatch with `sourceKind: accounting-source`, connection `eboekhouden` and period 2026-11
- **WHEN** the batch is staged and dry-run
- **THEN** the staged structure equals the fake source's output, and the dry-run report has the same shape as for a file import

### Requirement: REQ-AIM-012 — Re-pulls SHALL be idempotent on the source reference

Posting MUST skip a record whose `sourceRef` is already booked with the same content hash, and MUST report, not overwrite, one whose hash changed.

#### Scenario: A re-run books nothing new
@e2e exclude covered by PHPUnit
- **GIVEN** a posted batch for 2026-11
- **WHEN** the same period is pulled and posted again with unchanged source data
- **THEN** no journal entry or customer is written and the report says every record was already booked

#### Scenario: An edited source mutation is reported
@e2e exclude covered by PHPUnit
- **GIVEN** a booked mutation whose amount changed in the source
- **WHEN** its period is pulled again
- **THEN** the report lists it as changed at the source and nothing is overwritten

### Requirement: REQ-AIM-013 — A reconciliation report SHALL compare trial balances per period

For every period of a parallel run shillinq MUST show, per ledger code, the source balance, the shillinq balance and the difference, list codes found on one side only, and mark the period reconciled only when every difference is 0.00.

#### Scenario: A reconciled period
- **GIVEN** source and shillinq balances that agree for every code in 2026-11
- **WHEN** the report runs
- **THEN** 2026-11 reads reconciled

#### Scenario: A drift is shown
- **GIVEN** source and shillinq balances for 2026-11 where code 8000 differs by 10.00 and code 9999 is in the source only
- **WHEN** the report runs
- **THEN** 2026-11 does not read reconciled, two accounts are counted as differing, and both codes are listed
