# portal-contribution: the refund account reads as the board

## MODIFIED Requirements

### Requirement: A customer reads how she pays and gets invoices on her details page

Shillinq MUST contribute, for the `customer` audience, a collection `myBilling` on her own `CustomerMaster` (scope field `id`, claim `customerMasterId`, not listable) that projects only `deliveryMethod`, `iban`, `ibanHolder` and `paymentTermDays`, with `detail.fields` naming `deliveryMethod`, `iban` and `paymentTermDays`, and a page `billingOnDetails` with `detailsSection: true`, `menu: false` and `record: {collection: myBilling}` that shows it as a detail card "Payment and invoices": how invoices reach her, the account for refunds in groups of four with the name on the account behind it ("{value} · {ibanHolder}", the bare account when no name is kept), and the payment term as "{value} days · iDEAL or bank transfer".

#### Scenario: Wilma reads Betalen en facturen under Mijn gegevens
- GIVEN Wilma Brands' debtor DEB-2017 sends invoices by e-mail, holds IBAN NL98BANK0000123456 in the name of W. Brands and a payment term of 14 days
- WHEN she opens Mijn gegevens in Mijn Zuidwaard
- THEN she reads "Betalen en facturen" with "Facturen ontvang je: in dit portaal en per e-mail, als pdf", "Rekening voor terugbetalingen: NL98 BANK 0000 1234 56 · W. Brands" and "Betaaltermijn: 14 dagen · iDEAL of overmaken", as board zuidwaard/PtAccount
- AND a customer without a shillinq debtor reads no such card
- @e2e exclude pinned by PortalContributionProviderTest and the contribution golden; checked live on Nextcloud 34 + PostgreSQL 16 as Wilma
