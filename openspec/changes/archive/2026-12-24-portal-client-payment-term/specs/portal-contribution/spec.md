# Spec: portal-contribution (delta from portal-client-payment-term)

## ADDED Requirements

### Requirement: A client reads its own payment term

Shillinq SHALL contribute to the portal audience `client` the collection `myBilling` on CustomerMaster, scoped directly by `externalReference` against the claim `pipelinq.clientId`, not listable, with the field `paymentTermDays` only. An account without the claim, or a client without such a customer, SHALL read no row.

#### Scenario: Remco sees Conduction's 14 days

- **GIVEN** Remco's client account is linked to the pipelinq client Conduction intern
- **AND** the shillinq customer of Conduction intern carries that client's id in `externalReference` and `paymentTermDays` 14
- **WHEN** the portal reads `myBilling` for Remco
- **THEN** it reads one row with `paymentTermDays` 14, shown as "Betaaltermijn: 14 dagen"

@e2e exclude contribution manifest and scoping are server-side, covered by PHPUnit PortalContributionProviderTest::testTheClientManifestReadsItsOwnPaymentTerm; the rendered term is portaliq's

#### Scenario: Another client's term stays out

- **GIVEN** Bram's client account is linked to Veldhuis Engineering
- **WHEN** the portal reads `myBilling` for Bram
- **THEN** it reads the term of Veldhuis Engineering's customer only, or no row

@e2e exclude scoping is enforced by portaliq on the declared scopeField and scopeClaim, covered by PHPUnit on the declared scope

#### Scenario: The client reads how its invoices reach it

- **GIVEN** Remco's client account is linked to the pipelinq client Conduction intern
- **AND** that client's shillinq customer has `deliveryMethod` peppol and `invoiceEmail` crediteuren@zuiddrecht.nl
- **WHEN** the portal reads `myBilling` for Remco (board conduction/PtInvoices, Betaalafspraken)
- **THEN** the row carries `deliveryMethod`, labelled "Factuur" and worded "in dit portaal en via Peppol", and `invoiceEmail`, labelled "Factuur-e-mailadres"
- **AND** no other field of the debtor record, such as the refund account

@e2e exclude contribution manifest is server-side, covered by PHPUnit PortalContributionProviderTest::testTheClientManifestReadsHowItsInvoicesReachIt; the rendered rows are portaliq's
