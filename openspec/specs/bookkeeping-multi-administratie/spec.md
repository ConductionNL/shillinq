---
status: done
---

# Spec: bookkeeping-multi-administratie

**Status:** proposed
**Scope:** shillinq
**Tier:** T1 (foundational refactor)
**Depends on:** none (foundational; blocks all T1–T4 downstream specs)

## Purpose

This specification defines the requirements for bookkeeping multi administratie in the Shillinq Nextcloud accounting application, establishing the data model, behaviour and acceptance scenarios for this capability.

## Requirements


### REQ-MA-001: Administratie-isolatie van alle financiële data

The system SHALL satisfy this requirement: Administratie-isolatie van alle financiële data.

Geen enkele financiële entiteit mag zonder `administratie`-veld bestaan; queries
respecteren altijd de actieve administratie-context.

#### Scenario: User in context WERK-001 queries journaalposten
@e2e exclude covered in part by tests/Unit/Service/AdministrationContextServiceTest.php::testTheAccessibleSetHoldsOnlyTheMembershipsOfTheUser (phpunit: the set a query is scoped to holds the user's own administrations and not another user's). Not asserted: the journal query itself, which an OpenRegister filter answers

- **GIVEN** een gebruiker met toegang tot administraties WERK-001 en BEHEER-001
- **WHEN** deze in context WERK-001 een journaalpost-query doet (filter by
  administrationId=WERK-001)
- **THEN** ziet deze uitsluitend journaalposten van WERK-001 en geen enkele van
  BEHEER-001; query result set is empty if administrationId is not in the active
  user's accessible administraties.

@e2e exclude covered in part by tests/Unit/Service/AdministrationContextServiceTest.php::testTheAccessibleSetIsExactlyTheUsersOwnMemberships (phpunit: the accessible set is the user's own valid memberships, and an administration outside it, or another user's, is not accessible). Not asserted: the journal query itself, which OpenRegister filters; no shillinq code runs it

#### Scenario: Masked 404 on unauthorized administratie access
@e2e exclude an HTTP contract (the WHEN step is an API call) with no screen of its own

- **GIVEN** een gebruiker zonder toegang tot administratie PRIVAAT-001
- **WHEN** deze een ID van een journaalpost van PRIVAAT-001 probeert te benaderen
  (e.g., GET /journaalposten/uuid-from-PRIVAAT-001)
- **THEN** ontvangt deze een 404 Not Found (geen 403 Forbidden, om bestaan
  administratie en data te maskeren).

#### Scenario: Validation failure without administratie FK
@e2e exclude an HTTP contract (the WHEN step is an API call) with no screen of its own

- **GIVEN** een poging een journaalpost te boeken zonder geldig `administratie`-veld
  (null, empty, or non-existent UUID)
- **WHEN** opgeslagen via API
- **THEN** faalt validatie met duidelijke foutmelding: "Administratie is required"
  (or localized equivalent).

### REQ-MA-002: Per-administratie rekeningschema en boekjaar

The system SHALL satisfy this requirement: Per-administratie rekeningschema en boekjaar.

Iedere administratie heeft een eigen chart-of-accounts en eigen boekjaar-cyclus,
onafhankelijk van andere administraties.

#### Scenario: Independent year-end closings
@e2e exclude a server-side rule (computation, validation, authorisation or storage) with no screen of its own

- **GIVEN** administratie WERK-001 met boekjaar jan-dec en BEHEER-001 met afwijkend
  boekjaar jul-jun
- **WHEN** beide hun jaarafsluiting plannen (WERK-001: 2026-12-31, BEHEER-001:
  2026-06-30)
- **THEN** voert elk dit op het eigen tijdstip uit zonder elkaar te raken; closing
  transactions (afsluitingsboeken) do not interact; GL balances are computed
  per-administratie.

#### Scenario: Schema validation per administratie
@e2e exclude a server-side rule (computation, validation, authorisation or storage) with no screen of its own

