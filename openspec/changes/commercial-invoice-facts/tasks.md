# Tasks: commercial-invoice-facts

- [x] 1.1 Every administration gets the daily mark-overdue: DunningTickJob's runner marks `issued` invoices with `dueDate` < today `overdue` also where reminders are off (no reminder, no run report); idempotent through the declared transition; unit tests (DunningTickRunnerTest: the off administration's late invoice moves, no mail, locks per administration). No separate MarkOverdueJob: the daily pass already owns the transition (design D1).
- [x] 2.1 `ARInvoice.paidAt` in register.d (additive, date-time).
- [x] 2.2 `paidAt` stamped by set-fields `@now` on `mark-paid` and `pay-overdue` (design D2, revised: every payment path, no code); not read only.
- [x] 3.1 `ARInvoice.sourceLead` / `sourceContract` (uuid, `$ref` pipelinq) in register.d.
- [x] 3.2 Fill the typed field from `relatedOpportunityReference` when it is a resolvable UUID; unit test that the string keeps working (InvoiceSourceReferenceListener on creating and updating; InvoiceSourceReferenceListenerTest).
- [ ] 4.1 Example set `conduction`: monthly invoices and payments, this year and last year.
