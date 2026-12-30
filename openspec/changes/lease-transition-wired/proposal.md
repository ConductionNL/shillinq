# Lease transition wired

## Why
`LeaseTransitionWizard::compute()` had no production caller. A bookkeeper adopting IFRS 16 could not move existing leases onto it (REQ-DGAAP-007).

## What changes
- A `LeaseTransition` record (administration, transition date, method, practical expedients) with a `run` lifecycle transition from `draft` to `posted`.
- `PostLeaseTransitionAction` runs on `run`: it calls `LeaseTransitionPosting`, which loads the administration's active leases, computes the transition with the wizard and posts one opening journal entry.
- An index page and menu entry, as manifest configuration. No controller and no background job.

## Impact
Register version 0.7.12. Follows ADR-031 (schema-declarative lifecycle) and ADR-037 (register and manifest fragments).
