## ADDED Requirements

### Requirement: REQ-DGAAP-007a: A bookkeeper moves existing leases onto IFRS 16 with a chosen transition method

A bookkeeper MUST be able to record a lease transition for an administration with a transition date, a method (`modified-retrospective` or `full-retrospective`) and the chosen practical expedients, and run it. Running it MUST compute the opening balances of every active lease contract of that administration with `LeaseTransitionWizard::compute()` and store the totals on the record, which then stands as `posted`.

#### Scenario: Modified retrospective transition

- **GIVEN** active leases of administration "adm-1" and a transition date of 2026-01-01
- **WHEN** the bookkeeper runs the transition with the modified retrospective method and the chosen practical expedients
- **THEN** each lease gets its right-of-use asset equal to its liability, with no opening retained-earnings adjustment, as `LeaseTransitionWizard::compute()` returns
- **AND** leases of other administrations and leases that are not active are left out

@e2e exclude covered by tests/Unit/Lifecycle/Action/RunLeaseTransitionActionTest.php (phpunit, through the action); the page and the run button have no Playwright test yet

#### Scenario: Full retrospective transition

- **GIVEN** the same leases
- **WHEN** the bookkeeper chooses full retrospective
- **THEN** the catch-up between the right-of-use assets and the liabilities is posted to opening retained earnings

@e2e exclude covered by tests/Unit/Lifecycle/Action/RunLeaseTransitionActionTest.php::testFullRetrospectivePostsTheCatchUpToRetainedEarnings (phpunit); the page and the run button have no Playwright test yet
