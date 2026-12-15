---
kind: code
---

# Proposal: commercial-invoice-facts

## Summary

The commercial dashboard (design-system board conduction/LpCommercial, README
section "Het commerciële dashboard (14 Dec 2026)") reads shillinq's `ARInvoice`
for revenue, open and late invoices and paid revenue per month. Three facts it
needs are missing or only half there:

1. **Late.** `lifecycleState: overdue` is only set by the dunning pass, and only
   for administrations with automatic reminders on. Elsewhere an invoice past its
   due date stays `issued`, so a query on `overdue` misses it.
2. **Paid when.** An invoice has no `paidAt`. The date lives on the `Payment` that
   settles it (`paymentDate`) or in the bank match, which a register query on
   `ARInvoice` cannot reach.
3. **Where it came from.** The link to the pipelinq lead or contract is the free
   string `relatedOpportunityReference`. A dashboard cannot join on it.

The change also gives the Conduction example set a year of monthly invoices and
payments, plus last year for comparison, so the dashboard is not empty.

## Changes

- A daily job moves every `issued` invoice whose `dueDate` is before today to
  `overdue` through the declared `mark-overdue` transition, for every
  administration, independent of dunning. Dunning keeps its own pass.
- `ARInvoice.paidAt` (date-time, read-only), written when the payment that brings
  `amountDue` to zero is booked; cleared when that payment is reversed.
- `ARInvoice.sourceLead` and `ARInvoice.sourceContract`: typed references
  (`format: uuid`, `$ref` to pipelinq `lead` / `salesContract`), additive. The
  string `relatedOpportunityReference` stays and keeps working; when it holds a
  UUID that resolves, the typed field is filled from it.
- Example set `conduction`: monthly invoices and payments for this year and last.

All schema changes are additive.

## Out of scope

The pipelinq gaps on the same board (`lead.wonAt`/`closedAt`, `lead.lostReason`,
weighted forecast without `qualificationScore`) belong to pipelinq. The new
launchpad widget options (two-source gauge, comparison series, computed column)
belong to launchpad.
