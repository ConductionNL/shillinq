## ADDED Requirements

### Requirement: A client reads its subscription's contract facts

The `client` audience's `subscriptions` collection SHALL carry, beside the contracted limits, the profile's `purchaseOrderNumber` and `dataLocation`, so the portal can show the purchase number and where the data is kept. `RecurringInvoiceProfile` SHALL declare both as optional strings. The collection SHALL NOT carry `lines`: each line also holds `revenueAccount` and `costCenter`, internal bookkeeping a client must not read, and the portal projects whole top-level fields only. The collection's scope, its join on CustomerMaster and its read-only posture SHALL stay as they are, and the `customer` audience's `subscriptions` SHALL keep its own fields.

#### Scenario: The lines' bookkeeping stays out of view

- **GIVEN** a client whose recurring invoice profile has lines with a revenue account and a cost centre
- **WHEN** the portal reads `subscriptions` for that client
- **THEN** the row carries no `lines`, so neither the revenue account nor the cost centre reaches the client

@e2e exclude contribution manifest is server-side, covered by PHPUnit PortalContributionProviderTest::testTheClientSubscriptionCarriesItsContractFacts

#### Scenario: Purchase number and data location

- **GIVEN** a client's profile records the purchase number "PO-2026-0412" and the data location "Nederland (Amsterdam)"
- **WHEN** the same collection is read
- **THEN** the row carries `purchaseOrderNumber` and `dataLocation` with those values

@e2e exclude contribution manifest is server-side, covered by PHPUnit PortalContributionProviderTest::testTheClientSubscriptionCarriesItsContractFacts

#### Scenario: Other customers stay out of view

- **GIVEN** another customer's profile
- **WHEN** the client reads `subscriptions`
- **THEN** that profile is not listed: the `customerMasterId` scope through `CustomerMaster.externalReference` is unchanged

@e2e exclude scoping is enforced by portaliq on the declared scopeField, scopeClaim and via join, covered by PHPUnit PortalContributionProviderTest::testTheClientManifestReadsItsOwnSubscriptionLimits
