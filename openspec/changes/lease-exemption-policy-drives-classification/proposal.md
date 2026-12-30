# Lease exemption policy drives classification and posting

## Why

`bookkeeping-lease-exemptions` says a lease's IFRS 16 classification follows the
administration's `LeasePortfolioExemption` policy, that exempt leases post their
expense to dedicated accounts, and that an exempt lease extended past 12 months is
reclassified. Five of its scenarios are marked `@e2e exclude` as spec drift
(found while reviewing shillinq#4604): the policy record exists, but no code reads
it. Story: ConductionNL/shillinq#4608.

## What changes

- A `LeaseExemptionClassifier` service derives a lease's classification from the
  policy in effect at its commencement date: short-term (IFRS 16.5) for an elected
  class with a term of at most 12 months and no purchase option, low-value
  (IFRS 16.6) for an elected class whose fair value when new is within the
  threshold, otherwise capitalised. A later policy supersedes an earlier one only
  from its own effective date, so earlier leases keep the old threshold.
- `LeaseContract` gains `assetFairValueWhenNew`, `purchaseOption`,
  `classificationOverride` and `exemptionPolicy` (schema 0.2.0, register 0.7.9). An
  operator override keeps its classification only with a rationale.
- A pre-save listener applies the classification when a lease is created.
- Exempt-lease expense posts to the account with subtype
  `short-term-lease-expense` or `low-value-lease-expense`, and a missing account
  raises the error REQ-LE-006 names.
- Extending a short-term-exempt lease beyond 12 months reverses the exempt postings
  and opens the right-of-use asset and liability from the extension date.

## Out of scope

The disclosure table's reconciliation note for a superseded threshold beyond what
`LeaseDisclosureService` already aggregates.