- **GIVEN** administratie A op chart-of-accounts "RGS 3.5" (Account 1000–9999) en
  administratie B op een custom schema (Account 1000–7999)
- **WHEN** journaalposten worden geboekt in A (referencing account 8500) en in B
  (same account number)
- **THEN** A accepts 8500 (exists in RGS), B rejects 8500 (does not exist in custom
  schema) with validation error.

#### Scenario: Template-based administratie creation
@e2e exclude a server-side rule (computation, validation, authorisation or storage) with no screen of its own

- **GIVEN** een organisatie wil een nieuw rekeningschema toevoegen voor een nieuwe
  BV
- **WHEN** de administratie wordt aangemaakt en template "RGS-standaard" wordt
  geselecteerd
- **THEN** kan een klaar-gemaakt RGS-schema (with standard GL accounts 1000–9999)
  worden toegewezen of een bestaande administratie als template worden gebruikt
  (schema copied).

### REQ-MA-003: Multi-tenant gebruikersrechten met administratie-switcher

The system SHALL satisfy this requirement: Multi-tenant gebruikersrechten met administratie-switcher.

Een gebruiker kan tot meerdere administraties toegang hebben met verschillende rollen
per administratie. In-session switching is mogelijk zonder re-login.

#### Scenario: Administratie-switcher UI available to multi-access user
@e2e exclude a server-side rule (computation, validation, authorisation or storage) with no screen of its own

- **GIVEN** een controller met rol `controller` in WERK-001 en `inkijker` in
  BEHEER-001
- **WHEN** deze inlogt
- **THEN** ziet deze in de UI een switcher (dropdown or pill-bar) met beide
  administraties en kan binnen één sessie wisselen zonder opnieuw in te loggen;
  session context updates; all subsequent queries filter by new administratie.

#### Scenario: Role-based access control per administratie
@e2e exclude a server-side rule (computation, validation, authorisation or storage) with no screen of its own

- **GIVEN** dezelfde controller actief in WERK-001 met rol `controller`
- **WHEN** deze een journaalpost wil boeken
- **THEN** lukt dit (permission mag_journaalposten_boeken=true in this administratie)
- **WHEN** deze in BEHEER-001 (rol `inkijker`) een journaalpost wil boeken
- **THEN** faalt dit met "Onvoldoende rechten in deze administratie" (permission
  mag_journaalposten_boeken=false for role inkijker).

#### Scenario: Bulk user assignment for accounting firm
@e2e exclude a server-side rule (computation, validation, authorisation or storage) with no screen of its own

- **GIVEN** een accountantskantoor met 50 klanten
- **WHEN** een nieuwe medewerker toegang krijgt tot 12 specifieke klanten
- **THEN** worden 12 `AdministratielidMaatschap`-records aangemaakt met de
  bijbehorende rol (e.g. `boekhouder`); user can now access all 12 in one session
  and switch between them.

### REQ-MA-004: Intercompany-journaalpost met sluitende boeking aan beide kanten

The system SHALL satisfy this requirement: Intercompany-journaalpost met sluitende boeking aan beide kanten.

Een intercompany-boeking moet automatisch in beide administraties dezelfde mutatie
spiegelen.

#### Scenario: Automatic mirrored posting on intercompany creation
@e2e exclude a server-side rule (computation, validation, authorisation or storage) with no screen of its own

- **GIVEN** administratie WERK boekt een management fee van 25.000 EUR aan BEHEER
  (journaalpost in WERK: Dr. 6300 / Cr. 2000)
- **WHEN** de intercompany-journaalpost wordt aangemaakt (marked
  `doel_administratie=BEHEER`)
- **THEN** ontstaan twee journaalposten — één in WERK (kosten + crediteur BEHEER)
  en één in BEHEER (omzet + debiteur WERK) — gekoppeld via `intercompany_nummer`;
  both posts created with status `concept`.

#### Scenario: Status tracking and reconciliation
@e2e exclude a server-side rule (computation, validation, authorisation or storage) with no screen of its own

