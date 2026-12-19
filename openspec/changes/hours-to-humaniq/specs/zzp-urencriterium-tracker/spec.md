# Spec: zzp-urencriterium-tracker (delta)

## ADDED Requirements

### Requirement: REQ-H2H-URC-001 · The urencriterium count cuts over to humaniq only on a proven identical year

`UrencriteriumGuard` SHALL keep aggregating `UrenRegistratie` until
`occ shillinq:hours:compare-urencriterium --year` has counted each person's full
year through `currentYtdHours()` from both sources with identical counts on every
reachable install (exit 0). Exit 1 (a difference) and exit 2 (humaniq did not
answer) SHALL block the cutover.

#### Scenario: An identical year allows the cutover

- **GIVEN** both sources count 1,312 hours for Femke Jansen in 2026
- **WHEN** the comparison runs for 2026
- **THEN** it exits 0 for that administration

@e2e exclude covered by tests/Unit/Command/HoursUrencriteriumCompareCommandTest.php::testAnIdenticalYearAllowsTheCutover (phpunit)

#### Scenario: One differing person blocks it

- **GIVEN** humaniq holds a rejected entry of 8 hours that `UrenRegistratie` counts as approved
- **WHEN** the comparison runs
- **THEN** it exits 1, naming the person with both counts
- **AND** the guard keeps aggregating `UrenRegistratie`

@e2e exclude covered by tests/Unit/Command/HoursUrencriteriumCompareCommandTest.php::testOneDifferingPersonBlocksTheCutover (phpunit)
