# Design: one customer invoice

## D1. Header properties
| Old `Invoice` property | On `ARInvoice` |
| --- | --- |
| administrationId, currency, customerId, dueDate, grossAmount, invoiceDate, invoiceNumber, netAmount, paymentTerms, vatAmount, customerReference, sourceDocumentUri | same name, already there |
| orderId | `salesOrder` |
| state (bookings), status (quote-to-cash) | `lifecycleState`, see D3 |
| documentReference | `sourceDocumentUri` |
| glTransactionReference | `glTransactionId` |
| ublXmlReference | `ublRef` |
| invoiceType | `invoiceType` `standard`, and the old value in `invoiceBasis`, see D4 |
| ossContext (OSS fragment) | already on ARInvoice |
| depositPaymentId, peppolMessageId, sourceDeliveryReferences, sourceOrderReferences, vatLegend, viesValidated | added |
| invoiceId | not needed: the object's own id |
| arOpenItemReference | not needed: an ARInvoice is its own open item |

## D2. Line properties
Lines are the `invoiceLines` items of ARInvoice, not a schema of their own.

| Old `InvoiceLine` property | On an `invoiceLines` item |
| --- | --- |
| lineNumber | `lineId` (as text) |
| description | `itemName` |
| unitPrice | `netPrice` |
| lineAmount | `netAmount` |
| taxRate | `vatRate` |
| productReference | `productId` |
| periodStartDate, periodEndDate | `periodStart`, `periodEnd` |
| discountApplied (a percentage) | one `lineAllowances` entry: `amount` = quantity × price × percentage, `baseAmount` = quantity × price, `reasonText` "Discount N%" |
| glAccount, quantity | same name, already there |
| lineType, performanceObligationReference, serviceCategory | added |
| administrationId, invoiceId, invoice | not needed: the line sits inside its invoice |
| grossAmount, taxAmount | not needed: ARInvoice derives them from its VAT breakdown |

## D3. States
ARInvoice's lifecycle is draft, issued, paid, overdue, disputed, written-off (plus cancelled, awaiting-approval and approved from other fragments). Old states map as: draft to draft; issued and sent to issued; partially_paid and partially-paid to issued (a part payment shows in `paidAmount`, not in the state); paid to paid; overdue to overdue; cancelled to cancelled. `reversed` and `credited` have no counterpart: the upgrade step reports such an object and leaves it in place.

## D4. Invoice basis
The quote-to-cash `invoiceType` (delivery-based, advance, consolidated) says what the invoice was made from, while ARInvoice's `invoiceType` is the document kind (standard, credit-note, debit-note). So every carried invoice is `standard`, and the old value moves to the new `invoiceBasis` (booking, delivery-based, advance, consolidated). A booking invoice gets `booking`.

## D5. The booking action
`materialise-final-invoice` on the booking order names `ARInvoice` and `linesProperty: invoiceLines` instead of a lines schema. No PHP handler reads this action today; it stays a declaration.

## D6. Mock data
The mock register's three `Invoice` and three `InvoiceLine` placeholder objects are removed: ARInvoice has mock objects of its own.

## D7. Code that read the old slug
`OssReturnGenerator` reads ARInvoice (done). Still to port, with their tests: `DunningRunService::customerPaidInvoiceWithin` (filter `status` paid becomes `lifecycleState` paid), `BookingCancellationGuard` (finds the invoice by id), `InvoiceGuard` and `QuoteOrderInvoiceGuard::canIssueInvoice` (lines become `invoiceLines`, no child lookup), the customer portal collection in `PortalContributionConstants`, and the KOR year-to-date aggregation in `shillinq_register.json`, whose fields (`totalAmountExclVat`, `invoiceYear`, `state`) are named on neither schema and become `netAmount` with an `invoiceDate` year filter.
