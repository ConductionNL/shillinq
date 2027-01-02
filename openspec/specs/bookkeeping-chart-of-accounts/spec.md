---
status: done
---

# Spec: bookkeeping-chart-of-accounts

**Status:** proposed
**Scope:** shillinq
**Tier:** T1 (foundation)
**Depends on:** none

## Purpose

This specification defines the requirements for bookkeeping chart of accounts in the Shillinq Nextcloud accounting application, establishing the data model, behaviour and acceptance scenarios for this capability.

## Requirements

### Requirement: REQ-CoA-001: The system SHALL store the chart of accounts as an OpenRegister-managed `Account` register

The chart of accounts MUST be declared as a register in
`lib/Settings/shillinq_register.json` per ADR-024, with the `Account`
schema as the canonical entity. No custom PHP model, no custom database
table, no parallel link table (per ADR-022 anti-pattern list). The
register is exposed through OpenRegister's generic CRUD HTTP surface;
shillinq adds no per-app endpoint.

#### Scenario: Operator inspects the chart of accounts via the OpenRegister API
@e2e exclude covered in part by tests/Unit/Scenario/ChartOfAccountsReadPathScenarioTest.php::testNoShillinqSideAccountListPathExists (phpunit): shillinq has no account controller, service, mapper or list route, so the list is OpenRegister's; the seeded records and the pagination are OpenRegister's behaviour and are not asserted here


- **GIVEN** shillinq is installed and the repair step has seeded the
  `Account` register with the RGS 3.5 SMB template
- **WHEN** an authenticated operator calls
  `GET /index.php/apps/openregister/api/objects/shillinq/Account`
- **THEN** the response MUST list the seeded `Account` records,
  paginated per OR's standard list contract, with no shillinq-side
  controller in the call path.

#### Scenario: Reviewer confirms no parallel storage

@e2e exclude static code-review check: verified by PHPUnit/linter (absence of Mapper classes) — not browser-observable

- **GIVEN** the shillinq codebase
- **WHEN** scanned for `lib/Db/` Mapper classes or `appinfo/info.xml`
  table declarations naming `accounts` / `chart_of_accounts`
- **THEN** no such classes or declarations SHALL exist.

### Requirement: REQ-CoA-002: The `Account` schema SHALL declare a fixed minimum field set

The `Account` schema MUST declare the following fields with the typing
below. Additional fields MAY be added later (additive only).

| Field | Type | Required | Purpose |
|---|---|---|---|
| `accountNumber` | string | Yes | RGS-style account code (e.g. `1000`, `4100`) |
| `name` | string | Yes | Human-readable account name |
| `accountType` | enum | Yes | One of `assets`, `liabilities`, `equity`, `revenue`, `expenses` |
| `currency` | string (ISO 4217) | Yes | Account's base currency (e.g. `EUR`) |
| `parentAccountNumber` | string | No | FK to parent `Account.accountNumber` for hierarchy |
| `isClosingAccount` | boolean | No (default `false`) | Designates this as the administration's closing account (see REQ-CoA-009) |
| `administrationId` | string | Yes | FK to the administration owning the account |
| `lifecycleState` | enum | Yes | One of `active`, `blocked`, `archived` (see REQ-CoA-005) |
| `description` | string | No | Operator-authored description |

OpenRegister's built-in fields (`id`, `uuid`, `version`, `createdAt`,
`updatedAt`, `owner`, `auditTrail`, `relations`, …) are not redeclared
per `adr-000-data-model.md`'s top-of-file note.

#### Scenario: Schema validator accepts a minimal RGS account

@e2e exclude OR schema validation: tested via OR's schema-validation API or PHPUnit — no browser DOM to assert

- **GIVEN** the `Account` schema is loaded
- **WHEN** an object `{accountNumber: "1000", name: "Cash", accountType: "assets", currency: "EUR", administrationId: "adm-1", lifecycleState: "active"}` is validated
- **THEN** validation MUST pass.

#### Scenario: Schema validator rejects an unknown accountType

@e2e exclude OR schema validation: tested via OR's schema-validation API or PHPUnit — no browser DOM to assert

- **GIVEN** the schema
- **WHEN** an object with `accountType: "magic"` is validated
- **THEN** validation MUST fail with an enum-violation error.

### Requirement: REQ-CoA-003: The `Account` schema SHALL declare a self-relation for hierarchy via `x-openregister-relations`

