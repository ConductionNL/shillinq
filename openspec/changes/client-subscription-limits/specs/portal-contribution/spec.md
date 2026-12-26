## ADDED Requirements

### Requirement: A client reads its own subscription limits

Shillinq SHALL contribute to the portal audience `client` the collection `subscriptions` on `RecurringInvoiceProfile`. It SHALL be scoped by `customerMasterId` through a one-hop join on CustomerMaster: `customerMasterId` matches the `id` of the customer whose `externalReference` equals the claim `pipelinq.clientId`. It SHALL NOT be listable, SHALL carry `contractedSeats` and `contractedStorageBytes`, and SHALL offer no action. An account without the claim, or a client without such a customer, SHALL read no row. The `customer` audience SHALL keep its own listable `subscriptions`, scoped on its `customerMasterId` claim.

#### Scenario: Fatima sees Zuiddrecht's contracted limits

- **GIVEN** Fatima's client account is linked to the pipelinq client Gemeente Zuiddrecht
- **AND** the shillinq customer of Zuiddrecht carries that client's id in `externalReference`
- **AND** an active subscription of that customer covers 250 seats and 1 TB
- **WHEN** the portal reads `subscriptions` for Fatima
- **THEN** it reads that subscription with `contractedSeats` 250 and `contractedStorageBytes` 1000000000000

@e2e exclude contribution manifest and scoping are server-side, covered by PHPUnit PortalContributionProviderTest::testTheClientManifestReadsItsOwnSubscriptionLimits; the rendered limits are portaliq's

#### Scenario: Another client's subscriptions stay out

- **GIVEN** Bram's client account is linked to Veldhuis Engineering
- **WHEN** the portal reads `subscriptions` for Bram
- **THEN** it reads only subscriptions of Veldhuis Engineering's customer, or none

@e2e exclude scoping is enforced by portaliq on the declared scopeField, scopeClaim and via join, covered by PHPUnit on the declared scope
