# Tasks: one-customer-invoice

- [x] 1. Write the OpenSpec change (amend bookings-deposit-to-invoice and sales-quote-order-invoice)
- [x] 2. Compare the old properties with ARInvoice and add what is needed (design D1, D2; `register.d/one-customer-invoice.json`)
- [x] 3. Remove Invoice and InvoiceLine from both fragments, the audit-trail and OSS fragments and the register declaration; bump versions; convert the seed invoices; drop the mock placeholders
- [ ] 4. Port the PHP that reads the old slug (design D7), with its tests; `OssReturnGenerator` is done
- [ ] 5. Repair step that carries existing objects onto ARInvoice, with a test for carry, rerun and an unreadable source
- [ ] 6. Update the living specs' text (bookings-deposit-to-invoice data model section) and archive
- [ ] 7. Diff check and touched tests