- **GIVEN** de tegenkant nog niet bevestigd is (status=`concept`)
- **WHEN** één van de twee partijen de boeking wijzigt (amount, account)
- **THEN** gaat de status terug naar `concept` en moet de tegenkant opnieuw
  bevestigen (or the receiving side rejects the reconciliation).
- **WHEN** een intercompany-stand waarbij de saldi tussen WERK en BEHEER per
  balansdatum 100 EUR afwijken
- **THEN** toont het reconciliatie-rapport het verschil met onderliggende posten
  (`afwijking_bedrag` field) en biedt een correctievoorstel (manual review workflow).

### REQ-MA-005: Consolidatie-mapping en eliminatie-hooks

The system SHALL satisfy this requirement: Consolidatie-mapping en eliminatie-hooks.

Iedere dochteradministratie kan haar grootboekrekeningen mappen naar de
moederrekeningen voor consolidatiedoeleinden, met eliminatie van intercompany-mutaties.

#### Scenario: Account mapping for consolidation export
@e2e exclude a server-side rule (computation, validation, authorisation or storage) with no screen of its own

- **GIVEN** een mapping waarin rekeningen 4310 en 4311 van WERK beide naar 4300 in
  BEHEER worden geconsolideerd (ConsolidatieMapping rule: 4310→4300, 4311→4300)
- **WHEN** een consolidatie-export draait (consumed by future `bookkeeping-consolidatie`
  spec)
- **THEN** worden alle journaalposten op 4310/4311 in WERK opgeteld op 4300 in de
  geconsolideerde rapportage.

#### Scenario: Intercompany elimination on consolidation
@e2e exclude a server-side rule (computation, validation, authorisation or storage) with no screen of its own

- **GIVEN** een intercompany-stroom van 25.000 EUR met `geconsolideerd_elimineren=true`
  (both income in BEHEER 8200 and expense in WERK 6300)
- **WHEN** consolidatie wordt gegenereerd
- **THEN** worden zowel de omzet bij BEHEER (8200) als de kosten bij WERK (6300) uit
  de geconsolideerde resultatenrekening verwijderd (zero-ed out via
  `eliminatie_rekening`).

#### Scenario: Multi-currency consolidation with FX reserve
@e2e exclude a server-side rule (computation, validation, authorisation or storage) with no screen of its own

- **GIVEN** een dochter in vreemde valuta (USD met EUR-functionele valuta)
- **WHEN** consolidatie wordt gegenereerd
- **THEN** worden balansposten tegen slotkoers (end-of-period rate) omgerekend,
  P&L tegen gemiddelde koers (per ConsolidatieMapping.valutaomrekening_methode),
  en wordt het wisselkoersverschil (unrealized FX gain/loss) op een aparte reserve
  gepresenteerd.

### REQ-MA-006: Migratie tussen administraties (asset transfer)

The system SHALL satisfy this requirement: Migratie tussen administraties (asset transfer).

Een vast actief, een contract of een werknemer moet van administratie A naar
administratie B kunnen worden overgedragen met behoud van historie.

#### Scenario: Fixed asset transfer with P&L impact
@e2e exclude a server-side rule (computation, validation, authorisation or storage) with no screen of its own

- **GIVEN** een vast actief in WERK-001 met boekwaarde 87.000 EUR
- **WHEN** deze wordt overgedragen aan WERK-002 met overdrachtswaarde 92.000 EUR
- **THEN** ontstaan: (1) een desinvesteringsboeking in WERK-001 met 5.000 EUR
  boekwinst (Dr. cash / Cr. fixed asset + gain), (2) een nieuwe activering in
  WERK-002 voor 92.000 EUR (Dr. fixed asset / Cr. equity), (3) een
  `AdministratieMigratie`-record dat beide journaalposten koppelt en de juridische
  grondslag (notariële akte) vastlegt.

#### Scenario: Employee transfer with accrued reserves
@e2e exclude a server-side rule (computation, validation, authorisation or storage) with no screen of its own

- **GIVEN** een werknemer wordt per 1 september overgedragen van WERK-001 naar
  WERK-002