Account hierarchy MUST be declared as an `x-openregister-relations`
self-relation: `parentAccountNumber` points at another
`Account.accountNumber`. The relation MUST be traversable by
OpenRegister's relation engine; no app-local join code.

#### Scenario: A sub-account references its parent

@e2e exclude OR relation engine: tested via OR's relation-traversal API — no Shillinq-specific DOM

- **GIVEN** parent account `1000 Cash` and child account `1010 Petty Cash`
- **WHEN** the child's `parentAccountNumber` is set to `1000`
- **THEN** OpenRegister's relation engine MUST resolve the child's
  parent on read; **AND** querying `1000`'s children MUST return at
  least `1010`.

#### Scenario: An orphaned child fails the relation guard

@e2e exclude OR relation validator: tested via OR's API or PHPUnit — no browser DOM to assert

- **GIVEN** a child account references a parent `9999` that does not
  exist in the same administration
- **WHEN** the object is saved
- **THEN** OR's relation validator SHOULD reject the save with a
  resolvable error message naming the missing parent.

### Requirement: REQ-CoA-004: The `Account` schema SHALL declare a canonical Schema.org annotation

The system SHALL ensure the `Account` schema declares a canonical Schema.org annotation.

For interoperability with shared catalogues and the MCP discovery
endpoint, the schema MUST carry a Schema.org type annotation (per
shillinq config.yaml `rules.specs`). The canonical mapping is
`schema:DefinedTerm` for ledger codes (an `Account` is a coded
financial classifier, not a transaction); the existing ADR-000 entry
for `GeneralLedgerAccount` uses `schema:Product` and SHALL be
reconciled to `schema:DefinedTerm` in the data-model ADR update task.

#### Scenario: Schema annotation surfaces in the MCP discovery output

@e2e exclude MCP/API contract: tested via OR's MCP discovery endpoint — no Shillinq browser DOM to assert

- **GIVEN** the `Account` schema is loaded
- **WHEN** OR's MCP discovery endpoint is queried
- **THEN** the schema's Schema.org type MUST be exposed as
  `schema:DefinedTerm` (or, if the reconciliation lands later, the
  ADR-000-aligned value once agreed).

### Requirement: REQ-CoA-005: Accounts SHALL have a declarative active/blocked/archived lifecycle

The `Account` schema MUST declare an `x-openregister-lifecycle` block
with the following states and transitions (per ADR-031):

- `active` — fully usable for new postings (default on create)
- `blocked` — readable, referenceable by existing postings, but
  rejected as the target of new GL lines
- `archived` — historical only; no new postings, no edits; remains
  queryable

Transitions:

| From | To | Trigger | Guard |
|---|---|---|---|
| `active` | `blocked` | operator action | none |
| `blocked` | `active` | operator action | none |
| `active` | `archived` | operator action | the account has no open balance (sum of debit – credit lines = 0) |
| `blocked` | `archived` | operator action | same |

