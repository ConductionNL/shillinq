## ADDED Requirements

### Requirement: The IFRS 16 transition is run from a lifecycle transition

A bookkeeper SHALL move the active leases onto IFRS 16 by running a `LeaseTransition` record.

#### Scenario: Modified retrospective transition
- **GIVEN** active leases and a transition date
- **WHEN** the bookkeeper runs the transition with the modified retrospective method and the chosen practical expedients
- **THEN** each lease gets its right-of-use asset and liability as `LeaseTransitionWizard::compute()` returns, in one balanced opening journal entry, with no opening retained-earnings adjustment

#### Scenario: Full retrospective transition
- **GIVEN** the same leases
- **WHEN** the bookkeeper chooses full retrospective
- **THEN** any catch-up that keeps the entry balanced is posted to opening retained earnings
