---
status: done
---

# Spec: app-administration

**Status:** done
**Scope:** shillinq
**Tier:** T0 (platform)
**Depends on:** none

**OpenSpec changes:** [retrofit-2026-05-25-app-administration](../../changes/archive/2026-05-31-retrofit-2026-05-25-app-administration/) _(archived 2026-05-31)_

> Reverse-engineered from observed code (ADR-003 retrofit). Describes the
> application-administration surface as it ships today.

## Purpose

Defines the application-administration surface of Shillinq as it ships
today: the authenticated settings endpoint, forced register-configuration
re-import, the public health probe, the admin-only metrics endpoint, and
the generic OpenRegister object store used by the Vue shell.

## Requirements

### Requirement: REQ-Admin-001 The system SHALL expose the app's configuration through a settings endpoint

Shillinq MUST provide an authenticated settings surface backed by
`SettingsService`. `GET /apps/shillinq/api/settings` returns the
managed config keys (`register`, `rgs_template`, `administration_id`)
plus the derived metadata fields `openregisters` (whether OpenRegister
is installed) and `isAdmin` (whether the current user is a Nextcloud
admin). `PUT /apps/shillinq/api/settings` (route `settings#update`, the
canonical AppHost write) persists any supplied managed key via
`IAppConfig` and returns the refreshed settings; `POST
/apps/shillinq/api/settings` (route `settings#create`) is the legacy
alias for the same write and MUST remain byte-identical in behaviour.
Keys not in the managed set are ignored.

Because shillinq KEEPS its own `SettingsController` rather than adopting
the AppHost generic, no generic controller is aliased in to cover the
canonical route names — every method the canonical table routes to
`settings#` MUST exist on shillinq's own class, otherwise the request
fails with a 500 (`ReflectionException`) rather than a 404.

#### Scenario: Operator reads current settings

@e2e exclude REST API contract: covered by PHPUnit SettingsControllerTest — not browser-observable

- **GIVEN** shillinq is installed
- **WHEN** an authenticated user calls `GET /apps/shillinq/api/settings`
- **THEN** the response MUST contain each managed config key (empty
  string when unset) plus `openregisters` and `isAdmin` flags.

#### Scenario: Operator updates a managed key

@e2e exclude REST API contract: covered by PHPUnit SettingsControllerTest — not browser-observable

- **GIVEN** an authenticated request to `POST /apps/shillinq/api/settings`
  with `{ "register": "shillinq" }`
- **WHEN** the request is processed
- **THEN** the `register` app-config value MUST be stored as a string and
  the response MUST report `success: true` with the refreshed `config`.

#### Scenario: Canonical PUT write reaches the kept controller

@e2e exclude REST API contract: covered by PHPUnit SettingsControllerWriteTest — not browser-observable

- **GIVEN** the canonical AppHost route table routes
  `PUT /apps/shillinq/api/settings` to `settings#update` and shillinq ships
  its own `SettingsController`, so no generic is aliased in
- **WHEN** an admin sends `PUT /apps/shillinq/api/settings` with
  `{ "register": "shillinq" }`
- **THEN** `SettingsController::update()` MUST exist and be dispatchable, the
  value MUST be persisted, and the response MUST report `success: true` with
  the refreshed `config` — identical to the `POST` alias.

### Requirement: REQ-Admin-002 The system SHALL support forced re-import of the register configuration

Shillinq MUST offer an operator action that re-imports
`lib/Settings/shillinq_register.json` into OpenRegister via
`ConfigurationService::importFromApp()` with `force: true`, regardless of
the currently-installed version. When OpenRegister is unavailable, the
configuration file is missing, or the import returns an empty result, the
action MUST fail gracefully with `success: false` and a human-readable
message rather than throwing.

#### Scenario: Operator forces a configuration re-import

@e2e exclude REST API contract: covered by PHPUnit SettingsControllerTest::testLoadReturnsConfigurationResult — not browser-observable

