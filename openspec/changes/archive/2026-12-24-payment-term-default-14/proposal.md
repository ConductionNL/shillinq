# Proposal: payment-term-default-14

## Why

A customer without its own payment term is invoiced at 30 days, and a new customer starts at 30. Conduction's standard term is 14 days, deviating per client (Ruben, 22 Dec 2026). The number was written five times: the schema default, the time-and-expense generator, the batch create, the quick draft (server and form) and the object-request invoice, which already said 14.

## What changes

- One home for the default: `OCA\Shillinq\Service\PaymentTerm::DEFAULT_DAYS = 14`. The generator, the batch create, the quick draft and the object-request invoice fall back to it for a customer with no term or a term out of range; the quick-draft form reads `DEFAULT_PAYMENT_TERM_DAYS` (14).
- `CustomerMaster.paymentTermDays` defaults to 14 (fragment `zzzzzzz-customer-payment-term-default.json`, CustomerMaster 0.9.0 -> 0.10.0; app version 0.6.0-beta.2 so an installed beta.1 re-imports).
- A customer with its own term keeps it. The portal's `myBilling` shows the stored term; a customer saved without one now stores 14.
- Not changed: `ContributionInvoiceBuilder` (public-sector contribution invoices, not a customer's term) keeps 30.
