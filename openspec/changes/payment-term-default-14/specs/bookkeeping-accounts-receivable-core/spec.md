## MODIFIED Requirements

### Requirement: A customer carries a payment term and a delivery method (REQ-SIS-005)

`CustomerMaster` SHALL declare `paymentTermDays` (integer, schema default 30),
`deliveryMethod` (`email`, `peppol`, `post`, `none`, default `email`) and an
optional `invoiceEmail`, editable on `CustomerDetail`. A new invoice created by
the quick draft, the time-and-expense generator or the batch create SHALL take
its due date as invoice date plus the customer's `paymentTermDays`, and a new
recurring profile SHALL default its payment term to it. A customer without a
term, or with a term outside 0 to 365, SHALL be invoiced at the default payment
term. The default payment term SHALL be the app setting
`default_payment_term_days` (whole days, 0 to 365), editable in the admin
settings, and 30 days when it is unset or unusable. The Conduction environment
runs the setting at 14 days; tests and fixtures run on the 30-day default.

#### Scenario: The quick draft uses the customer's term
@e2e exclude covered by tests/vitest/invoiceQuickDraft.spec.js::dates a 14-day customer's draft 14 days on (vitest)

- GIVEN customer Bakkerij De Korenaar B.V. with a payment term of 14 days
- WHEN a bookkeeper starts a quick draft for that customer dated 2026-10-01
- THEN the due date field shows 2026-10-15

#### Scenario: The time-and-expense generator uses the customer's term

- GIVEN customer Gemeente Voorbeeld with a payment term of 30 days
- WHEN a bookkeeper generates an invoice on the Generate invoice page with period end 2026-10-31
- THEN the drafted invoice has due date 2026-11-30 and payment terms stating 30 days

#### Scenario: A customer without a term is due after the default term
@e2e exclude covered by tests/Unit/Service/InvoiceBatchServiceTest.php::testACustomerWithoutATermIsDueAfterTheDefaultTerm (phpunit)

- GIVEN a customer that carries no payment term and the setting `default_payment_term_days` unset
- WHEN a bookkeeper creates a batch invoice for it dated 2026-10-01
- THEN the invoice is due on 2026-10-31

#### Scenario: An environment chooses its own default term

- GIVEN the setting `default_payment_term_days` is 14
- WHEN a bookkeeper creates a batch invoice dated 2026-10-01 for a customer without a payment term
- THEN the invoice is due on 2026-10-15

#### Scenario: A customer's own term wins over the setting

- GIVEN the setting `default_payment_term_days` is 14 and a customer with a payment term of 7 days
- WHEN a bookkeeper creates a batch invoice for it dated 2026-10-01
- THEN the invoice is due on 2026-10-08