- **GIVEN** OpenRegister is installed and `shillinq_register.json` is present
- **WHEN** the operator triggers the `load` action
- **THEN** the configuration MUST be imported with `force: true` and the
  response MUST report `success: true` with the imported `version`.

#### Scenario: Re-import attempted without OpenRegister

@e2e exclude REST API contract: requires uninstalling OpenRegister mid-test; covered by PHPUnit SettingsControllerTest — not browser-testable

- **GIVEN** OpenRegister is not installed
- **WHEN** the `load` action runs
- **THEN** the response MUST report `success: false` with a message
  stating OpenRegister is not installed, and MUST NOT throw.

### Requirement: REQ-Admin-003 The system SHALL expose a public health endpoint

Shillinq MUST provide an unauthenticated (`PublicPage`, CSRF-exempt)
health endpoint that returns a JSON body `{ status: "ok", app: "shillinq" }`,
suitable for liveness probes and uptime monitors.

#### Scenario: Monitor probes health

@e2e exclude REST API liveness probe: HTTP-level check only, no DOM interaction. The endpoint is no longer served by this app: appinfo/routes.php returns \OCA\OpenRegister\AppHost\Routes::standard(), and the AppHost adoption deleted the app-local health controller and its PHPUnit class. The contract now belongs to OpenRegister's AppHost, and NOTHING in this repository tests it

- **GIVEN** the app is running
- **WHEN** any client calls the health endpoint
- **THEN** the response MUST be JSON with `status: "ok"` and
  `app: "shillinq"`, requiring no authentication.

### Requirement: REQ-Admin-004 The system SHALL expose an admin-only metrics endpoint

Shillinq MUST provide a metrics endpoint guarded by
`AuthorizedAdminSetting` that returns a JSON body containing the app id and
a `metrics` collection. The collection MAY be empty (current placeholder
shape); the endpoint MUST remain reachable only to authorized admins.

#### Scenario: Admin reads metrics

@e2e exclude REST API contract, not browser-observable. Same as the health probe above: the AppHost adoption removed the app-local metrics controller and its PHPUnit class, and the endpoint is served by \OCA\OpenRegister\AppHost\Routes::standard(). NOTHING in this repository tests it

- **GIVEN** an authorized admin
- **WHEN** the admin calls the metrics endpoint
- **THEN** the response MUST be JSON containing `app: "shillinq"` and a
  `metrics` array (currently empty).

### Requirement: REQ-Admin-005 The frontend SHALL read register data through a generic OpenRegister object store

The Vue shell MUST use a generic Pinia object store that is configured
once with the OpenRegister object and schema base URLs, lets callers
register named object types (mapping a type to its register + schema),
and fetches objects for a registered type via the OpenRegister object
API (carrying the Nextcloud request token). Fetching an unregistered
type MUST warn and return an empty list rather than erroring. The
settings store MUST likewise load and persist settings against the
shillinq settings endpoint, exposing `hasOpenRegisters` / `isAdmin`
flags derived from the response.

#### Scenario: Shell fetches objects for a registered type

@e2e exclude Pinia store unit-test territory: verifies JS store logic (HTTP interception), not DOM rendering — covered by Vitest unit tests

- **GIVEN** the object store is configured and a type is registered with
  its register + schema
- **WHEN** the shell calls `fetchObjects(type)`
- **THEN** the store MUST request the OpenRegister object API with the
  mapped register/schema and the request token, and store the returned
  results under that type.

#### Scenario: Shell fetches an unregistered type

@e2e exclude Pinia store unit-test territory: verifies warning emission + no-op fetch logic, not DOM rendering — covered by Vitest unit tests

- **GIVEN** the object store is configured
- **WHEN** the shell calls `fetchObjects` with a type that was never
  registered
- **THEN** the store MUST emit a warning and return an empty list without
  performing a request.

### Requirement: REQ-Admin-006 The published manifest SHALL declare licence and supported Nextcloud versions truthfully

The published `appinfo/info.xml` manifest SHALL declare a `<licence>` value and a `<nextcloud min-version>` floor consistent with the repository's other licence declarations and with the Nextcloud versions the app is actually tested against. `appinfo/info.xml` is the machine-readable manifest the Nextcloud app store and tooling consume.

