## ADDED Requirements

### Requirement: A client administrator's portal order is stored as a requested sales order (REQ-PSO-001)

Shillinq MUST accept portaliq's forward of a client order only with a verified portal assertion of the
client audience. It MUST find the CustomerMaster whose `externalReference` is the assertion's client id,
and refuse the order with 403 when there is none. It MUST price every line from its own catalogue (the `CatalogueProduct` of package-catalogue-plans, its
`monthlyCents`, or `yearlyCents` for a yearly term), ignoring any price in the request, and refuse a line whose product it does not sell with 422. It
MUST save one SalesOrder in state `requested` for that customer, with its lines, the purchase number and
`origin: portal`, and answer the order id, its number and the monthly sum.

#### Scenario: More storage is stored as a requested order
@e2e exclude covered by tests/Unit/Service/Sales/PortalSalesOrderServiceTest.php::testMoreStorageIsStoredAsARequestedOrder and tests/Unit/Controller/PortalSalesOrderControllerTest.php::testAPlacedOrderIsCreated (phpunit); a server-to-server forward with no screen of its own
- **GIVEN** Noorderwaard's CustomerMaster carries `externalReference` of its pipelinq client
- **AND** shillinq's catalogue holds the CatalogueProduct "Opslag per TB" at 4000 `monthlyCents`
- **WHEN** Sanne's portal forward orders 2 extra TB under purchase number NW-2026-0133
- **THEN** one SalesOrder is stored for Noorderwaard in state `requested` with one line of 2 at € 40 and purchase number NW-2026-0133
- **AND** the answer names the order and a monthly sum of € 80

#### Scenario: A price in the request is ignored
@e2e exclude covered by tests/Unit/Portal/PortalOrderPricingTest.php::testAPriceInTheRequestIsIgnored (phpunit); a server-side pricing rule with no screen of its own
- **GIVEN** the same product
- **WHEN** the forward sends a unit price of € 1
- **THEN** the stored line carries € 40

#### Scenario: An unknown client or product is refused
@e2e exclude covered by tests/Unit/Service/Sales/PortalSalesOrderServiceTest.php::testAnUnknownClientIsForbidden and ::testAnUnknownProductIsUnprocessable (phpunit); a server-to-server refusal with no screen of its own
- **GIVEN** an assertion whose client id matches no CustomerMaster, or a line naming a product shillinq does not sell
- **WHEN** the forward arrives
- **THEN** it answers 403 or 422 and stores nothing

### Requirement: A person confirms or declines a requested order (REQ-PSO-002)

The SalesOrder lifecycle MUST hold the state `requested`, reachable only by the portal endpoint. A
`confirmRequest` transition MUST move it to `confirmed` behind the same credit check as `confirm`, and a
`declineRequest` transition MUST move it to `cancelled`.

#### Scenario: The operator confirms a requested order
@e2e exclude spec first: no build yet, the build change adds the test and drops this line
- **GIVEN** a requested order of Noorderwaard without a credit hold
- **WHEN** the operator confirms it
- **THEN** its status is `confirmed`

### Requirement: The portal offers ordering and the client's orders (REQ-PSO-003)

The client contribution MUST declare the endpoint-forward action `create-order` with the fields `lines` and
`purchaseNumber`, and a collection of the client's own sales orders showing number, date, status and sum.

#### Scenario: The order page lists the client's orders
@e2e exclude covered by tests/Unit/Portal/PortalContributionProviderTest.php::testTheClientsOrdersAreScopedByItsLinkedCustomer and ::testTheClientMayPlaceAnOrderWithItsLinesAndPurchaseNumber (phpunit); the portal manifest the page renders from
- **GIVEN** Noorderwaard has one requested and one confirmed order
- **WHEN** Sanne opens the order page
- **THEN** she sees both, each with its number, date, status and sum, and no order of another client
