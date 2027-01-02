## ADDED Requirements

### Requirement: Each paper of an invoice names its kind

The `invoiceDocuments` provider SHALL give every entry it answers a `kind`: `PDF` when the file is a pdf, `UBL` when it is an XML file, and `document` for any other file. An invoice with no UBL file, such as a draft invoice, SHALL list no entry of kind `UBL`.

#### Scenario: UBL paper on an issued invoice
- GIVEN an issued sales invoice of the customer's organisation
- WHEN portaliq asks shillinq for the papers of that invoice
- THEN the answer lists the invoice as a pdf and as a UBL file, each with its own kind

#### Scenario: No UBL for a draft
- GIVEN a draft sales invoice
- WHEN portaliq asks for its papers
- THEN no UBL file is listed
- @e2e exclude a provider answer read by another app, no screen of its own; asserted by InvoiceDocumentsTest::testASentInvoiceListsItsPdfAndItsUblFile and InvoiceDocumentsTest::testAnInvoiceWithoutAUblFileListsNoUblKind