- **WHEN** de migratie wordt verwerkt (status voorbereid → geboekt_beide)
- **THEN** wordt het arbeidscontract afgesloten in WERK-001 (met vertrekboeking van
  accrued vakantiegeld/13e-maand reserves), aangemaakt in WERK-002 (met
  instapboeking voor opgebouwde reserveringen vakantiegeld/13e maand van WERK-001),
  en wordt de payroll-verplichting overgenomen; both administraties show consistent
  employee GL balances.

#### Scenario: Migration rollback
@e2e exclude a server-side rule (computation, validation, authorisation or storage) with no screen of its own

- **GIVEN** een migratie wordt geannuleerd voordat beide kanten zijn geboekt (status
  = voorbereid)
- **WHEN** teruggedraaid (status → teruggedraaid)
- **THEN** wordt mutatie ongedaan gemaakt en blijven beide administraties in
  oorspronkelijke staat; draft journaalposten are discarded.

### REQ-MA-007: Per-administratie backup en data-export

The system SHALL satisfy this requirement: Per-administratie backup en data-export.

Iedere administratie moet onafhankelijk geback-upt en geëxporteerd kunnen worden.

#### Scenario: Full administratie export in Auditfile XAF
@e2e exclude an HTTP contract (the WHEN step is an API call) with no screen of its own

- **GIVEN** een accountant wil de jaarcijfers van klant WERK-001 over 2026 archiveren
- **WHEN** deze een full-export aanvraagt (via UI or API: administratie-scoped)
- **THEN** ontvangt deze een ZIP met alle journaalposten, balansen, jaarrekening en
  attached documents van uitsluitend WERK-001 in gestandaardiseerd Auditfile
  XAF-formaat; data isolation is enforced (no cross-administratie data in export).

#### Scenario: Administratie archival and data retention
@e2e exclude a server-side rule (computation, validation, authorisation or storage) with no screen of its own

- **GIVEN** een klant zegt het contract op
- **WHEN** diens administratie wordt geëxporteerd en gearchiveerd
- **THEN** gaat de administratie naar status `gearchiveerd` (transitioned from
  `actief`) en zijn alle data nog 7 jaar (wettelijke bewaartermijn per
  Algemene Wet inzake Rijksbelastingen art. 52) raadpleegbaar voor inzage maar niet
  meer muteerbaar; queries on archived administratie return read-only mode; writes
  fail.

#### Scenario: Per-administratie incremental backup
@e2e exclude a server-side rule (computation, validation, authorisation or storage) with no screen of its own

- **GIVEN** backup-schema `dagelijks` voor administratie WERK-001
- **WHEN** het backup-tijdvenster wordt bereikt
- **THEN** wordt slechts WERK-001 geback-upt zonder andere administraties te raken;
  backup is incremental (delta from last backup); other administraties' backup
  schedules are independent.

### REQ-MA-008: Fiscale eenheid VPB en BTW

The system SHALL satisfy this requirement: Fiscale eenheid VPB en BTW.

Administraties die fiscaal in één eenheid zitten moeten dit kunnen aanduiden voor
correcte BTW- en VPB-rapportage.

#### Scenario: VPB fiscal unit consolidation
@e2e exclude a server-side rule (computation, validation, authorisation or storage) with no screen of its own

- **GIVEN** administraties WERK en BEHEER zitten in fiscale eenheid VPB (linked via
  Administratie.fiscale_eenheid_vpb = BEHEER-uuid)
- **WHEN** de VPB-aangifte wordt gegenereerd (by future `bookkeeping-tax-filing` spec)
- **THEN** wordt slechts één aangifte gemaakt op naam van BEHEER met geconsolideerd
  resultaat; this spec provides the data structure (FK references); downstream specs
  implement the consolidation logic.

#### Scenario: BTW fiscal unit (no intercompany VAT)
@e2e exclude a server-side rule (computation, validation, authorisation or storage) with no screen of its own

