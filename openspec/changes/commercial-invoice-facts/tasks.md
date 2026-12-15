# Tasks: commercial-invoice-facts

- [ ] 1.1 Daily `MarkOverdueJob`: every administration, `issued` with `dueDate` < today -> `mark-overdue`; idempotent; unit test (due yesterday moves, due today stays, paid/cancelled/written-off untouched).
- [x] 2.1 `ARInvoice.paidAt` in register.d (additive, readOnly, date-time).
- [ ] 2.2 PaymentReconciliationService writes `paidAt` when `amountDue` reaches zero, clears it on reversal; unit tests.
- [x] 3.1 `ARInvoice.sourceLead` / `sourceContract` (uuid, `$ref` pipelinq) in register.d.
- [ ] 3.2 Fill the typed field from `relatedOpportunityReference` when it is a resolvable UUID; unit test that the string keeps working.
- [ ] 4.1 Example set `conduction`: monthly invoices and payments, this year and last year.
