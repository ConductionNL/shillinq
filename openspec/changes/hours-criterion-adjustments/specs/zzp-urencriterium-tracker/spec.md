## MODIFIED Requirements

### Requirement: REQ-URC-005 WBSO-uren dubbeltelling

#### Scenario: WBSO-S&O-uren tellen mee

- **GIVEN** 320 S&O hours for 2026 in the WBSO administration
- **WHEN** the hours criterion tally runs
- **THEN** those 320 hours count under R_AND_D_WBSO, and S&O hours already in time tracking are not added again
