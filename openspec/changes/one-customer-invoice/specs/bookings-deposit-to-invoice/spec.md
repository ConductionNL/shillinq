# bookings-deposit-to-invoice delta

## ADDED Requirements

### Requirement: A completed booking makes an ARInvoice

Completing a booking SHALL make one `ARInvoice` with a service line and, when a deposit is authorised, a deposit-credit line in its `invoiceLines`, with `invoiceBasis` booking and `depositPaymentId` set, so the invoice shows on the receivables pages.

#### Scenario: A completed booking with a deposit

- GIVEN a confirmed booking order with an authorised deposit dp-456
- WHEN the operator completes the order
- THEN one ARInvoice exists with `sourceDocumentUri` urn:nextcloud:booking:order:<order>, `depositPaymentId` dp-456 and two lines, the second of `lineType` deposit_credit
- AND the order's `invoiceId` names that ARInvoice
