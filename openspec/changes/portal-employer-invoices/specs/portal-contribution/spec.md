# Delta: portal-contribution

## ADDED Requirements

### Requirement: An employer sees and pays the invoices billed to their organisation (REQ-SPC-023)

Shillinq's portal contribution SHALL declare the audience `employer`. For a subject with that audience it SHALL answer a manifest labelled "Facturen" holding only the `salesInvoices` and `paymentRequests` collections, with the same fields and scoping as the customer's (the `customerMasterId` claim), and only the `pay` action. The pay receiver SHALL accept the `employer` audience and SHALL check ownership as for any other paying audience: the employer's own portal account must carry the invoice's customer.

#### Scenario: An employer lists and pays an academy invoice

- GIVEN learniq raised a course booking with the employer's portal account as the debtor
- WHEN the employer signs in to the portal with audience `employer`
- THEN the menu group "Facturen" lists the invoice and its payment request
- AND choosing pay opens a checkout for the invoice's gross

#### Scenario: Nothing else of the customer's surface

- GIVEN a subject with audience `employer`
- WHEN its manifest is built
- THEN it holds no quotes, orders or contracts, no voluntary notice and no decline action

#### Scenario: Another audience's account does not pay

- GIVEN the employer's subject signs in under an audience whose portal account carries no customer
- WHEN pay is chosen for the employer's invoice
- THEN the payment is refused