- **GIVEN** administraties WERK en BEHEER in fiscale eenheid BTW (linked via
  Administratie.fiscale_eenheid_btw = BEHEER-uuid)
- **WHEN** intercompany-facturen worden gemaakt
- **THEN** wordt automatisch BTW-behandeling `fiscale_eenheid_geen_btw` toegepast op
  IntercompanyJournaalpost (marked in btw_behandeling field); slechts één
  BTW-aangifte wordt ingediend (logic deferred to `bookkeeping-vat-return` spec).

#### Scenario: Fiscal unit change mid-year
@e2e exclude a server-side rule (computation, validation, authorisation or storage) with no screen of its own

- **GIVEN** een administratie verlaat de fiscale eenheid per 1 juli
- **WHEN** de wijziging wordt geregistreerd (Administratie.fiscale_eenheid_vpb set
  to null, effective date = 2026-07-01)
- **THEN** wordt vanaf die datum normale BTW toegepast op intercompany-stromen (prior
  to 2026-07-01: no VAT; after: standard VAT); downstream tax-filing spec generates
  a correction proposal for the partial year.

### REQ-MA-009: Per-administratie audit-trail met cross-administratie viewer

The system SHALL satisfy this requirement: Per-administratie audit-trail met cross-administratie viewer.

Audit-logs zijn per administratie, maar gebruikers met multi-administratie-toegang
kunnen cross-administratie rapportages opvragen.

#### Scenario: Audit query filtered by active administratie
@e2e exclude a server-side rule (computation, validation, authorisation or storage) with no screen of its own

- **GIVEN** een audit-vraag "alle journaalposten geboekt door gebruiker X over Q1 2026"
- **WHEN** deze in administratie WERK-001 wordt gesteld (filtered by
  administrationId=WERK-001)
- **THEN** levert het systeem alleen posten uit WERK-001; cross-administratie results
  are excluded even if user has access elsewhere.

#### Scenario: Consolidated audit query for holding-controller

- **GIVEN** dezelfde vraag door een holding-controller met toegang tot WERK-001,
  WERK-002 en BEHEER-001
- **WHEN** deze opvraagt vanuit "consolidatie-view" (unified query across all
  accessible administraties)
- **THEN** levert het systeem gecombineerde resultaten met expliciete administratie-
  kolom (Administratie | Date | User | Journal Entry | Amount); results are grouped
  or flagged per administratie for clarity.

### REQ-MA-010: Administratie-aanmaak via wizard met template-overname

The system SHALL satisfy this requirement: Administratie-aanmaak via wizard met template-overname.

Het aanmaken van een nieuwe administratie moet binnen 5 minuten kunnen met sensibele
defaults via wizard.

#### Scenario: KvK pre-fill on new administratie
@e2e exclude a server-side rule (computation, validation, authorisation or storage) with no screen of its own

- **GIVEN** een accountant maakt een nieuwe BV-administratie aan via wizard
- **WHEN** deze KvK-nummer invult (e.g., "12345678")
- **THEN** haalt het systeem via KvK-koppeling (OpenConnector, deferred to impl)
  rechtsvorm, naam, adres en RSIN op en pre-vult deze velden; user confirms and
  adjusts as needed.

#### Scenario: Template selection for boekklaar setup
@e2e exclude a server-side rule (computation, validation, authorisation or storage) with no screen of its own

