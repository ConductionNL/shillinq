# Lease transition wired

## Why

`LeaseTransitionWizard::compute()` calculates the IFRS 16 opening balances for the modified and the full retrospective method, but nothing calls it: a bookkeeper adopting IFRS 16 has no way to run it and works the opening balances out by hand (shillinq#1104, story shillinq#4337).

## What changes

- A `LeaseTransition` record (register fragment `bookkeeping-ifrs-16-lease.json`): the administration, the transition date, the method and the chosen practical expedients.
- Its `run` transition, from `draft` to `posted`, carries the lifecycle action `RunLeaseTransitionAction`. The action reads the administration's active lease contracts, calls `LeaseTransitionWizard::compute()` and stores the totals on the record: leases moved, total right-of-use asset, total lease liability, opening retained-earnings adjustment, each lease's recognition and the disclosure seed.
- An index page "IFRS 16 Transition" under IFRS 16 Leases; its create form is the standard schema form.
- The register moves to 0.7.9.

No controller or background job: the entry point is the declared transition, the pattern shillinq uses for its other lifecycle actions.

## Not in this change

Posting the opening entries as a GL transaction, and matching the page to board shillinq/ShLeaseTransition, follow as the story's next steps.
