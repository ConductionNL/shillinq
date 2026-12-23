# Spec: wbso-uren-tagging-and-export (delta)

## ADDED Requirements

### Requirement: REQ-H2H-WBSO-001 · The WBSO guard cuts over to humaniq only on a proven identical period

`WBSOExportValidationGuard` SHALL keep reading `UrenRegistratie` until
`occ shillinq:hours:compare-period` has shown, on every reachable install and
export period, the same entries and hours per person from both sources (exit 0).
Exit 1 (a difference) and exit 2 (humaniq did not answer) SHALL block the cutover.
Where a humaniq hour's WBSO tags are kept SHALL be decided first.

#### Scenario: A differing period blocks the cutover
@e2e exclude covered by tests/Unit/Command/HoursPeriodCompareCommandTest.php::testADifferenceExitsOne (phpunit)

- **GIVEN** a period in which `UrenRegistratie` holds 40 hours for Daan de Wit and humaniq holds 38
- **WHEN** the comparison runs over that period
- **THEN** it exits 1 and names Daan de Wit with both counts
- **AND** the guard keeps reading `UrenRegistratie`

#### Scenario: Without humaniq nothing is proven
@e2e exclude covered by tests/Unit/Command/HoursPeriodCompareCommandTest.php::testAnUnansweredHumaniqIsUnproven (phpunit)

- **GIVEN** humaniq does not answer
- **WHEN** the comparison runs
- **THEN** it exits 2 and reports no count as equal
