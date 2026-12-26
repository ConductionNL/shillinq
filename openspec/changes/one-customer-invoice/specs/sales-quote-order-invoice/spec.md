# sales-quote-order-invoice delta

## MODIFIED Requirements

### Requirement: A confirmed sales order becomes a draft invoice (REQ-QTI-003)

The app SHALL write a draft sales invoice, an `ARInvoice`, from a confirmed sales order with
one line in its `invoiceLines` per order line for the quantity not yet invoiced, SHALL record the
invoiced quantity on each order line, and SHALL refuse an order with nothing
left to invoice. The invoice SHALL show on the receivables pages.

#### Scenario: A bookkeeper invoices an order in two parts

- GIVEN a confirmed sales order with a line of 10 oven trays of which 4 are already invoiced
- WHEN the bookkeeper chooses "Invoice order"
- THEN a draft ARInvoice opens with a line of 6 oven trays at the order price
- AND the order shows state invoiced

#### Scenario: A fully invoiced order is refused

- GIVEN a sales order in state invoiced
- WHEN the bookkeeper chooses "Invoice order"
- THEN no invoice is written

## ADDED Requirements

### Requirement: The register declares one customer invoice

The register SHALL declare no `Invoice` or `InvoiceLine` schema. Every property the old schemas had SHALL be on `ARInvoice` or its lines, or be named in the change as not needed with the reason, and no spec, page, seed or example set SHALL refer to the old slugs.

#### Scenario: The register declares one customer invoice

- GIVEN shillinq's register fragments and its register declaration
- WHEN they are read
- THEN none declares or lists `Invoice` or `InvoiceLine`, and the register version is past 0.7.1

#### Scenario: Existing objects are carried over

- GIVEN an instance that holds `Invoice` or `InvoiceLine` objects
- WHEN the upgrade runs, twice
- THEN each invoice becomes an `ARInvoice` with its lines and a `legacyRef` to its source, the second run creates nothing, and an object it cannot carry is reported and left in place
