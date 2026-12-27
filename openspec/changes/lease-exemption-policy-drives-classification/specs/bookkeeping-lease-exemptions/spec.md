# Delta: bookkeeping-lease-exemptions

## MODIFIED Requirements

### Requirement: A lease's classification follows the portfolio exemption policy

A lease's classification SHALL be derived from the `LeasePortfolioExemption` policy in
effect at its commencement date (the policy with the latest effective date on or
before it), unless the lease is marked `classificationOverride` with a
`classificationRationale`. The policy applied is recorded in `exemptionPolicy`.

#### Scenario: A lease's classification follows the portfolio policy

- **GIVEN** a `LeasePortfolioExemption` that elects the short-term exemption for vehicles
- **WHEN** a 12-month vehicle lease is created
- **THEN** its classification is `short-term-exempt` unless it is overridden with a rationale

#### Scenario: Low-value classification compares the asset value with the threshold

- **GIVEN** a policy with a low-value threshold of 5,000
- **WHEN** a lease of an asset worth less than the threshold is created
- **THEN** it is classified `low-value-exempt`

#### Scenario: Raising the threshold supersedes the policy

- **GIVEN** a policy from 2024-01-01 with a threshold of 5,000
- **WHEN** the entity raises the threshold to 7,000 on 2024-07-01
- **THEN** a new policy record supersedes the old one, earlier leases keep the old threshold, and the disclosure table carries a reconciliation note

### Requirement: Exempt-lease expense posts to the dedicated accounts

#### Scenario: Exempt lease expense is posted to the lease expense account

- **GIVEN** a short-term-exempt lease with a payment due
- **WHEN** the period-end posting runs
- **THEN** the expense is posted to the account with subtype `short-term-lease-expense`, and a missing account raises the error the spec names

### Requirement: An extended short-term lease is reclassified

#### Scenario: Extending a short-term lease reclassifies it

- **GIVEN** a short-term-exempt lease extended beyond 12 months
- **WHEN** the extension is agreed
- **THEN** the earlier exempt postings are reversed and the lease opens a right-of-use asset and liability from the extension date
