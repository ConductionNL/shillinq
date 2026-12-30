---
status: done
---

# Spec: bookkeeping-wbso-sno-administratie

**Status:** proposed
**Scope:** shillinq
**Tier:** T4-specialized (MKB / innovation)
**Depends on:** bookkeeping-cost-centers-dimensions

## Purpose

This specification defines the requirements for bookkeeping wbso sno administratie in the Shillinq Nextcloud accounting application, establishing the data model, behaviour and acceptance scenarios for this capability.

## Requirements



### REQ-WBSO-001: The system SHALL declare an `SoProject` register for S&O-projecten with an RvO link

The system SHALL satisfy this requirement: The system SHALL declare an `SoProject` register for S&O-projecten with an RvO link.

Per Wet vermindering afdracht loonbelasting hoofdstuk VA (WBSO),
S&O-werk MUST be administered per project + per employee. The
`SoProject` register (schema.org type: `schema:Project`) MUST
declare records with fields: `projectNaam` (string),
`rvoProjectNummer` (string — assigned by RvO),
`sEnOCertificaatNummer` (string — RvO certificate id),
`looptijdStart` (date), `looptijdEind` (date), `costCenterId` (FK
to `CostCenter` from T4-base), `status` (enum
`aangevraagd | toegekend | afgerond`). Per ADR-031 a declarative
register — no PHP S&O service.

#### Scenario: A toegekend S&O-project is registered
@e2e exclude a server-side rule (computation, validation, authorisation or storage) with no screen of its own

- **GIVEN** an MKB with an RvO S&O-certificaat 2026/0001
- **WHEN** an `SoProject` with `rvoProjectNummer: '2026/0001'`,
  `status: 'toegekend'` is stored
- **THEN** the save MUST succeed; **AND** the project MUST be
  referenceable from the hours administration (REQ-WBSO-002).

### REQ-WBSO-002: The system SHALL declare an `SoUrenStaat` register for per-employee per-week per-project hours administration

The system SHALL satisfy this requirement: The system SHALL declare an `SoUrenStaat` register for per-employee per-week per-project hours administration.

The `SoUrenStaat` register (schema.org type: `schema:Action`)
MUST declare records with fields: `soProjectId` (FK to
`SoProject`), `medewerkerId` (string — reference to a Nextcloud
user OR to a `Detachering` record from REQ-DPA-002), `weekISO`
(string in ISO-8601 week format, e.g. `2026-W14`), `aantalUren`
(number ≥ 0, decimals allowed down to 0.25 hour),
`taakOmschrijving` (string), `state` (enum
`draft | goedgekeurd | afgesloten`). An
`x-openregister-lifecycle` MUST declare the state transitions
`draft → goedgekeurd → afgesloten` with an approval-workflow per
ADR-022 on the `goedgekeurd` transition.

#### Scenario: An uren-staat must be goedgekeurd before being afgesloten
@e2e exclude not covered, spec drift: the WBSO fragment declares `WbsoBeschikking`, `SoUurregistratie` and `WbsoMededeling` only; there is no `SoUrenStaat` schema, so no transition from `draft` to `afgesloten` exists to refuse.

- **GIVEN** an `SoUrenStaat` in `state: 'draft'`
- **WHEN** an operator attempts the `afgesloten` transition
  without going through `goedgekeurd`
