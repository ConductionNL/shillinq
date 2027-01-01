## ADDED Requirements

### Requirement: REQ-CLM-010 A contract has no hand-written storage

A contract SHALL be stored only through the OpenRegister object API on the `Contract` schema. The app SHALL NOT add a mapper or database table for contracts.

#### Scenario: A contract has no hand-written storage

- **GIVEN** the Shillinq codebase
- **WHEN** `lib/Db/` is scanned for mapper classes whose name says contract
- **THEN** none exists, and all contract data goes through the OpenRegister object API
- @e2e exclude specified ahead of its build: the architecture test belongs to the story that moves the contract code

### Requirement: REQ-CLM-011 Signature collection is delegated to the e-signature source

The lifecycle of REQ-CLM-002 SHALL gain two states between `draft` and `active`: `awaiting-signature` and `signed`, and `signed` SHALL move to `active` at the start date. The move from `awaiting-signature` to `signed` SHALL consume an integration source named `e-signature`. The provider (for example DocuSign, ValidSign or the native Nextcloud PDF signing) is a separate row of the integration and not a class of the app. The app SHALL NOT write a client for a signature provider. A contract SHALL enter `signed` only through the lifecycle.

#### Scenario: A direct write to the signed state is rejected

- **GIVEN** any caller
- **WHEN** they save a contract with the state `signed` through the generic object API, without the lifecycle
- **THEN** the save fails with a "lifecycle transition required" error

#### Scenario: A signed event closes the signature step

- **GIVEN** a contract in `awaiting-signature` whose supplier has signed through the configured e-signature provider
- **WHEN** the provider emits the `signed` event through the integration source
- **THEN** the contract moves to `signed`, `signedDocumentRef` is set from the event payload, and the audit trail records the external signature event

#### Scenario: Signature collection has no hand-written transport

- **GIVEN** the Shillinq codebase after the build
- **WHEN** `lib/` is scanned for `curl_init`, `GuzzleHttp\Client` and the host names of signature providers (for example `docusign.net` and `validsign.eu`)
- **THEN** no match exists, and the integration source is the only path
- @e2e exclude specified ahead of its build: the architecture test belongs to the story that moves the contract code

### Requirement: REQ-CLM-012 A renewal policy decides what the end date does

A `Contract` SHALL carry a `renewalPolicy` (for example `tacit` or `manual`) and a `noticePeriodDays`. A contract with a tacit renewal policy SHALL enter `expiring` (the renewal decision window of REQ-CLM-002) when the notice period starts, and SHALL notify its owner and the procurement management group at the notice start, 30 days before the end, 7 days before and on the last day. When the end date passes without a renewal, exactly one `renewal.window-missed` notification SHALL go to the owner and the procurement management group, and for a tacit policy to the compliance officer group too. Both are declared with `x-openregister-notifications`, and the app SHALL NOT write a notification service. The Dutch background is the Wet van Dam on tacit renewal.

#### Scenario: A tacit contract enters renewal and is warned three times

- **GIVEN** a contract with `renewalPolicy: "tacit"`, an end date of 2026-12-31 and `noticePeriodDays: 60`
- **WHEN** the date reaches 2026-11-01
- **THEN** the contract moves to `expiring`, and three further notifications fire before 2026-12-31

#### Scenario: A missed renewal window notifies once

- **GIVEN** a contract in `expiring` with the end date 2026-12-31
- **WHEN** the date becomes 2027-01-01 and no renewal has happened
- **THEN** exactly one `renewal.window-missed` notification is sent, and the engine's idempotency prevents a second

### Requirement: REQ-CLM-013 Contract lifecycle transitions are emitted as events through the OpenRegister pipeline

A `Contract` transition to `active`, `expiring`, `expired`, `renewed` and `terminated` SHALL emit a CloudEvent through OpenRegister's event pipeline, with the canonical envelope (id, source, specversion, type, subject, time, data) and `data` carrying the contract id, the counterparty id and the field delta. The app SHALL NOT write an event emitter or dispatcher of its own.

#### Scenario: An activated contract emits an event

- **GIVEN** a contract in `signed` whose start date is reached
- **WHEN** the lifecycle moves it to `active`
- **THEN** a `procurement.contract.active` CloudEvent appears on the OpenRegister event bus carrying the contract id, the counterparty id and the start and end dates in `data`

#### Scenario: There is no parallel event machinery

- **GIVEN** the Shillinq codebase
- **WHEN** `lib/Service/` is scanned for classes named `*EventEmitter*` or `*EventDispatcher*`
- **THEN** none exists outside the OpenRegister and Symfony framework code
- @e2e exclude specified ahead of its build: the architecture test belongs to the story that moves the contract code

### Requirement: REQ-CLM-014 Contract registers are read through OpenRegister GraphQL under its own roles

The `Contract`, supplier and decision registers SHALL be queryable through OpenRegister's GraphQL endpoint with filters declared in the schema metadata. The app SHALL NOT write a GraphQL resolver or a REST surface for other apps. Access SHALL follow the OpenRegister roles the app uses itself (`procurement-officer`, `contract-manager`, `procurement-compliance-officer`, `procurement-admin`); a consuming app SHALL NOT bypass them with a service-account role.

#### Scenario: Another app queries contracts through GraphQL

- **GIVEN** an app that asks for `contracts(state: active, supplier: $supplierId) { id, valueAmount, endDate }`
- **WHEN** the query resolves
- **THEN** OpenRegister's GraphQL endpoint answers it under OpenRegister RBAC, and the Shillinq codebase contains no GraphQL resolver class for it
- @e2e exclude specified ahead of its build: the architecture test belongs to the story that moves the contract code

#### Scenario: A user without a procurement role gets empty results

- **GIVEN** a user who is in none of the procurement roles
- **WHEN** they load a widget that queries contracts
- **THEN** the GraphQL response is empty because OpenRegister filters it, and the widget shows "no data" without a stack trace