- **GIVEN** de wizard biedt template-keuze (e.g. "BV met loonadministratie en BTW
  maandaangifte")
- **WHEN** dit wordt gekozen
- **THEN** worden standaard chart-of-accounts (RGS 3.5), boekjaar (kalenderjaar),
  BTW-frequentie (maand), loonheffingsnummer-veld, and default backup-schema
  (dagelijks) aangezet, en is de administratie direct boekklaar; wizard completes
  in ~3 minutes.

#### Scenario: Holding-werkmij template chain
@e2e exclude a server-side rule (computation, validation, authorisation or storage) with no screen of its own

- **GIVEN** een holding wordt aangemaakt met al een bestaande werkmaatschappij in het
  systeem
- **WHEN** de holding wordt aangemaakt (wizard: rechtsvorm "bv", naam "Beheer B.V.")
- **THEN** biedt de wizard direct de koppeling (select existing WERK-administratie
  as dochter; Administratie.moederadministratie is set to holding; Administratie.dochters
  array on holding is updated); default consolidatie-mapping (1:1 chart-of-accounts
  copy) is suggested; user confirms or customizes.

### Requirement: REQ-MA-011 Shillinq SHALL export a real XAF 3.2 Auditfile Financieel per administration

The system SHALL produce a valid **XAF 3.2 (Auditfile Financieel)** document
scoped to a single administration, and SHALL expose a streaming administration-
export route that delivers it — fulfilling the REQ-MA-007 "Full administratie
export in Auditfile XAF" scenario, which today has no backing code (the shipped
`AdministrationController::exportScope()` returns only a scope descriptor).

