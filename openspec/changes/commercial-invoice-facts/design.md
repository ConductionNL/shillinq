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

## D2. paidAt is stamped on the transition into paid

Options: (a) the settling code writes the payment's `paymentDate`, (b) the
lifecycle stamps the moment of the transition into `paid`.

Chosen: (b). Four paths move an invoice to paid (provider capture in
PaymentReconciliationService, the bank match, payment plans, webshop orders);
a `set-fields` action with `@now` on the declared transitions `mark-paid` and
`pay-overdue` covers all of them and any path added later, with no code. The
cost: for a bank match the stamp is the day the match was made, not the
statement's value date; the dashboard counts per month, so that rarely moves an
invoice to another month. No transition leads out of `paid`, so nothing clears
it. Not read only: the settling code saves the whole invoice.

## D3. Typed source next to the string

`sourceLead` / `sourceContract` are new, optional UUID references. The string
`relatedOpportunityReference` is not removed or reinterpreted; on save, when it
holds a UUID that resolves to a pipelinq lead or salesContract, the matching typed
field is filled if empty. Nothing else changes for existing callers.