The `<licence>` element SHALL denote **EUPL-1.2** (the `eupl` app-store token),
matching the `LICENSE` file, `composer.json` `license`, `publiccode.yml`
`license`, `openspec/app-config.json` `license`, and the `en`/`nl` description
text. It SHALL NOT declare `agpl` while every other declaration says EUPL-1.2.

The `<nextcloud min-version>` SHALL be the lowest Nextcloud major the app is
tested against in CI (`nextcloud-test-refs` / `cicd.nextcloudRefs`), currently
`31`. It SHALL NOT claim support for Nextcloud majors (28, 29, 30) that CI never
exercises. `max-version` is unchanged (`34`).

#### Scenario: Licence element agrees with every other licence declaration

- **WHEN** the `<licence>` value in `appinfo/info.xml` is compared with the
  `LICENSE` file, `composer.json`, `publiccode.yml`, `app-config.json`, and the
  info.xml description text
- **THEN** all six denote EUPL-1.2 (the info.xml `<licence>` is `eupl`, not
  `agpl`)
- @e2e exclude static manifest metadata, not browser-observable — verified by inspection of appinfo/info.xml

#### Scenario: Declared minimum Nextcloud version matches the tested floor

- **WHEN** `<nextcloud min-version>` in `appinfo/info.xml` is compared with the
  CI `nextcloud-test-refs` and `openspec/app-config.json` `cicd.nextcloudRefs`
- **THEN** `min-version` is `31` — the lowest Nextcloud major CI actually tests —
  and no version below the tested floor is claimed as supported
- @e2e exclude static manifest metadata, not browser-observable — verified by inspection of appinfo/info.xml and CI config

#### Scenario: No behavioural change accompanies the manifest correction

- **WHEN** the app is installed on a Nextcloud instance within the tested range
  (31–34) after the manifest correction
- **THEN** the app installs, enables, and runs exactly as before — the change is
  metadata-only, with no schema, route, service, or UI difference
- @e2e exclude install-time metadata behaviour, covered by CI install on stable31/32/33

### Requirement: A required field can be switched off (REQ-RFS-001)

A `FieldRequirement` SHALL carry an `enabled` field, true by default. A save
MUST NOT be checked against a requirement with `enabled` false, and a
requirement without the field SHALL count as switched on. The Required fields
tab of the admin settings SHALL list the active requirements of the
administrator's administrations, each titled by its field and record type,
with a switch that writes `enabled` at once.

#### Scenario: The cost centre check is switched off

- GIVEN cost centre required on supplier invoices in Gemeente Voorbeeld
- WHEN an administrator switches "Cost Center on Supplier invoice" off on the Required fields tab
- THEN a bookkeeper's supplier invoice without a cost centre is saved
- AND the requirement and its reason are kept

@e2e exclude the save check is backend behaviour, covered by FieldRequirementListenerTest::testASwitchedOffRequirementIsNotChecked

#### Scenario: The tab lists the requirements with their switch

- GIVEN two active requirements in Gemeente Voorbeeld, one switched off, and one retired requirement
- WHEN an administrator opens the Required fields tab
- THEN two rows are listed, the first switched on and the second off

@e2e exclude list contents are covered by FieldRequirementListenerTest::testTheListHoldsActiveRequirementsSwitchedOnAndOff and FieldRequirementControllerTest; the widget wiring by tests/vitest/adminSettingsTabs.spec.js

### Requirement: An administrator chooses which own record types show (REQ-CRT-001)

The admin settings SHALL list the schemas in the shillinq register that the
app did not ship, and SHALL let an administrator switch each one on or off
for display in shillinq.

#### Scenario: An administrator shows a parking space register

- GIVEN an administrator who added a schema "Parkeerplaats" to the shillinq register in Open Register
- WHEN they open the shillinq admin settings
- THEN "Parkeerplaats" is listed as an own record type with a switch
- AND shipped schemas such as "Invoice" are not listed

