# A refund is a credit line on the month's invoice

## Why

Dossiq sends a tenant's refund for a month (`case_refund`) as a line with a negative unit price.
Shillinq refused it: the flat plan, the meter reading and the invoice line all required an amount
of zero or more, so a month with one refund could not become an invoice at all (seen live on the
Zuiddrecht set, Waterland 2026-11).

## What changes

- A line with a negative unit price is a credit line. It becomes a `MeterReading` on a flat
  `UsageRatePlan` at that negative price and lands as a `BillableInvoiceLine` with a negative cost
  and VAT on the same invoice.
- A month whose lines add up below zero is refused with the total, and nothing is written.
- `UsageRatePlan.unitPriceCents`, `MeterReading.ratedAmount`, `BillableInvoiceLine.costAmount` and
  `vatAmount` no longer have a minimum of zero. The invoice totals keep theirs.

## Decision

Lane decision (4 Dec 2026, Ruben asleep, the lane decides): a credit line on the same invoice,
not a credit note. It is what dossiq already sends, it keeps one invoice per month, and Dutch
invoices may carry negative lines. A month below zero (more refunds than usage) needs a credit
note; that is out of scope and stays refused.
