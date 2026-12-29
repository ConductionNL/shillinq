## ADDED Requirements

### Requirement: A sent sales invoice carries its UBL file

When shillinq sends a sales invoice and the send does not fail, it SHALL store a UBL 2.1 file of that invoice (Peppol BIS Billing 3.0, NLCIUS) on the invoice, named `Factuur-<invoiceNumber>.xml`, shared so OpenRegister releases it, and SHALL set the invoice's `ublRef` to that file's id. It SHALL write the file only for an invoice in lifecycle state `issued`, `overdue`, `disputed` or `paid`, and SHALL NOT write a second file for an invoice whose `ublRef` already names one. The `invoiceDocuments` provider SHALL then list the UBL file beside the pdf, with mime type `application/xml`.

#### Scenario: Sending an invoice stores its UBL file
- GIVEN a sales invoice that is sent (lifecycle state issued, overdue, disputed or paid)
- WHEN shillinq sends it
- THEN a UBL 2.1 file of that invoice (Peppol BIS Billing 3.0) is stored and shared on the invoice
- AND `ublRef` names that file

#### Scenario: The portal lists the pdf and the UBL file
- GIVEN that invoice
- WHEN portaliq asks the `invoiceDocuments` provider for its papers
- THEN the list holds the pdf and the UBL file, the UBL file with mime type `application/xml`

#### Scenario: A draft invoice has no UBL file
- GIVEN a draft invoice or one waiting for approval
- WHEN the provider is asked
- THEN no UBL file is written or listed
