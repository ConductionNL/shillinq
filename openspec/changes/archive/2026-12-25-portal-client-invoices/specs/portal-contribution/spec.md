# Spec: portal-contribution (delta from portal-client-invoices)

## ADDED Requirements

### Requirement: A client reads the invoices billed to its organisation

Shillinq SHALL contribute to the portal audience `client` the collections `salesInvoices` and
`paymentRequests`, and no action. Each collection SHALL be scoped by the claim `pipelinq.clientId`
through a one-hop join on CustomerMaster: a row SHALL be shown only when its customer
(`customerId`, or `debtor.customerMasterId` for a payment request) is a customer whose
`externalReference` equals the claim. An account without the claim, or a client without such a
customer, SHALL read no rows.

#### Scenario: Fatima sees what Gemeente Zuiddrecht owes

- **GIVEN** Fatima's client account is linked to the pipelinq client Gemeente Zuiddrecht
- **AND** the shillinq customer of Gemeente Zuiddrecht carries that client's id in `externalReference`
- **AND** that customer has one issued invoice of 4840 ex VAT and paid older ones
- **WHEN** Fatima opens Mijn Conduction
- **THEN** the portal reads those invoices and its Facturen figure shows "€ 4.840"

@e2e exclude contribution manifest and scoping are server-side, covered by PHPUnit PortalContributionProviderTest::testTheClientManifestListsTheLinkedClientsInvoicesReadOnly; the rendered figure is portaliq's (tests/mijn-figures.spec.mjs)

#### Scenario: Another client's invoices stay out

- **GIVEN** Bram's client account is linked to Veldhuis Engineering
- **WHEN** Bram opens Mijn Conduction
- **THEN** no invoice of Gemeente Zuiddrecht is read for him

@e2e exclude scoping is enforced by portaliq's join on the declared via, covered by PHPUnit on the declared scope
