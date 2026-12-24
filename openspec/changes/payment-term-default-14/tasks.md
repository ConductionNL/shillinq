# Tasks: payment-term-default-14

- [x] 1. `PaymentTerm::DEFAULT_DAYS` (14); InvoiceGenerationService, InvoiceDraft, InvoiceBatchService, QuickDraftInvoiceService and ObjectRequestInvoiceService read it.
- [x] 2. Register fragment: CustomerMaster.paymentTermDays default 14, schema 0.10.0; app version and register-versions lock moved.
- [x] 3. Quick-draft form fallback `DEFAULT_PAYMENT_TERM_DAYS` (14).
- [x] 4. Tests: generator golden, batch, quick draft (PHPUnit and vitest), merged-schema default.
