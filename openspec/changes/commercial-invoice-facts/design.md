# Design: commercial-invoice-facts

## D1. Late is a state, set nightly, not a computed flag

Options: (a) a computed `isOverdue` flag evaluated at read time, (b) a nightly job
that moves `issued` to `overdue`.

Chosen: (b). The dashboard, the dunning pass, the invoice list filters and the
portal all already read `lifecycleState`; a computed flag would be a second truth
beside it, and register queries cannot filter on a value computed in PHP. The
transition `mark-overdue` is declared, audited and already run by the dunning
pass, so the job only widens who gets it: every administration, not only those
with automatic reminders. The window between midnight and the job is at most a
day, which the board's "te laat" accepts. The dunning pass keeps calling the same
transition; running it on an invoice that is already `overdue` is a no-op.

## D2. paidAt comes from the settling payment

`paidAt` is the `paymentDate` of the payment (or the bank match) that brings
`amountDue` to zero, written by the same code that books it
(PaymentReconciliationService). A partial payment does not set it. A reversal
that makes `amountDue` positive again clears it. Read-only in the API.

## D3. Typed source next to the string

`sourceLead` / `sourceContract` are new, optional UUID references. The string
`relatedOpportunityReference` is not removed or reinterpreted; on save, when it
holds a UUID that resolves to a pipelinq lead or salesContract, the matching typed
field is filled if empty. Nothing else changes for existing callers.