### Requirement: Shown record types have list and detail pages (REQ-CRT-002)

For every shown record type the app SHALL offer a card on the own records
page, a list page of its records and a detail page per record.

#### Scenario: A user adds a parking space

- GIVEN "Parkeerplaats" is shown
- WHEN a user opens "Eigen gegevens" and chooses the Parkeerplaats card
- THEN the list of parking spaces opens
- AND the user can add a record with nummer and huurder and open its detail page

### Requirement: Only shown record types can be opened (REQ-CRT-003)

The generic pages and the endpoints SHALL refuse a schema that is not on
the shown list, and only an administrator SHALL change the list.

#### Scenario: A typed URL for a shipped schema

- GIVEN a user who types the URL of the own records list with schema "Invoice"
- WHEN the page loads
- THEN it shows an empty state saying the record type is not available

#### Scenario: A non-admin tries to change the list

- GIVEN a bookkeeper without admin rights
- WHEN they send a change to the shown record types
- THEN the request is refused with 403

### Requirement: An administrator marks fields as required (REQ-PRF-001)

Shillinq SHALL provide a required fields settings page listing, per schema,
the fields its forms show, with shipped required fields locked and the others
toggleable with a reason, stored as `FieldRequirement` records of the
administration.

#### Scenario: Cost centre becomes required on purchase invoices

- GIVEN an administrator of Gemeente Voorbeeld on the required fields page
- WHEN they choose schema SupplierInvoice, switch on cost centre with reason "Elke inkoopfactuur wordt op een kostenplaats verantwoord" and save
- THEN cost centre is listed as required for Gemeente Voorbeeld only

### Requirement: A save missing a required field is refused (REQ-PRF-002)

Creating or updating an object of that schema in that administration
without the required field MUST be refused, naming the missing fields and
their reasons. Writes by shillinq's own services SHALL NOT be refused by
this check.

#### Scenario: A bookkeeper saves an invoice without a cost centre

- GIVEN cost centre required on supplier invoices in Gemeente Voorbeeld
- WHEN a bookkeeper saves a supplier invoice without a cost centre on the supplier invoice form
- THEN the save is refused and the form shows that cost centre is required, with the reason

#### Scenario: Another administration is not affected

- GIVEN the same requirement exists only for Gemeente Voorbeeld
- WHEN a bookkeeper of Adviesbureau Van Dijk saves a supplier invoice without a cost centre
- THEN it is saved

### Requirement: The admin page is one shell with tabs

The shillinq admin page MUST be one `CnAdminSettingsShell` with the board look and an underline tab strip: General (with the version card), Required fields, Own records, Connections, Appointments, Exchange rates and Corporate tax. Only the open tab MUST be mounted, and the open tab MUST be the address fragment (`#<id>`). Shillinq MUST NOT have a settings page inside the app (ADR-079): the days before a tax deadline on which a reminder goes out MUST be set on the Corporate tax tab, stored as an app setting, and used by the reminder run; empty MUST mean 7 and 1 days before.

#### Scenario: A fragment opens its tab
@e2e tests/e2e/bookkeeping-vpb-quarterly-report.spec.ts
- GIVEN an administrator
- WHEN they open /settings/admin/shillinq#vpb
- THEN the Corporate tax tab MUST be open with the Deadline reminders section
- AND the sections of the other tabs MUST NOT be mounted

#### Scenario: The reminder days take effect
@e2e exclude The reminder run is a background job; asserted in tests/Unit/Service/TaxNotificationServiceTest.php and SettingsServiceTest.php.
- GIVEN an administrator saves "14, 3" as the reminder days
- WHEN the reminder run sees a deadline 14 days away
- THEN a reminder MUST go out, and none MUST go out 7 days before

#### Scenario: Days that are not days are refused
@e2e exclude Asserted in tests/Unit/Service/SettingsServiceTest.php and ReminderDaysTest.php.
- GIVEN the reminder days "7,next week"
- WHEN an administrator saves them
- THEN the save MUST be refused and nothing MUST be stored
