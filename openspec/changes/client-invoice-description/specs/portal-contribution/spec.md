## ADDED Requirements

### Requirement: A client reads what each invoice is for

The client manifest's `salesInvoices` collection SHALL list `invoiceNote` among its fields and SHALL show it as a Description column directly after the due date column. The customer manifest SHALL keep its columns unchanged.

#### Scenario: The client invoice list has a description column

- GIVEN the client manifest
- WHEN its `salesInvoices` columns are read
- THEN they are invoice, date, due date, `invoiceNote`, amount and status, in that order, and `invoiceNote` is a listed field

#### Scenario: The customer invoice list is unchanged

- GIVEN the customer manifest
- WHEN its `salesInvoices` columns are read
- THEN `invoiceNote` is not one of them
