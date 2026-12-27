# Tasks

- [x] 1. Write an outbound UBL 2.1 invoice from a sales invoice and its lines (`InvoiceUblFile::xmlOf()` over the existing `ArInvoiceUblMapper`)
- [x] 2. Store and share it on the invoice when the invoice is sent, and set `ublRef` (`InvoiceSendingService::record()`)
- [x] 3. Tests for the writer and for `InvoiceDocuments` listing it
