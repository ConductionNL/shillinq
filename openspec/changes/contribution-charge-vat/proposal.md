# Proposal: contribution-charge-vat

## Why

learniq bills academy course bookings to an employer through shillinq's contribution charge (contract `extracurricular-fee-to-shillinq` v1). That contract books one VAT-free amount, which is right for a school contribution but not for an academy course: its price is excluding VAT and the course carries a VAT rate of 21%.

Decided 29 Nov 2026 (coordinator, delegated by Ruben, option (a) of the learniq `academy-invoices-on-the-portal` T0/T2 question): the contribution charge gains an optional `vatRate`; the invoice line carries the VAT and books it to the output VAT account. School contributions without a `vatRate` stay VAT-free.

## What changes

- The raise call (`POST /apps/shillinq/api/contributions/raise` and its in-process twin) accepts an optional `vatRate`, a percentage from 0 to 100. Anything else is refused whole (400).
- With a rate above 0, `amount` (and a recipient's own `amount`) is the price excluding VAT. The invoice carries `netAmount` = amount, `vatAmount` = amount x rate rounded to cents, `grossAmount` = their sum, and its one line is standard-rated (category `S`, the rate). Issuing it books the VAT to output VAT through the existing ARInvoice posting (REQ-LPP-007, REQ-VBTW-004). The payment request asks the gross.
- Without a rate, or with rate 0, nothing changes: category `E`, no VAT.
- The contract moves to version 1.1 (additive).

## Out of scope

learniq's raise of each confirmed booking (learniq `academy-invoices-on-the-portal` T2). The `employer` portal audience for T3 is a separate shillinq change.
