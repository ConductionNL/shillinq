## MODIFIED Requirements

### Requirement: The customer manifest names the fields ARInvoice declares (REQ-SPPI-007)

Every field the customer and parent manifests list in a collection's `fields`,
`detail.fields` or `columns` SHALL be a property the merged register declares on
that collection's schema. The customer `salesInvoices` collection SHALL list
`grossAmount`, `vatAmount`, `invoiceLines`, `lifecycleState`, `ublRef` and
`paidAt`, and SHALL NOT list `totalAmount`, `taxAmount`, `lines`, `state` or
`ublXml`.

#### Scenario: A customer sees the amount and status of an invoice

- GIVEN the merged register and the customer manifest
- WHEN every listed field of every collection is looked up on its schema
- THEN each one is a declared property, and the invoice columns are invoice, date, due, `grossAmount` and `lifecycleState`

#### Scenario: A client reads when her invoice was paid

- GIVEN a paid invoice whose mark-paid transition stamped `paidAt`
- WHEN the client manifest's `salesInvoices` collection is read
- THEN its fields list `paidAt`, so the portal can say on which day the invoice was paid
