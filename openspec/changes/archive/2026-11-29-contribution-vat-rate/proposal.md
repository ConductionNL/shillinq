# Proposal: contribution-vat-rate

## Why

learniq's academy (change `academy-invoices-on-the-portal`) invoices an employer for each confirmed course booking through shillinq's contribution raise (`ContributionRaiseService::raise()`). That raise books one amount with no VAT, because school contributions are VAT-exempt. A course price is a price excluding VAT with its own rate (21 percent), so a booking invoiced through the unchanged raise would be short by the VAT.

Decided 29 Nov 2026 (coordinator, delegated by Ruben, option (a) of the learniq academy-invoices T0/T2 question): shillinq's contribution charge gains an optional `vatRate`; the invoice line carries the VAT and the invoice books it through the existing VAT path. School contributions without `vatRate` stay VAT-free.

## What changes

- The raise call accepts an optional `vatRate` (percent, 0 to 100). Absent, empty or 0 keeps today's exempt line (category E, rate 0).
- With a rate above 0 the charge's (or recipient's) amount is the price excluding VAT: the invoice carries `netAmount` = amount, `vatAmount` = amount x rate (rounded to cents), `grossAmount` = their sum, and one line of category S with that rate. The payment request asks the gross amount.
- A rate that is not a number from 0 to 100 refuses the call whole (400), like any other malformed call.

## Out of scope

The employer portal audience for the invoice list (learniq T3) is a separate change. Mixed rates within one call: one call carries one rate.
