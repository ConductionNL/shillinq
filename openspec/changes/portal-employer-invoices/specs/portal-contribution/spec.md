# Delta: portal-contribution

## ADDED Requirements

### Requirement: An employer sees and pays the invoices billed to their organisation (REQ-SPC-023)

Shillinq's portal contribution SHALL declare the audience `employer`. For a subject with that audience it SHALL answer a manifest labelled "Facturen" holding only the `salesInvoices` and `paymentRequests` collections, with the customer's fields, and only the `pay` action. Both collections and the action SHALL be scoped by the company the session signs in for (portaliq `scopeClaim: "session.kvk"`): a row is the employer's when the customer it names (`customerId` on an invoice, `debtor.customerMasterId` on a payment request) is a `CustomerMaster` whose `kvkNumber` is the session's KVK number, through a one-hop join on `CustomerMaster`. The pay receiver SHALL accept the `employer` audience and SHALL treat as the owner only the customers registered under the assertion's `kvk` claim; without that claim, or with another company's number, nothing is payable, and a stored portal-account claim does not make an employer the owner (decision 29 Nov 2026, b-shillinq 04:24:23Z option (a)).

#### Scenario: An employer lists and pays an academy invoice

- GIVEN learniq raised a course booking with the employer's company (KVK `12345678`) as the debtor's customer
- WHEN the employer signs in to the portal with eHerkenning for KVK `12345678` and audience `employer`
- THEN the menu group "Facturen" lists the invoice and its payment request
- AND choosing pay opens a checkout for the invoice's gross

#### Scenario: Nothing else of the customer's surface

- GIVEN a subject with audience `employer`
- WHEN its manifest is built
- THEN it holds no quotes, orders or contracts, no voluntary notice and no decline action

#### Scenario: Another company does not pay

- GIVEN an employer session for KVK `87654321`, or a session without a KVK number
- WHEN pay is chosen for an invoice of the company with KVK `12345678`
- THEN the payment is refused and nothing is written
- AND the invoices of `12345678` are not listed
