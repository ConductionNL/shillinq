## MODIFIED Requirements

### Requirement: A customer carries a payment term and a delivery method (REQ-SIS-005)

`CustomerMaster` SHALL declare `paymentTermDays` (integer, default 14),
`deliveryMethod` (`email`, `peppol`, `post`, `none`, default `email`) and an
optional `invoiceEmail`, editable on `CustomerDetail`. A new invoice created by
the quick draft, the time-and-expense generator or the batch create SHALL take
its due date as invoice date plus the customer's `paymentTermDays`, and a new
recurring profile SHALL default its payment term to it. A customer without a
term, or with a term outside 0 to 365, SHALL be invoiced at the default of 14
days, the same number as the schema default.

#### Scenario: The quick draft uses the customer's term
@e2e exclude covered by tests/vitest/invoiceQuickDraft.spec.js::dates a 14-day customer's draft 14 days on (vitest)

- GIVEN customer Bakkerij De Korenaar B.V. with a payment term of 14 days
- WHEN a bookkeeper starts a quick draft for that customer dated 2026-10-01
- THEN the due date field shows 2026-10-15

#### Scenario: The time-and-expense generator uses the customer's term

- GIVEN customer Gemeente Voorbeeld with a payment term of 30 days
- WHEN a bookkeeper generates an invoice on the Generate invoice page with period end 2026-10-31
- THEN the drafted invoice has due date 2026-11-30 and payment terms stating 30 days

#### Scenario: A customer without a term is due after 14 days
@e2e exclude covered by tests/Unit/Service/InvoiceBatchServiceTest.php::testACustomerWithoutATermIsDueAfterFourteenDays (phpunit)

- GIVEN a customer that carries no payment term
- WHEN a bookkeeper creates a batch invoice for it dated 2026-10-01
- THEN the invoice is due on 2026-10-15