- **THEN** the transition MUST be refused ("lifecycle
  precondition: state must be goedgekeurd").

### REQ-WBSO-003: The system SHALL produce an RvO mededeling per quarter as a docudesk document

The system SHALL satisfy this requirement: The system SHALL produce an RvO mededeling per quarter as a docudesk document.

Per RvO WBSO regulation, a mededeling of actually realised S&O
hours + loonkosten per quarter MUST be reported to RvO. The
mededeling MUST be generated as a docudesk document populated
from an `x-openregister-aggregations` block that sums
`SoUrenStaat` records (with `state ≠ 'draft'`) per quarter per
project. Per ADR-031, no PHP mededeling renderer.

#### Scenario: Mededeling 2026-Q1 sums all goedgekeurde uren
@e2e exclude a server-side rule (computation, validation, authorisation or storage) with no screen of its own

- **GIVEN** 3 S&O-projecten with goedgekeurde uren-staten across
  weeks `2026-W01..W13`
- **WHEN** the Q1 mededeling is rendered
- **THEN** the docudesk document MUST show the total goedgekeurde
  hours per project.

### REQ-WBSO-004: The system SHALL produce an RvO kwartaalrapportage + jaarrapport via docudesk

The system SHALL satisfy this requirement: The system SHALL produce an RvO kwartaalrapportage + jaarrapport via docudesk.

In addition to the mededeling, a kwartaalrapportage (operational
progress per project) and a jaarrapport (annual close +
results) MUST be generated as docudesk documents from the same
hours data. Templates MUST follow RvO-conform layout; rendering
MUST go through docudesk; no app-local renderer.

#### Scenario: Jaarrapport bundles all four kwartaalmededelingen
@e2e exclude a server-side rule (computation, validation, authorisation or storage) with no screen of its own

- **GIVEN** four submitted kwartaalmededelingen for 2026
- **WHEN** the jaarrapport 2026 is rendered
- **THEN** the document MUST show the aggregate totals identical
  to the sum of the four kwartaalmededelingen.

### REQ-WBSO-005: RvO submissions SHALL ride openconnector sources — no app-local HTTP

The system SHALL satisfy this requirement: RvO submissions SHALL ride openconnector sources — no app-local HTTP.

Per ADR-019, every RvO submission (mededeling, kwartaalrapportage,
jaarrapport) MUST go through an openconnector source row.
Shillinq MUST reference the openconnector source ids from the
docudesk template output-channel declaration. No
`lib/Service/RvoSubmissieClient.php`.

#### Scenario: Mededeling upload flows via openconnector
@e2e exclude not covered, spec drift: no WBSO code sends a mededeling through an openconnector source or records an RvO response. Only the submit guard is tested, in tests/Unit/Service/WbsoSnoAdministratieFragmentTest.php::testMededelingSubmitIsGuarded.

- **GIVEN** a generated docudesk mededeling document
- **WHEN** the operator triggers the upload
- **THEN** the transmission MUST flow via the openconnector
  source; **AND** the RvO response MUST be recorded in the
  audit-trail-immutable per ADR-022.

### REQ-WBSO-006: The afdrachtvermindering loonheffing SHALL be computed declaratively from S&O-uren × S&O-uurloon

The afdrachtvermindering loonheffing per loonaangifte period MUST
be an `x-openregister-calculations` block that computes
`SoUrenStaat.aantalUren` × `medewerker.sEnOUurloon` ×
`actueelAfdrachtPercentage` (seeded from RvO 2026, default 32%
for regular S&O and 40% for starters). The afdracht is a
**projected** value — the RvO mededeling is the
**authoritative** value used in the loonaangifte. Shillinq MUST
show both values for reconciliation.

#### Scenario: Projected and RvO mededeling appear side by side in the hours detail view
@e2e exclude not covered, spec drift: `WbsoAdministratieService::realisatieSummary` reports realised hours per beschikking with its `rvoReference`; nothing compares a projected afdracht with an RvO amount or raises a reconciliation warning.

- **GIVEN** a Q1 with €40 000 projected afdracht and an RvO
  mededeling returning €38 500
- **WHEN** the WBSO detail view for Q1 renders
- **THEN** both amounts MUST appear side by side; **AND** a
  reconciliation warning MUST surface the €1 500 delta for the
  loonheffing administration.

### REQ-WBSO-007: WBSO administration SHALL be reachable through a feature-flag-controlled manifest navigation entry

`src/manifest.json` MUST declare a feature-flag-controlled menu
entry (`featureFlags.mkb-wbso`) under `Bookkeeping > WBSO` with
sub-pages for Projecten, Uren-staten, Mededelingen +
Kwartaalrapportages + Jaarrapport, and Afdrachtvermindering. Per
ADR-024 Tier-4, no bespoke Vue files.

#### Scenario: WBSO menu toggles with the feature flag
@e2e exclude not covered, spec drift: the WBSO manifest fragment declares no `featureFlags.mkb-wbso`. Its Bookkeeping menu entries (Chart of Accounts, Transactions, Documents) are always present, so there is no flag state to switch.

- **GIVEN** the manifest declares `featureFlags.mkb-wbso`
- **WHEN** the flag is ON
- **THEN** the four WBSO sub-pages MUST appear.
- **WHEN** the flag is OFF
- **THEN** the menu MUST NOT render.

### REQ-WBSO-008: The Bookkeeping Transactions and Documents lists SHALL read the ledger and the financial documents

`GET /api/v1/transactions` MUST list the administration's `GLTransaction`
rows (number, journal type, posting date, description, the sum of the
debit `GLLine` amounts, state) and `GET /api/v1/documents` the
administration's quotes, invoices, payment requests and payouts in the row
shape of the financial-documents panel. Neither reads a schema the register
does not declare, and neither offers a write: postings go through the
ledger and documents are issued in their own pages.

#### Scenario: The transactions list shows a posted ledger entry
@e2e exclude partly covered by tests/Unit/Service/WbsoTransactionServiceTest.php::testTheListReadsTheLedgerOfTheAdministration (phpunit) — the list returns `MEM-2026-0007`, 2026-03-31, amount 125.5 from the debit lines, status posted, with one read per period. Not covered: the page that renders the rows and the absence of a create button.

- **GIVEN** a posted `GLTransaction` `MEM-2026-0007` dated 2026-03-31 with
  debit lines of 100.00 and 25.50
- **WHEN** a bookkeeper of that administration opens Bookkeeping > Transactions
- **THEN** the row reads `MEM-2026-0007`, 2026-03-31, amount 125.50, status
  posted
- **AND** the page offers no create button.

#### Scenario: The documents list shows an issued invoice
@e2e exclude partly covered by tests/Unit/Service/WbsoDocumentServiceTest.php::testTheListReadsTheFinancialDocumentsOfTheAdministration and ::testATypeNarrowsTheList (phpunit) — the list returns `INV-2026-0042` with its type, date and status, and a type filter narrows it. Not covered: the page itself and the link from a row to the invoice's page.

- **GIVEN** an `ARInvoice` `INV-2026-0042` issued 2026-04-02
- **WHEN** the caller filters Bookkeeping > Documents on type `invoice`
- **THEN** the invoice is listed with its number, date and status and links
  to its page.