The generator MUST emit the XAF namespace `http://www.auditfiles.nl/XAF/3.2`
(the Dutch national standard maintained by the Belastingdienst / XBRL
Nederland) and MUST assemble the mandatory XAF blocks — `header`, `company`,
`generalLedger` (from the administration's `Account` chart of accounts),
`customersSuppliers` (from the `Payee` / customer master), and `transactions`
(from `GLTransaction` + their `GLLine` children) — byte-native via `XMLWriter`.

The OECD **SAF-T** generator (`SaftReportGenerator`,
`urn:OECD:StandardAuditFile-Tax:2.00`) is a **different** standard and MUST NOT
be substituted for the Dutch XAF: a request for "het auditfile" in the
Netherlands means XAF 3.2. Both generators MAY coexist (`saft` and `xaf` report
ids).

The `transactions` block MUST hold the booked ledger only: a `GLTransaction` in
state `draft` was never booked and MUST NOT appear; `posted` and `reversed`
transactions (a reversal beside its compensating posting) MUST appear, so the
file reconciles. This XAF auditfile is the NIVRA-bestand the rekenkamer audit
pack asks for: the Auditfile Financieel succeeded the NIVRA audit file, and the
pack exports through this route rather than a second generator.

The export MUST enforce `administrationId` data isolation — no journal line,
account, or relation belonging to another administration may appear in the file.
Per the REQ-MA-007 scenario the full export MUST be deliverable as a ZIP bundling
the XAF document plus the administration's attached NC-Files documents.

#### Scenario: Full administration export produces a valid, namespaced XAF 3.2 file
@e2e exclude a server-side rule (computation, validation, authorisation or storage) with no screen of its own

- **GIVEN** an accountant requests the full export of administration `WERK-001` for financial year 2026 (via UI or API, administration-scoped)
- **WHEN** the XAF export runs
- **THEN** it returns an XAF document under the `http://www.auditfiles.nl/XAF/3.2` namespace containing the `header`, `company`, `generalLedger`, `customersSuppliers`, and `transactions` blocks assembled from `WERK-001`'s `Account`, `Payee`/customer, `GLTransaction`, and `GLLine` data

#### Scenario: XAF is not SAF-T
@e2e exclude a server-side rule (computation, validation, authorisation or storage) with no screen of its own

- **WHEN** the `xaf` export is generated
- **THEN** it declares the Dutch XAF 3.2 namespace `http://www.auditfiles.nl/XAF/3.2`, NOT the OECD SAF-T namespace `urn:OECD:StandardAuditFile-Tax:2.00`
- **AND** the pre-existing `SaftReportGenerator` remains available and unchanged as the separate OECD SAF-T surface

#### Scenario: Draft transactions are not in the auditfile
@e2e exclude a server-side rule (computation, validation, authorisation or storage) with no screen of its own

- **GIVEN** administration `WERK-001` has a posted transaction `2026-0001`, a draft `2026-0003`, a reversed `2026-0004` and its compensating posting `2026-0005`
- **WHEN** the XAF export runs for `WERK-001`
- **THEN** the `transactions` block lists `2026-0001`, `2026-0004` and `2026-0005`, and neither `2026-0003` nor any of its lines

#### Scenario: Administration data isolation in the export
@e2e exclude a server-side rule (computation, validation, authorisation or storage) with no screen of its own

- **GIVEN** two administrations `WERK-001` and `WERK-002` with data in the same register
- **WHEN** the XAF export runs for `WERK-001`
- **THEN** every account, relation, and journal line in the file has `administrationId == WERK-001` and no `WERK-002` row appears

#### Scenario: The exportScope descriptor resolves to real bytes
@e2e exclude a server-side rule (computation, validation, authorisation or storage) with no screen of its own

- **GIVEN** `AdministrationController::exportScope()` returns `{ format: 'xaf-3.2', ... }`
- **WHEN** the streaming administration-export route for that scope is called
- **THEN** it responds with the generated XAF 3.2 file (and, for a full export, a ZIP bundling the XAF plus the administration's attached documents) rather than only the descriptor

### Requirement: An administration has a jurisdiction (REQ-LFL-001)

`Administration` SHALL carry `jurisdiction` (ISO 3166 alpha-2, default NL).
It MUST NOT change once the administration has a posted transaction.

#### Scenario: An accountant creates a Belgian administration

- GIVEN an accountant in the setup wizard for a new administration
- WHEN they choose jurisdiction BE
- THEN the wizard offers the Belgian legislation pack as the chart and rate template

#### Scenario: The jurisdiction is fixed after posting

- GIVEN a Belgian administration with a posted transaction
- WHEN an administrator tries to change its jurisdiction to NL on the administration detail page
- THEN the change is refused with the reason that postings exist

### Requirement: Rule checks follow the administration's jurisdiction (REQ-LFL-002)

The posting and invoice rule checks SHALL evaluate the rules of the
administration's jurisdiction plus EU and global rules, and SHALL NOT apply
Dutch-only rules to a non-Dutch administration.

#### Scenario: A Belgian invoice is checked against Belgian rules

- GIVEN an invoice in Van Dijk Services BV/SRL
- WHEN it is issued
- THEN the rule check runs the BE, EU and global rules and no NL-only rule

### Requirement: A legislation pack seeds the chart and VAT rates (REQ-LFL-003)

Shillinq SHALL ship a Belgian pack with the Belgian minimum chart of accounts
and the VAT rates 0, 6, 12 and 21 percent, and SHALL seed a new
administration of that jurisdiction from it.

#### Scenario: The Belgian chart and rates are present

- GIVEN a new administration seeded from the BE pack
- WHEN the bookkeeper opens its chart of accounts page
- THEN accounts 400000 Handelsdebiteuren and 451000 Te betalen btw are listed
- AND a sales line offers VAT rates 0, 6, 12 and 21 percent

### Requirement: Dutch-only outputs refuse other jurisdictions (REQ-LFL-004)

The Dutch VAT return, SBR and ICP outputs MUST refuse an administration whose
jurisdiction is not NL, with a message naming the jurisdiction.

#### Scenario: A Dutch VAT return is not produced for a Belgian company

- GIVEN Van Dijk Services BV/SRL with jurisdiction BE
- WHEN a user asks for a Dutch VAT return for it from the report dialog
- THEN the dialog refuses with a message that the administration is Belgian

### Requirement: The chosen administration sticks (REQ-LMA-001)

Switching administration SHALL store the choice per user, and the context
endpoint SHALL return it as `activeAdministrationId` for as long as the user
is a member of it. When the user is no longer a member, it SHALL return the
first membership.

#### Scenario: A bookkeeper switches and reloads

- GIVEN a bookkeeper who is a member of Bakkerij Jansen and Kapsalon Mooi
- WHEN they choose Kapsalon Mooi in the administration switcher and the page reloads
- THEN the switcher shows Kapsalon Mooi as active
- AND the next login still shows Kapsalon Mooi

### Requirement: Lists show the active administration only (REQ-LMA-002)

Index pages over schemas that carry `administrationId` SHALL show only the
records of the active administration.

#### Scenario: The general ledger list follows the switch

- GIVEN posted transactions in both administrations
- WHEN the bookkeeper opens the general ledger page with Kapsalon Mooi active
- THEN only Kapsalon Mooi's transactions are listed

### Requirement: An office saves an administration as a template (REQ-LMA-003)

The administration detail page SHALL offer Save as template, which writes an
`AdministrationTemplate` with the administration's accounts and analytical
dimensions and no postings, relations or balances.

#### Scenario: The office saves its bakery chart

- GIVEN an accountant on the administration detail page of Bakkerij Jansen
- WHEN they choose Save as template and name it Kantoor De Boer MKB
- THEN the template lists Bakkerij Jansen's accounts and cost centres at version 1

### Requirement: A new administration starts from an office template (REQ-LMA-004)

The setup wizard's template step SHALL list office templates beside the
shipped RGS templates and SHALL seed the new administration from the one
chosen.

#### Scenario: A new client starts from the office template

- GIVEN the template Kantoor De Boer MKB
- WHEN an accountant creates Lunchroom Het Plein and picks that template in the setup wizard
- THEN Lunchroom Het Plein has account 8050 Omzet catering and the cost centres Winkel and Bakkerij

### Requirement: Followers receive template changes (REQ-LMA-005)

An administration that follows a template SHALL receive every account and
dimension the template adds and every name, type or description it changes,
when the template's version rises. An account the follower changed itself
MUST NOT be overwritten, and the run SHALL record what it added, updated and
skipped.

#### Scenario: Version 2 adds an account to both clients
@e2e exclude a server-side rule (computation, validation, authorisation or storage) with no screen of its own

- GIVEN Bakkerij Jansen and Kapsalon Mooi follow Kantoor De Boer MKB and Kapsalon Mooi renamed 8050
- WHEN the office saves version 2 with 4160 Scholingskosten
- THEN both administrations have 4160
- AND Kapsalon Mooi keeps its own name for 8050 and the run lists it as skipped

## Excluded from T1 (Deferred)

The following are explicitly **not** in scope of this spec:

- **Full consolidated P&L/balance-sheet rendering** — REQ-MA-005 provides the schema
  and pre-positioning; the actual rendering is in `bookkeeping-consolidatie` spec.
- **VPB/BTW consolidation logic** — REQ-MA-008 provides the data structure
  (FK references); the rules are in `bookkeeping-vat-return` and
  `bookkeeping-tax-filing` specs.
- **KvK pre-fill automation via OpenConnector** — REQ-MA-010 anticipates it; the
  integration is deferred to implementation discovery or a separate connector spec.
- **Migration of existing single-administratie installs** — The repair step auto-
  creates a default administratie for existing data; full migration tooling is a
  separate `opsx` change.
- **Advanced fiscal unit rules** — The schema supports `fiscale_eenheid_vpb` and
  `fiscale_eenheid_btw` references; the rules (e.g., "no intercompany VAT for
  BTW-eenheid") are delegated to downstream tax-filing specs.

## Conformance

- All Administratie-family schemas are declared in `lib/Settings/shillinq_register.json`
  per ADR-024.
- All financial schemas (Journaalpost, Factuur, GrootboekRekening,
  CommitmentBudget, Verplichting, VastActief, etc. — renamed 2026-08-20 by
  `budget-core-schema`: `Budget` collided with an unrelated `Budget`
  declared by `bookkeeping-provincies-bbv-variant` and was split into
  `BbvProgrammeBudget`/`CommitmentBudget`, see `design.md` §1) have
  `administratie: "uuid|ref:Administratie"` as a required field per
  ADR-031.
- All queries filter by active `administratie` context per ADR-018 data-isolation
  pattern.
- RBAC context tracks `sessionActiveAdministratie` and user's roles per administratie.
- Administratie-switcher UI component renders for users with multi-administratie
  access.
- Backup and export routines execute per-administratie, not per-installation.