The "no open balance" precondition SHOULD be declared via OR's
aggregation extension (`x-openregister-aggregations` summing the
account's `GLLine` rows). If the aggregation engine cannot express
the sum across schemas, a thin PHP guard (single method) MAY be
referenced from `requires`, per ADR-031 §"PHP guards remain a
legitimate seam".

#### Scenario: Blocking an account prevents new postings against it

@e2e exclude OR lifecycle precondition: state-machine guard enforced by OR on object save — no Shillinq browser UI to assert

- **GIVEN** account `4100 Sales` in state `active`
- **AND** the operator transitions it to `blocked`
- **WHEN** a new `GLLine` is attempted with `accountNumber: "4100"`
- **THEN** the save MUST fail with an "account blocked" error
  surfaced from the OR lifecycle precondition on `GLLine`.

#### Scenario: Archiving an account with non-zero balance fails

@e2e exclude OR lifecycle precondition: balance guard enforced by OR on transition — no Shillinq browser UI to assert

- **GIVEN** account `4100 Sales` has open postings with a non-zero
  balance
- **WHEN** the operator attempts the `archived` transition
- **THEN** the transition MUST be rejected with a "non-zero balance"
  error and the account state MUST remain `active`/`blocked`.

### Requirement: REQ-CoA-006: The system SHALL ship RGS template seed data for SMB, ZZP, and government variants

Three seed files under `lib/Settings/seeds/` MUST be shipped:
`rgs-3.5-mkb.json`, `rgs-3.5-zzp.json`, `rgs-bbv.json`. Each is a
JSON array of `Account` records conforming to the schema declared in
REQ-CoA-002, carries an `_meta` block identifying its RGS variant +
version, and starts with an SPDX header per
`feedback_spdx-in-docblock.md`.

Templates MAY evolve over time; filename version pinning
(`rgs-3.5-*` vs `rgs-4.0-*`) allows side-by-side coexistence.

#### Scenario: Each seed file parses as JSON and validates

@e2e exclude static JSON validation: tested by `validate-manifest.js` or PHPUnit — no browser DOM to assert

- **GIVEN** any of the three seed files
- **WHEN** parsed as JSON
- **THEN** parsing MUST succeed; **AND** every record in the array
  MUST validate against the `Account` schema.

#### Scenario: The bookkeeper persona recognises the template

@e2e exclude domain-expert content review: manual or static diff check — not browser-automatable

- **GIVEN** a competent Dutch SMB bookkeeper persona reads
  `rgs-3.5-mkb.json`
- **THEN** the structure (asset / liability / equity / revenue /
  expense top-level groupings) SHALL match the RGS 3.5 SMB reference
  chart documented at `https://www.referentiegrootboekschema.nl`.

### Requirement: REQ-CoA-007: The repair step SHALL seed the selected RGS template on first install, idempotently

The shillinq repair step (or migration class) MUST extend
`ConfigurationService::importFromApp()` to load the selected RGS
template into the `Account` register on first install. The seed
operation MUST be idempotent: re-running the repair step MUST NOT
duplicate seeded records, and MUST NOT overwrite operator edits to
seeded records (per the per-administration override allowance).

#### Scenario: First-install seed populates the register

@e2e exclude PHP repair step: tested via PHPUnit InitializeSettingsTest — not browser-observable

- **GIVEN** a fresh shillinq install with the SMB template selected
- **WHEN** the repair step runs
- **THEN** the `Account` register MUST contain the ~150 SMB template
  records.

#### Scenario: Repair re-run does not overwrite operator edits

@e2e exclude PHP repair step idempotency: tested via PHPUnit — not browser-observable

- **GIVEN** the template is seeded and the operator has renamed
  account `4100` from `Sales` to `Omzet binnenland`
- **WHEN** the repair step is re-run (e.g. after an app upgrade)
- **THEN** account `4100`'s name MUST remain `Omzet binnenland`;
  the seed step MUST NOT revert operator edits.

### Requirement: REQ-CoA-008: Chart of accounts SHALL be reachable through the shillinq manifest navigation

`src/manifest.json` MUST declare a navigation entry (`Bookkeeping >
Chart of Accounts` or top-level — exact placement settled in the
implementing cycle's UX review) with a `type: index` page binding to
the `Account` register and a `type: detail` page for individual
accounts. Both pages MUST be rendered by the generic
`@conduction/nextcloud-vue` `CnIndexPage` / `CnDetailPage`
components driven by manifest config — no bespoke Vue files (per
ADR-024 Tier-4 + the existing `customComponents.js` "empty on
purpose" convention).

#### Scenario: The index page lists accounts

- **GIVEN** the manifest declares the Chart of Accounts pages
- **WHEN** an operator opens `/index.php/apps/shillinq/chart-of-accounts`
- **THEN** the page MUST render via `CnIndexPage` showing the
  seeded accounts with default columns (accountNumber, name,
  accountType, lifecycleState).

#### Scenario: The detail page renders an account


- **GIVEN** an account exists
- **WHEN** the operator drills into it
- **THEN** the detail page MUST render via `CnDetailPage` showing
  fields from REQ-CoA-002 and the lifecycle-state actions allowed
  by REQ-CoA-005.

### Requirement: REQ-CoA-009: Each administration SHALL designate exactly one account as the closing account

The system SHALL ensure each administration designates exactly one account as the closing account.

The `isClosingAccount` boolean field MAY be true on at most one
`Account` record per administration (uniqueness constraint scoped to
`administrationId`). This account is used by T3's period-close
capability to absorb period-end results into equity. The
constraint MUST be enforced declaratively by OR's uniqueness or
single-true field validator if supported, otherwise by a thin
lifecycle precondition on `Account.save`.

#### Scenario: Designating a second closing account fails

@e2e exclude OR uniqueness constraint: enforced at data-layer via OR's single-true field validator — no Shillinq browser UI to assert

- **GIVEN** account `8990 Resultaat lopend boekjaar` in
  administration `adm-1` already has `isClosingAccount: true`
- **WHEN** the operator tries to save another account in the same
  administration with `isClosingAccount: true`
- **THEN** the save MUST fail with a "closing account already
  designated" error naming the existing closing account.

#### Scenario: Re-designating the closing account requires explicit clearing

@e2e exclude OR constraint relaxation sequence: data-layer logic tested via OR's API or PHPUnit — no browser DOM to assert

- **GIVEN** the closing-account designation is on `8990`
- **WHEN** the operator first clears `isClosingAccount` on `8990`,
  then sets it on a different account
- **THEN** the second save MUST succeed.

### Requirement: An account declares the sub-ledger that owns it (REQ-LBR-001)

`Account` SHALL carry a nullable `controlAccountFor` (`receivables`,
`payables`, `vat`, `expense-claims`, `payroll`). The posting mappings that
select a control account SHALL select it by this field.


#### Scenario: An administrator marks the VAT account as a control account

- GIVEN an administrator on the chart of accounts detail page of account 2110 BTW-schuld
- WHEN they set control account for to vat and save
- THEN the account shows control account for vat

### Requirement: A person cannot post by hand on a control account (REQ-LBR-002)

When a journal entry or a general ledger transaction made by a person is
posted, the post guard MUST refuse it if any line is on an account with
`controlAccountFor` set, unless the posting comes from that sub-ledger. The
refusal SHALL name the account and its control role. Postings materialised
by a sub-ledger SHALL NOT be refused by this check.


#### Scenario: A bookkeeper tries a memorial entry on receivables

- GIVEN a draft journal entry on the journal detail page with a debit line on 1100 Debiteuren and a credit line on 8000 Netto-omzet
- WHEN the bookkeeper presses Post without approval
- THEN the post is refused with a message naming 1100 Debiteuren as the receivables control account
- AND the entry stays in draft

@e2e exclude covered by tests/Unit/Lifecycle/PostingGuardsThroughAdapterTest.php::testAManualJournalEntryOnAControlAccountIsRefusedNamingIt (phpunit)

#### Scenario: A posted sales invoice still books receivables

@e2e exclude covered by tests/Unit/Lifecycle/Action/MaterialiseGlTransactionActionTest.php::testAnIssuedSalesInvoiceBooksReceivablesRevenueAndVat (phpunit)

- GIVEN an issued sales invoice whose posting materialises a debit on 1100 Debiteuren
- WHEN the invoice is posted
- THEN the ledger transaction is written with the line on 1100

#### Scenario: A bank booking posts its VAT line

- GIVEN a bank line booked by hand to 4910 with 21 percent VAT
- WHEN the booking is confirmed
- THEN the journal entry posts with its VAT line on 1230 BTW-vordering

@e2e exclude covered in part by tests/Unit/Service/Ledger/Booking/BankLineBookingTest.php::testABankLineBookedToOtherCostsPostsItsVatLineOnTheInputVatAccount (phpunit: a -121.00 bank line booked to 4910 at 21 percent with VAT account 1230 builds the journal rows 4910 debit 100.00, 1230 debit 21.00 and the bank credit 121.00). Not asserted: the confirm step that saves the entry, and that 1230 is the account the chart of accounts names "BTW-vordering"; the booking takes the VAT account as the choice it is given

### Requirement: The booking line shows the account's guidance (REQ-LBR-003)

The lines on the journal detail page and the general ledger detail page
SHALL show each line's account with its `description` under it, and SHALL
mark a control account.


#### Scenario: A bookkeeper sees when to use the housing account

- GIVEN account 4000 Huisvesting with the description "Huur, energie en schoonmaak van het kantoor. Niet voor thuiswerkvergoedingen."
- WHEN a bookkeeper opens a journal entry with a line on 4000
- THEN that description is shown under the account on the line

### Requirement: A ledger account carries a deductible share and a private-share account (REQ-TVRD-003)

An `Account` SHALL carry a deductible percentage from 0 to 100, defaulting
to 100, and a private-share account. The chart of accounts detail page
SHALL show and edit both, and a percentage below 100 MUST NOT be saved
without a private-share account.

#### Scenario: A sole trader sets the business share of car costs

- GIVEN the bookkeeper of Bakkerij De Korenbloem on the detail page of account 4520 Autokosten
- WHEN they set the deductible percentage to 70 and the private-share account to 1810 Privé-opnames
- THEN the account page shows 70 percent deductible with private share to 1810
