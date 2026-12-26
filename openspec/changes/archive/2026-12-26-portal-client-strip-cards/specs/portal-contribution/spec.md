# Spec: portal-contribution (delta from portal-client-strip-cards)

## ADDED Requirements

### Requirement: A client reads its own strip cards

Shillinq SHALL contribute to the portal audience `client` the collection `myStripCards` on `RetainerPool`, filtered to `poolKind` prepaid. It SHALL be scoped by `clientId` through a one-hop join on CustomerMaster: `clientId` matches the `customerId` of the customer whose `externalReference` equals the claim `pipelinq.clientId`. It SHALL NOT be listable. An account without the claim, or a client without such a customer, SHALL read no row. No other audience SHALL read it.

#### Scenario: Remco sees Conduction's strip card

- **GIVEN** Remco's client account is linked to the pipelinq client Conduction intern
- **AND** the shillinq customer of Conduction intern carries that client's id in `externalReference` and the Tempo customer key in `customerId`
- **AND** a prepaid pool with that `clientId` has 40 hours bought and 12 left
- **WHEN** the portal reads `myStripCards` for Remco
- **THEN** it reads that pool with `purchasedHours` 40 and `openingBalanceHours` 12

@e2e exclude contribution manifest and scoping are server-side, covered by PHPUnit PortalContributionProviderTest::testTheClientManifestReadsItsOwnStripCards; the rendered card is portaliq's

#### Scenario: Another client's cards stay out

- **GIVEN** Bram's client account is linked to Veldhuis Engineering
- **WHEN** the portal reads `myStripCards` for Bram
- **THEN** it reads only pools of Veldhuis Engineering's customer, or none

@e2e exclude scoping is enforced by portaliq on the declared scopeField, scopeClaim and via join, covered by PHPUnit on the declared scope
