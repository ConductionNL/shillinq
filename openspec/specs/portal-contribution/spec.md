---
capability: portal-contribution
status: in-progress
built_by: openspec/changes/portal-contribution
---

# portal-contribution Specification

**Status**: in-progress
**Scope**: shillinq
**OpenSpec changes**:
- [portal-contribution](../../changes/portal-contribution/) _(active)_ — Wave-1 ADR-046 provider class (customer + supplier audiences) + unit tests (kind: code)
- [customer-invoice-portal-wave2](../../changes/archive/2026-07-14-customer-invoice-portal-wave2/) _(done)_ — Wave-2: lifts the customer-side ARInvoice/PaymentRequest exclusion (REQ-SPC-020…022); debtors see + pay their own AR invoices, UUID-scoped by the CustomerMaster object UUID (kind: code)
- [portal-employer-invoices](../../changes/archive/2026-11-29-portal-employer-invoices/) _(done)_: the `employer` audience; an employer sees and pays the invoices of the company its eHerkenning session signs in for, scoped by KvK number (REQ-SPC-023) (kind: code)

## Purpose

Shillinq contributes customer and supplier sections to portaliq, the shared
external portal for people without Nextcloud accounts (hydra ADR-046 +
2026-07-06 amendment, contribution contract v2). The contribution is one
plain, dependency-free provider class
(`OCA\Shillinq\Portal\PortalContributionProvider`, duck-typed by FQCN — inert
without portaliq) declaring read-only OpenRegister collections scoped by
verified UUID domain references and matched against per-app claims
(`claims.shillinq.customerId` / `claims.shillinq.supplierId`). Wave 1 of the
ADR-046 fleet rollout (tracking: Conduction/shillinq#365).

## Requirements

Detailed requirements (REQ-SPC-001 … REQ-SPC-005) are defined in the active
change's delta spec —
[`openspec/changes/portal-contribution/specs/portal-contribution/spec.md`](../../changes/portal-contribution/specs/portal-contribution/spec.md)
— and are merged here by `openspec sync` when the change is archived. The
verified scoping map, claim-names contract, administrationId tenancy note,
and all exclusions (ARInvoice, PaymentRequest, dunning, goods receipts) live
in the change's
[`design.md`](../../changes/portal-contribution/design.md).

### Requirement: Shillinq contributes to portaliq via one plain duck-typed provider (REQ-SPC-000)

Shillinq MUST expose its entire portal contribution through the single plain
class `OCA\Shillinq\Portal\PortalContributionProvider` — duck-typed by
portaliq, dependency-free, inert without portaliq — declaring read-only,
UUID+claim-scoped collections for the `customer` and `supplier` audiences and
nothing else (no portal UI, routes, or endpoints inside shillinq). Normative
detail: REQ-SPC-001 … REQ-SPC-005 in the active change's delta spec.

#### Scenario: Provider is the only portal surface

- GIVEN the shillinq codebase at this capability's HEAD
- WHEN the portal contribution is inspected
- THEN it consists solely of `lib/Portal/PortalContributionProvider.php` (plus its unit tests) with no portaliq import, no info.xml dependency, and no shillinq-side portal route or UI
- @e2e exclude backend-only contract class; the external portal surface is rendered and e2e-tested in portaliq, not in shillinq — covered by PHPUnit (tests/Unit/Portal/PortalContributionProviderTest.php)

### Requirement: Provider declares the accountant audience (REQ-SPC-010)

The provider MUST declare `accountant` as a third audience, so
`getAudiences()` returns `['customer', 'supplier', 'accountant']`. The v1
`getAudience()` fallback MUST remain `'customer'` (v1 registries serve a single
audience; the primary customer surface is unchanged). Adding the accountant
audience MUST NOT alter the customer or supplier manifests, and the class MUST
stay plain and dependency-free (no imports from portaliq, no `implements`, inert
without portaliq — REQ-SPC-000 is preserved).

#### Scenario: getAudiences includes accountant

- **WHEN** `getAudiences()` is called on a constructed provider
- **THEN** it returns exactly `['customer', 'supplier', 'accountant']`
- **AND** `getAudience()` still returns `'customer'`, which is contained in that list
- @e2e exclude backend-only contract method with no shillinq UI surface — covered by PHPUnit (tests/Unit/Portal/PortalContributionProviderTest.php)

#### Scenario: Adding the audience does not change existing manifests
@e2e exclude covered by tests/Unit/Portal/PortalContributionProviderTest.php::testExistingManifestsAreUnchanged (phpunit: the customer and supplier manifests keep their collections, order and scope claims)

- **WHEN** `getContribution()` is called for the `customer` audience and for the `supplier` audience
- **THEN** both return the same manifests as before this change (same collections, scopeFields, and scopeClaims)
@e2e exclude partly covered by tests/Unit/Portal/PortalContributionProviderTest.php::testExistingManifestsAreUnchanged (phpunit: the five Wave-1 customer collections stay first and in order with scope claim `customerId`, and the supplier keeps `purchaseOrders` and `supplierInvoices`) and ::testCustomerManifestShape (the scope field and claim of each customer collection). The supplier's scope fields are not asserted there.

### Requirement: Accountant subjects receive the read-only administration-review manifest (REQ-SPC-011)

`getContribution(array $subject)` MUST, for `$subject['audience'] === 'accountant'`,
return a declarative manifest labelled `'Shillinq'` whose collections are the
financial-review surfaces an external bookkeeper needs, all register `shillinq`,
all `listable`, all scoped by `scopeField: 'administrationId'` (the row's
tenancy key) against `scopeClaim: 'accountantAdministrationId'` (the UUID of an
administration the accountant is authorised for). The manifest MUST be pure data
(no callbacks, no I/O). Every collection's schema MUST actually declare an
`administrationId` property, so the scope resolves to a real field. The manifest
MUST include at minimum:

- `salesInvoices` — schema `ARInvoice`;
- `purchaseInvoices` — schema `SupplierInvoice` (or `APTransaction`);
- `journalEntries` — schema `JournalEntry`;
- `generalLedger` — schema `GLTransaction`;
- `trialBalance` — schema `TrialBalance`;
- `vatReturns` — schema `VatReturn`.

`FinancialStatement` is left out until it declares an `administrationId` property, because a collection without that scope would break the rule below.

It MUST NOT include any collection that lacks an `administrationId` scope field
(no cross-administration leakage), and MUST NOT include a customer- or supplier-
scoped collection whose only scope is `customerReference` / `supplierId`.

#### Scenario: Accountant subject receives the administration-scoped manifest
@e2e exclude covered by tests/Unit/Portal/PortalContributionProviderTest.php::testAccountantManifestShape (phpunit)
@e2e exclude covered by tests/Unit/Portal/PortalContributionProviderTest.php::testAccountantManifestIsReadOnlyAndAdministrationScoped (phpunit)

- **WHEN** `getContribution($subject)` is called with `$subject['audience']` `'accountant'`, a `subjectRef` UUID, an organisation, and a trust level
- **THEN** it returns a manifest labelled with its audience's menu group (not `'Shillinq'`) whose collections are `salesInvoices` (`ARInvoice`), `purchaseInvoices` (`SupplierInvoice`), `journalEntries` (`JournalEntry`), `generalLedger` (`GLTransaction`), `trialBalance` (`TrialBalance`), and `vatReturns` (`VatReturn`), in that order and with no `financialStatements` (`FinancialStatement` has no `administrationId`)
- **AND** every collection carries `register` `'shillinq'`, `scopeField` `'administrationId'`, and `scopeClaim` `'accountantAdministrationId'`

#### Scenario: An accountant only sees administrations they are authorised for

- **WHEN** portaliq resolves the accountant manifest for a subject whose `claims.shillinq.accountantAdministrationId` lists administration `A` but not administration `B`
- **THEN** only rows whose `administrationId` equals `A` are returned, and no row belonging to administration `B` is visible
- @e2e exclude scope enforcement is portaliq/OpenRegister claim-matching, not a shillinq UI surface — covered by PHPUnit at the manifest-declaration level (tests/Unit/Portal/PortalContributionProviderTest.php)

### Requirement: The accountant surface is read-only this wave (REQ-SPC-012)

The accountant manifest MUST declare `actions: []` and `notifications: []` — no
write, adjustment, correction-request, or posting capability is contributed in
this ADR-046 Wave. Any accountant collaboration that requires write access
(posting adjustments, requesting corrections) is out of scope and MUST NOT be
introduced through the portaliq read manifest. An unknown audience (anything
other than `customer`, `supplier`, `accountant`) MUST still fail closed
(`getContribution()` returns `null`).

#### Scenario: Accountant manifest exposes no write actions

- **WHEN** the accountant manifest is returned
- **THEN** its `actions` array is empty and its `notifications` array is empty

@e2e exclude covered by tests/Unit/Portal/PortalContributionProviderTest.php::testAccountantManifestIsReadOnlyAndAdministrationScoped (phpunit)

#### Scenario: Unknown audience still fails closed

- **WHEN** `getContribution()` is called with an audience that is not `customer`, `supplier`, or `accountant`
- **THEN** it returns `null` (no manifest, no leakage)

@e2e exclude covered by tests/Unit/Portal/PortalContributionProviderTest.php::testGetContributionReturnsNullForNonMatchingSubjects (phpunit)

### Requirement: Customer subjects can see their own AR invoices (REQ-SPC-020)

For `$subject['audience'] === 'customer'`, `getContribution()` MUST append to
the existing customer manifest a read-only `salesInvoices` collection: register
`shillinq`, schema `ARInvoice`, `scopeField: 'customerId'` (the CustomerMaster
**object UUID** the base schema declares via `format: uuid` / `$ref:
CustomerMaster` / `inversedBy: invoices`), `scopeClaim: 'customerMasterId'`
(bare name → `claims.shillinq.customerMasterId`), `listable: true`. It MUST
carry a `fields` whitelist that projects the row to the customer-safe subset —
including `invoiceNumber`, `lines`, the artefact URIs (`sourceDocumentUri`,
`ublXml`) and the read-only `dunning` summary group — and MUST NOT include the
internal accounting fields `glTransactionId`, `matchedBankLineId`,
`settlementReference`, the `writeOff` group, or `administrationId`. The manifest
MUST stay pure data and the five Wave-1 customer collections MUST be unchanged
and MUST remain first. `actions` and `notifications` MUST stay `[]`.

#### Scenario: The customer manifest surfaces AR invoices, UUID-scoped
@e2e exclude covered by tests/Unit/Portal/PortalContributionProviderTest.php::testCustomerManifestArInvoiceAndPaymentRequestWiring (phpunit: salesInvoices is ARInvoice scoped by customerId and customerMasterId, shows invoiceNumber and dunning, and projects none of glTransactionId, matchedBankLineId, writeOff, administrationId)

- GIVEN a server-derived customer subject
- WHEN `getContribution()` is called
- THEN the manifest's collections end with `salesInvoices` (schema `ARInvoice`, register `shillinq`, scopeField `customerId`, scopeClaim `customerMasterId`, listable)
- AND its `fields` whitelist includes `invoiceNumber`, `lines`, `sourceDocumentUri`, `ublXml`, and `dunning` and excludes `glTransactionId`, `matchedBankLineId`, `writeOff`, `administrationId`
- AND the five Wave-1 collections are unchanged and remain first, with `actions: []` and `notifications: []`
@e2e exclude partly covered by tests/Unit/Portal/PortalContributionProviderTest.php::testCustomerManifestArInvoiceAndPaymentRequestWiring (phpunit: `salesInvoices` is schema `ARInvoice`, scope field `customerId`, scope claim `customerMasterId`, its fields include `invoiceNumber` and `dunning` and none of `glTransactionId`, `matchedBankLineId`, `writeOff`, `administrationId`) and ::testExistingManifestsAreUnchanged (the five Wave-1 collections stay first). The fields `lines`, `sourceDocumentUri` and `ublXml` are not asserted, and `actions` is no longer `[]`: the customer manifest now carries the pay, pay-request, cancel, withdraw, contact and consent actions.

### Requirement: Customer subjects can pay their own invoices, and another debtor's invoice is unreachable (REQ-SPC-021)

The customer manifest MUST append a read-only `paymentRequests` collection:
register `shillinq`, schema `PaymentRequest`, `scopeField: 'invoiceReference'`,
`scopeClaim: 'customerMasterId'`, `listable: true`, and a one-hop reverse `via`
join `{register: 'shillinq', schema: 'ARInvoice', scopeField: 'customerId',
targetField: 'id', match: 'scopeField'}`, so a payment request is visible only
when its linked `ARInvoice` belongs to the subject's CustomerMaster. Its
`fields` MUST include the computed `paymentLink` (pay-now surface). No customer
collection may scope by `administrationId` or by a client-supplied id, and every
customer collection MUST carry a (server-issued) `scopeClaim` — so another
debtor's invoice or payment request is unreachable (IDOR). Scope enforcement is
portaliq's per-row `verifyScope` + reverse-`via` membership; this app only
declares the manifest that feeds it.

#### Scenario: PaymentRequest is reachable only through the invoice's customer scope

- GIVEN a server-derived customer subject
- WHEN `getContribution()` is called
- THEN the manifest contains `paymentRequests` (schema `PaymentRequest`, scopeField `invoiceReference`, scopeClaim `customerMasterId`) whose `via` is exactly `{register: shillinq, schema: ARInvoice, scopeField: customerId, targetField: id, match: scopeField}`
- AND its `fields` include `paymentLink`

@e2e exclude covered by tests/Unit/Portal/PortalContributionProviderTest.php::testCustomerManifestArInvoiceAndPaymentRequestWiring (phpunit)

#### Scenario: No customer collection is scoped by administration or a client id

- WHEN the customer manifest is inspected
- THEN no collection declares `scopeField: 'administrationId'`
- AND every collection declares a non-empty `scopeClaim`
- AND `salesInvoices` scopes by the CustomerMaster object UUID (`customerId` / `customerMasterId`), never the per-administration customer code

@e2e exclude covered by tests/Unit/Portal/PortalContributionProviderTest.php::testCustomerInvoiceIdorBoundary (phpunit)

### Requirement: The Wave-2 AR surface is read-only and dunning is summary-only (REQ-SPC-022)

The Wave-2 additions MUST NOT introduce any write, create, or endpoint action:
`actions` and `notifications` stay `[]`. Dunning MUST be surfaced only as the
read-only `ARInvoice.dunning` summary group projected on `salesInvoices`; the
`DunningRun` / `DunningRecord` / `DunningNotice` schemas MUST NOT be added as
collections (recipient PII, rendered letters, AP-side data). An unknown audience
MUST still fail closed (`getContribution()` returns `null`).

#### Scenario: The AR surface adds no write capability and no dunning-run collection

- WHEN the customer manifest is returned
- THEN `actions` is `[]` and `notifications` is `[]`
- AND no collection has schema `DunningRun`, `DunningRecord`, or `DunningNotice`
- AND `salesInvoices.fields` includes the `dunning` summary group
@e2e exclude partly covered by tests/Unit/Portal/PortalContributionProviderTest.php::testExclusionsAndNoCrossAudienceLeakage (phpunit: no `DunningRun`, `DunningRecord` or `DunningNotice` collection) and ::testCustomerManifestArInvoiceAndPaymentRequestWiring (`salesInvoices.fields` includes `dunning`). The first line of this scenario is out of date: `actions` is no longer `[]` since the customer can pay, cancel and edit, so the spec needs a decision before it can be proven as written.

### Requirement: Provider is a plain, dependency-free class (REQ-SPC-001)

The app MUST ship `OCA\Shillinq\Portal\PortalContributionProvider` as a plain
PHP class: no imports from portaliq, no `implements` clause, no `info.xml`
dependency on portaliq, and no constructor dependencies. Portaliq discovers it
by convention FQCN and duck-types it via `method_exists` (never `instanceof`),
so without portaliq installed the class MUST be inert and MUST NOT change any
app behaviour (ADR-046 amendment A1). It MUST NOT be registered in
`lib/AppInfo/Application.php`.

#### Scenario: Provider constructs standalone

- GIVEN a PHP runtime where portaliq is not installed and no portaliq class is autoloadable
- WHEN `new PortalContributionProvider()` is called
- THEN the class instantiates without error
- AND it declares no `implements` clause, no parent class, and no constructor
- @e2e exclude backend-only contract class with no shillinq UI surface; the portal renders inside portaliq — covered by PHPUnit (tests/Unit/Portal/PortalContributionProviderTest.php)

### Requirement: Provider declares both v2 and v1 audience methods (REQ-SPC-002)

The provider MUST implement `getAudiences(): array` returning
`['customer', 'supplier']` (contract v2, preferred by the registry) AND
`getAudience(): string` returning `'customer'` (v1 fallback — v1 registries
support a single audience and the customer surface is primary), so the
provider works against both registry generations.

#### Scenario: Audience methods agree

- GIVEN a constructed provider
- WHEN `getAudiences()` and `getAudience()` are called
- THEN `getAudiences()` returns exactly `['customer', 'supplier']`
- AND `getAudience()` returns `'customer'`, which is contained in `getAudiences()`
- @e2e exclude backend-only contract methods with no shillinq UI surface — covered by PHPUnit (tests/Unit/Portal/PortalContributionProviderTest.php)

### Requirement: Customer subjects receive the verified read-only customer manifest (REQ-SPC-003)

`getContribution(array $subject): ?array` MUST branch on
`$subject['audience']`. For `'customer'` it MUST return a declarative manifest
labelled `'Shillinq'` with exactly these read-only collections, all register
`shillinq`, all `listable`, all carrying `scopeClaim: 'customerId'` (bare
name → `claims.shillinq.customerId`, the UUID of the customer domain record):

- `invoices` — schema `Invoice`, scopeField `customerReference`;
- `projectInvoices` — schema `BillableInvoice`, scopeField `customerId`;
- `quotes` — schema `Quote`, scopeField `customerReference`;
- `salesOrders` — schema `SalesOrder`, scopeField `customerReference`;
- `contracts` — schema `Contract`, scopeField `customerId`;

plus `actions: []` and `notifications: []`. The manifest MUST be pure data —
no callbacks, no I/O — and MUST NOT include any supplier-audience collection,
`ARInvoice`, `PaymentRequest`, or any dunning schema (verified exclusions in
design.md).

#### Scenario: Customer subject receives the customer manifest

- GIVEN a subject array with `audience` `'customer'`, a `subjectRef` UUID, an organisation and a trust level
- WHEN `getContribution($subject)` is called
- THEN it returns a manifest labelled `'Shillinq'` whose collection ids are exactly `invoices`, `projectInvoices`, `quotes`, `salesOrders`, `contracts` with the schema/scopeField pairs above
- AND every collection carries `scopeClaim` `'customerId'` and register `'shillinq'`
- AND `actions` and `notifications` are empty arrays

@e2e exclude partly covered by tests/Unit/Portal/PortalContributionProviderTest.php::testCustomerManifestShape (phpunit: the customer manifest's collection ids, schemas, scope fields and scope claims, register `shillinq`, empty `notifications`). The scenario is out of date: the manifest now has thirteen collections and a label other than `Shillinq`, and its `actions` are not empty.

### Requirement: Supplier subjects receive the verified read-only supplier manifest (REQ-SPC-004)

For `$subject['audience']` `'supplier'`, `getContribution()` MUST return a
manifest labelled `'Shillinq'` with exactly these read-only collections, all
register `shillinq`, all `listable`, all carrying `scopeClaim: 'supplierId'`
(bare name → `claims.shillinq.supplierId`, the UUID of the `Payee` vendor
record):

- `purchaseOrders` — schema `PurchaseOrder`, scopeField `supplierId`;
- `supplierInvoices` — schema `SupplierInvoice`, scopeField `supplierId`;

plus `actions: []` and `notifications: []`. It MUST NOT include
`GoodsReceipt` (no supplier reference exists) or `GoodsReceiptNote` (supplier
linkage only via the `poIds` array — beyond the one-hop scalar `via` join),
nor any customer-audience collection.

#### Scenario: Supplier subject receives the supplier manifest
@e2e exclude covered by tests/Unit/Portal/PortalContributionProviderTest.php::testSupplierManifestShape (phpunit)

- GIVEN a subject array with `audience` `'supplier'`, a `subjectRef` UUID, an organisation and a trust level
- WHEN `getContribution($subject)` is called
- THEN it returns a manifest labelled with its audience's menu group (not `'Shillinq'`) whose collection ids are exactly `purchaseOrders` and `supplierInvoices`, both schema-scoped by `supplierId` with `scopeClaim` `'supplierId'`
- AND `actions` and `notifications` are empty arrays

### Requirement: Unknown audiences are fail-closed (REQ-SPC-005)

`getContribution()` MUST return `null` for any subject whose `audience` is
not exactly `'customer'` or `'supplier'` — including absent, empty, or
unknown values. The provider MUST NOT rely on the registry's own audience
filtering.

#### Scenario: Non-matching subject receives null

- GIVEN subject arrays with `audience` `'client'`, `''`, an unset audience, and an empty subject array
- WHEN `getContribution($subject)` is called for each
- THEN every call returns `null`
- @e2e exclude backend-only filter logic with no shillinq UI surface — covered by PHPUnit (tests/Unit/Portal/PortalContributionProviderTest.php)

### Requirement: Every portal page names its menu group in Dutch
The contribution MUST declare one page per listable collection for every audience, each with a `group`:
"Bestellingen en facturen" (customer), "Schoolbijdragen" (parent), "Opdrachten en facturen" (supplier),
"Administratie" (accountant). The contribution label MUST be that group, not the app name. Every collection,
column and action label MUST be Dutch, and no two pages of one audience MAY share a name.

#### Scenario: A supplier's menu
@e2e exclude covered in part by tests/Unit/Portal/PortalContributionScenariosTest.php::testASupplierMenuGroupsOrdersAndInvoices (phpunit: the supplier manifest holds the Inkooporders and Mijn facturen pages under the one group Opdrachten en facturen). Not asserted: the site drawing the menu
- **GIVEN** a supplier signed in on the site
- **WHEN** the site builds the menu
- **THEN** "Inkooporders" and "Mijn facturen" MUST sit under "Opdrachten en facturen"

#### Scenario: A parent declines a voluntary contribution
- **GIVEN** a parent with a voluntary contribution invoice
- **WHEN** they open "Mijn bijdragen"
- **THEN** the action MUST read "Ik betaal niet", the name the reminder gives

@e2e exclude covered by tests/Unit/Portal/PortalContributionProviderTest.php::testOnlyTheParentManifestCarriesTheDeclineAction (phpunit)

### Requirement: A portal assertion is verified with portaliq's dedicated secret only (REQ-PVS-001)

The app SHALL verify a portal assertion only with portaliq's dedicated `jwt_signing_secret`, read decrypted through `IAppConfig`. It SHALL NOT fall back to the Nextcloud instance `secret` or any other key. When portaliq's secret is empty or shorter than 16 characters, every assertion SHALL be refused.

#### Scenario: Portaliq's secret is missing
@e2e exclude covered by tests/Unit/Portal/PortalAssertionVerifierTest.php::testNoFallbackToTheInstanceSecret (phpunit: an empty or short portaliq secret refuses an assertion signed with the instance secret, and the verifier is built the way the container builds it)
- GIVEN portaliq has no dedicated signing secret
- WHEN a request arrives with an assertion signed with the Nextcloud instance secret
- THEN the app refuses it as if it carried no assertion
@e2e exclude covered by tests/Unit/Portal/PortalAssertionVerifierTest.php::testNoFallbackToTheInstanceSecret (phpunit: with an empty or too short portaliq secret, an assertion signed with the instance secret is not verified).

### Requirement: A customer sees and cancels their own subscriptions in the portal (REQ-SCX-003)

For audience `customer`, the portal contribution SHALL declare a
`subscriptions` collection of the customer's own active and paused recurring
profiles, scoped on the `customerMasterId` claim, and a `cancel-subscription`
action forwarded to shillinq. The action SHALL ask for a reason from the fixed
list without requiring one, and shillinq SHALL end the profile per REQ-SCX-001
with `cancelledBy = customer`. A profile of another customer MUST be
unreachable.

#### Scenario: A member cancels and says why

@e2e exclude covered in part by tests/Unit/Service/SubscriptionCancellationServiceTest.php::testACustomerEndsTheirOwnSubscription (phpunit: the customer's own active profile ends through endFromActive as the app with the chosen reason code and the trimmed note). Not asserted: the portal page's confirmation with its effective date, and the staff view showing the customer as the one who ended it

- GIVEN the portal user of Fysio Linde B.V. with an active Maandabonnement Kracht Basis
- WHEN they open Subscriptions in the portal, choose Cancel subscription and pick Switched provider with a short text
- THEN the portal confirms the cancellation with its effective date
- AND staff see the profile ended by the customer with that reason

#### Scenario: A member cancels without a reason

@e2e exclude covered in part by tests/Unit/Service/SubscriptionCancellationServiceTest.php::testAPausedSubscriptionEndsWithoutAReason (phpunit: a reason outside the fixed list is stored as not-given with no note). Not asserted: the portal's skipped reason question itself

- GIVEN the same portal user
- WHEN they cancel and skip the reason question
- THEN the subscription is cancelled with reason not given

### Requirement: The withdrawal function is offered where a consumer booked online (REQ-SCX-004)

For every appointment a consumer booked through the booking widget that is
still withdrawable, the portal contribution SHALL offer a `withdraw` action
labelled "Withdraw from contract here" (Dutch "Herroep de overeenkomst hier"),
and the booking confirmation mail and the widget's confirmation step SHALL
carry a link signed for that appointment that opens the same action for a
consumer without a portal account. The signed link MUST expire when the
withdrawal period ends and MUST NOT open any other appointment.

#### Scenario: A guest finds the withdrawal button from the confirmation mail
@e2e exclude covered in part by tests/Unit/Service/Booking/WithdrawalLinkServiceTest.php::testAValidLinkOpensItsAppointmentUntilThePeriodEnds (phpunit: a signed link opens its appointment until the withdrawal period ends) and tests/Unit/Controller/PortalWithdrawalControllerTest.php::testAValidLinkWithdraws (phpunit: the link withdraws). Not asserted: the page showing the appointment and the button with its confirmation step

- GIVEN M. Visser booked Knippen en kleuren through the widget of Kapsalon Knip on 2026-09-20 for 2026-10-15
- WHEN she opens the withdrawal link in her confirmation mail on 2026-09-24
- THEN the page shows her appointment and the button Withdraw from contract here, followed by a confirmation step

#### Scenario: A tampered link opens nothing
@e2e exclude covered by tests/Unit/Service/Booking/WithdrawalLinkServiceTest.php::testATamperedLinkOpensNothing (phpunit)

- GIVEN a withdrawal link whose appointment id was changed
- WHEN it is opened
- THEN no appointment is shown and nothing changes

### Requirement: An employer sees and pays the invoices billed to their organisation (REQ-SPC-023)

Shillinq's portal contribution SHALL declare the audience `employer`. For a subject with that audience it SHALL answer a manifest labelled "Facturen" holding only the `salesInvoices` and `paymentRequests` collections, with the customer's fields, and only the `pay` action. Both collections and the action SHALL be scoped by the company the session signs in for (portaliq `scopeClaim: "session.kvk"`): a row is the employer's when the customer it names (`customerId` on an invoice, `debtor.customerMasterId` on a payment request) is a `CustomerMaster` whose `kvkNumber` is the session's KVK number, through a one-hop join on `CustomerMaster`. The pay receiver SHALL accept the `employer` audience and SHALL treat as the owner only the customers registered under the assertion's `kvk` claim; without that claim, or with another company's number, nothing is payable, and a stored portal-account claim does not make an employer the owner (decision 29 Nov 2026, b-shillinq 04:24:23Z option (a)). So that a raised invoice reaches that scope, the contribution raise SHALL accept an optional `kvkNumber` (eight digits) on a recipient's debtor: the debtor resolver SHALL first take the customer with that `kvkNumber` in the administration, before the email lookup, and a customer it creates SHALL carry that `kvkNumber`; a malformed number SHALL be ignored.

#### Scenario: An employer lists and pays an academy invoice
@e2e exclude covered in part by tests/Unit/Portal/PortalContributionProviderTest.php::testTheEmployerManifestListsTheInvoicesAndThePayAction (phpunit: the employer manifest lists the invoices and payment requests with only the pay action) and tests/Unit/Service/Payment/PortalPaymentSessionServiceTest.php::testAnEmployerPaysAnIssuedInvoice (phpunit: an employer signed in for the KVK number gets a checkout). Not asserted: the eHerkenning sign-in and the checkout amount

- GIVEN learniq raised a course booking with the employer's company (KVK `12345678`) as the debtor's customer
- WHEN the employer signs in to the portal with eHerkenning for KVK `12345678` and audience `employer`
- THEN the menu group "Facturen" lists the invoice and its payment request
- AND choosing pay opens a checkout for the invoice's gross

#### Scenario: The raise registers the company by its KVK number

- GIVEN no customer with KVK `12345678` exists in the academy's administration
- WHEN learniq raises a course booking whose debtor names Jansen Installatietechniek, `linda@jansen.nl` and `kvkNumber` `12345678`
- THEN the customer created carries `kvkNumber` `12345678`
- AND a later booking of the same company, made by another contact person, is billed to that same customer

@e2e exclude covered by tests/Unit/Service/ContributionDebtorResolverTest.php::testANewCompanyCarriesItsKvkNumber, ::testACompanyIsFoundByItsKvkNumberBeforeItsEmail (phpunit)

#### Scenario: Nothing else of the customer's surface

- GIVEN a subject with audience `employer`
- WHEN its manifest is built
- THEN it holds no quotes, orders or contracts, no voluntary notice and no decline action

@e2e exclude covered by tests/Unit/Portal/PortalContributionProviderTest.php::testTheEmployerManifestListsTheInvoicesAndThePayAction (phpunit)

#### Scenario: Another company does not pay
@e2e exclude covered in part by tests/Unit/Service/Payment/PortalPaymentSessionServiceTest.php::testAnEmployerPaysOnlyForItsSessionCompany (phpunit: another company's number, no number and a malformed number are refused and nothing is saved). Not asserted: the other company's invoices missing from the list

- GIVEN an employer session for KVK `87654321`, or a session without a KVK number
- WHEN pay is chosen for an invoice of the company with KVK `12345678`
- THEN the payment is refused and nothing is written
- AND the invoices of `12345678` are not listed

### Requirement: A customer reads her latest invoices on the portal's overview (REQ-SPC-024)

The `customer` manifest MUST carry one page with `homeSection: true` and `menu: false` (portaliq's contract: its blocks join the overview another app opens /mijn with). It MUST hold a `salesInvoices` block with `display: rows`, the label "Facturen", at most three rows newest first, titled by its first line's item name (`titleTemplate: '{invoiceLines.0.itemName}'`, the invoice number when it has no lines), `amountField: grossAmount` and `statusField: lifecycleState`, a sub line "factuur {invoiceNumber} · {invoiceDate} · betalen voor {dueDate}" (`subtitleTemplate`) and, for `paid`, `written-off`, `cancelled` and `declined`, "factuur {invoiceNumber} · {invoiceDate}" (`subtitleTemplates`), followed by a cta "Alle facturen" to the salesInvoices page. The salesInvoices collection MUST name each lifecycle state in the customer's words (`issued` "Open", `paid` "Betaald", `overdue` "Te laat", ...). No other audience gets such a page.

#### Scenario: Wilma's Facturen card on Mijn Zuidwaard
@e2e exclude covered in part by tests/Unit/Portal/PortalContributionScenariosTest.php::testTheOverviewCardTitlesAndSubLinesTheInvoices (phpunit: the card shows the first line's item name, the sub line wording, three rows newest first) and tests/Unit/Portal/PortalContributionProviderTest.php::testTheCustomerReadsHerInvoicesOnTheOverview (phpunit: only the customer manifest holds the page). Not asserted: the rendered amounts and dates on Mijn Zuidwaard

- GIVEN Wilma Brands (audience `customer`, claim `customerMasterId` her debtor) with a paid deposit invoice of € 6.560 and an open thermostat invoice of € 185
- WHEN she opens /mijn on Mijn Zuidwaard
- THEN under her project and appointments she reads "Facturen" with VF-2026-0318 "€ 185,00" "Open" and VF-2026-0288 "€ 6.560,00" "Betaald", and "Alle facturen", as board zuidwaard/PtOverview draws it
- AND the open invoice is titled "Thermostaat extra zone slaapkamer, meerwerk bij de warmtepomp Dijkweg 14"
- AND the open invoice's sub line reads "factuur VF-2026-0318 · 29 november · betalen voor 13 december" and the paid one's "factuur VF-2026-0288 · 5 november"
- AND a supplier, accountant, parent or employer manifest holds no such page

### Requirement: The portal pages read in the reader's language

The words of every portal manifest that a visitor reads (page, block, column and action labels, the
page group and the invoice state names) MUST be English catalogue keys translated through
shillinq's own IL10N for the language of the request, which portaliq sets to the portal's language.
A Dutch portal MUST read them in Dutch and an English one in English. Identifiers, field names and
tones MUST NOT be translated.

#### Scenario: Wilma Brands reads her invoices in English
@e2e exclude covered by tests/Unit/Portal/PortalContributionScenariosTest.php::testTheInvoiceCardReadsInEnglish (phpunit)
- GIVEN a portal with locales nl and en
- WHEN the overview is read with `?lang=en`
- THEN the invoice card reads "Invoices" and "All invoices", and an unpaid invoice reads "Unpaid"

#### Scenario: The same card in Dutch
@e2e exclude covered by tests/Unit/Portal/PortalContributionScenariosTest.php::testTheInvoiceCardReadsInDutch (phpunit)
- GIVEN the same portal
- WHEN the overview is read in Dutch
- THEN the card reads "Facturen" and "Alle facturen", and an unpaid invoice reads "Open"

### Requirement: Only an invoice that was sent reaches the portal

The `salesInvoices` collection MUST declare a `filter` on `lifecycleState` that lists only the states of an invoice sent to the customer (issued, overdue, disputed, paid, written-off, cancelled, declined), for every audience that reads it, so a draft invoice or one waiting for approval never shows in the portal, in the list or by id.

#### Scenario: Wilma does not see a draft invoice
@e2e exclude covered by tests/Unit/Portal/PortalContributionScenariosTest.php::testADraftInvoiceIsFilteredOut (phpunit: the filter lists only the sent states for every audience that reads invoices) and tests/Unit/Portal/PortalContributionProviderTest.php::testOnlySentInvoicesReachThePortal (phpunit)
- GIVEN Wilma Brands has her open thermostat invoice and a draft invoice
- WHEN she opens Facturen in Mijn Zuidwaard
- THEN she sees the open invoice and her paid down payment, not the draft

### Requirement: A customer reads how she pays and gets invoices on her details page

Shillinq MUST contribute, for the `customer` audience, a collection `myBilling` on her own `CustomerMaster` (scope field `id`, claim `customerMasterId`, not listable) that projects only `deliveryMethod`, `iban`, `ibanHolder` and `paymentTermDays`, with `detail.fields` naming `deliveryMethod`, `iban` and `paymentTermDays`, and a page `billingOnDetails` with `detailsSection: true`, `menu: false` and `record: {collection: myBilling}` that shows it as a detail card "Payment and invoices": how invoices reach her, the account for refunds in groups of four with the name on the account behind it ("{value} · {ibanHolder}", the bare account when no name is kept), and the payment term as "{value} days · iDEAL or bank transfer".

#### Scenario: Wilma reads Betalen en facturen under Mijn gegevens
@e2e exclude covered in part by tests/Unit/Portal/PortalContributionScenariosTest.php::testShePaysAndGetsInvoicesCardOnHerDetails (phpunit: the page, the non-listable record scoped to her own debtor and the wording of the three lines). Not asserted: the values portaliq renders, and a customer without a debtor reading no card
- GIVEN Wilma Brands' debtor DEB-2017 sends invoices by e-mail, holds IBAN NL98BANK0000123456 in the name of W. Brands and a payment term of 14 days
- WHEN she opens Mijn gegevens in Mijn Zuidwaard
- THEN she reads "Betalen en facturen" with "Facturen ontvang je: in dit portaal en per e-mail, als pdf", "Rekening voor terugbetalingen: NL98 BANK 0000 1234 56 · W. Brands" and "Betaaltermijn: 14 dagen · iDEAL of overmaken", as board zuidwaard/PtAccount
- AND a customer without a shillinq debtor reads no such card

### Requirement: A customer reads how she is reached on her details page

Shillinq MUST contribute, for the `customer` audience, a collection `myContact` on her own `CustomerMaster` (scope field `id`, claim `customerMasterId`, not listable) that projects only `legalName`, `email`, `telephone`, `contactPreference` ("Best reached", how she prefers to be reached in her own words), `address` (format `address`) and `language` (in words), and a page `contactOnDetails` with `detailsSection: true`, `menu: false` and `record: {collection: myContact}` that shows it as a detail card "Contact details".

#### Scenario: Wilma reads her contact details under Mijn gegevens
@e2e exclude covered in part by tests/Unit/Portal/PortalContributionScenariosTest.php::testSheReadsHerContactDetails (phpunit: the page, the six fields and their words). Not asserted: the values portaliq renders
- GIVEN Wilma Brands' debtor DEB-2017 holds her name, e-mail address, 06 1234 5678, "overdag per sms, na 18.00 uur bellen", Dijkweg 14 in Zuiddrecht and language nl
- WHEN she opens Mijn gegevens in Mijn Zuidwaard
- THEN she reads "Contactgegevens" with Naam, E-mailadres, Telefoon, "Liefst bereikbaar: overdag per sms, na 18.00 uur bellen", "Adres: Dijkweg 14, 2999 DA Zuiddrecht" and "Taal: Nederlands", as board zuidwaard/PtAccount

### Requirement: A customer changes how she is reached on her details page

`myContact` MUST declare one row action, `contactEdit`: a `type: update` action on her own `CustomerMaster` (scope field `id`, claim `customerMasterId`, `minTrust: low`) whose `fields` are only `telephone` and `contactPreference`, with no `set`, so portaliq shows it as "Wijzigen" in the head of the Contact card and asks the two values. Name, e-mail address, address and language MUST NOT be in its fields: the e-mail address is where her portal sign-in link goes, which only staff or a substantial session may change (portaliq security review H2).

#### Scenario: Wilma changes when she is best reached
@e2e exclude covered in part by tests/Unit/Portal/PortalContributionScenariosTest.php::testSheChangesOnlyHowSheIsReached and tests/Unit/Portal/PortalContributionProviderTest.php::testCustomerChangesHowSheIsReached (phpunit: the update action writes only the phone number and the preference on her own debtor). Not asserted: the saved text showing on the Contact card
- GIVEN Wilma Brands' debtor DEB-2017 holds "overdag per sms, na 18.00 uur bellen"
- WHEN she presses "Wijzigen" beside Contactgegevens on Mijn gegevens, writes "liefst na 17.00 uur bellen" and saves
- THEN her debtor holds the new text, Contactgegevens reads it, and her e-mail address is unchanged

### Requirement: A customer reads since when she is a customer and her customer number

`CustomerMaster` MUST carry `customerNumber` (the number the customer quotes, not the debtor number `customerId`) and `customerSince` (a date). Shillinq MUST contribute, for the `customer` audience, a collection `myCustomerLine` on her own `CustomerMaster` (scope field `id`, claim `customerMasterId`, not listable) that projects only `customerSince` and `customerNumber`, and a page `customerLineOnDetails` with `detailsSection: true`, `detailsLead: true`, `menu: false` and `record: {collection: myCustomerLine}` whose one text block reads "Customer since {customerSince} · customer number {customerNumber}" with `customerSince` written as month and year (portaliq's `months`). A debtor without either field reads no line.

#### Scenario: Wilma reads the line under Mijn gegevens
@e2e exclude covered in part by tests/Unit/Portal/PortalContributionScenariosTest.php::testSheReadsSinceWhenAndHerCustomerNumber (phpunit: the lead text block with its month and year). Not asserted: the rendered line
- GIVEN Wilma Brands' debtor DEB-2017 holds customer number K-2024-0388 and customer since 12 June 2024
- WHEN she opens Mijn gegevens in Mijn Zuidwaard
- THEN she reads "Klant sinds juni 2024 · klantnummer K-2024-0388" right under the heading, as board zuidwaard/PtAccount

### Requirement: A customer switches her consents on her details page

Shillinq MUST contribute, for the `customer` audience, a collection `myConsents` on her own `CustomerConsent` objects (scope field `customerId`, claim `customerMasterId`, not listable) projecting `title`, `description`, `kind` and `state`, a page `consentsOnDetails` with `detailsSection: true` and `menu: false` that shows them as rows with the state as a pill, and two `type: update` row actions, `consentOn` and `consentOff`, that write only `state`, take its value from the server (`set`) and are offered only on a consent in the other state (`rowWhen` `off` resp. `on`). A signed mandate (state `signed`) offers no switch.

#### Scenario: Wilma turns on the photo of her installation
@e2e exclude covered in part by tests/Unit/Portal/PortalContributionProviderTest.php::testCustomerSwitchesHerConsents (phpunit: the two update actions write only the state and are offered only in the other state, a signed mandate has no switch). Not asserted: the stored change on her CustomerConsent and the rendered pills
- GIVEN Wilma Brands has the signed ISDE mandate, looking along with her heat pump switched on and the photo of her installation on the website switched off
- WHEN she opens Mijn gegevens in Mijn Zuidwaard
- THEN she reads "Machtigingen en toestemmingen" with the three, "Getekend"/"Ondertekend" on the mandate without a button, "Aan" with "Uitzetten" on looking along and "Uit" with "Aanzetten" on the photo, as board zuidwaard/PtAccount
- AND after "Aanzetten" the photo row reads "Aan" with "Uitzetten", and the change is stored on her CustomerConsent
- AND another customer's consent cannot be switched (the update re-checks the scope)

### Requirement: A customer opens the papers of her invoice on the portal

Shillinq MUST declare on its `salesInvoices` collection a `documents` provider `invoiceDocuments` with the label "Documents", and its page `salesInvoices` MUST carry a `documents` block on that collection after its detail block, so portaliq lists the papers of the invoice the detail shows. The provider MUST answer, for one invoice portaliq proved to be the customer's, only the files on that invoice that OpenRegister holds a share for (what publishing a file creates), each titled by its file name without the extension, dated by its last change, with its type and size; an internal file in the same folder MUST NOT be listed. Without OpenRegister, or when the read fails, it MUST answer nothing.

#### Scenario: Wilma opens the proof of payment of her down payment
@e2e exclude covered in part by tests/Unit/Portal/PortalContributionScenariosTest.php::testTheInvoicePageListsItsDocuments (phpunit: the documents provider and the blocks on the invoice page, the proof only on a paid invoice). Not asserted: the shared pdfs the provider lists and the download
- GIVEN the zuidwaard example set filed "Factuur VF-2026-0288" and "Betaalbewijs aanbetaling VF-2026-0288" as shared pdfs on Wilma Brands' paid down payment, and "Factuur VF-2026-0318" on her open thermostat invoice
- WHEN she opens the down payment on Facturen in Mijn Zuidwaard
- THEN she reads "Documenten" under the invoice with both papers, each with its day, "PDF" and its size, as board zuidwaard/PtInvoices's "Factuur als pdf" and "Betaalbewijzen"
- AND choosing one downloads that pdf
- AND the thermostat invoice lists only its own invoice pdf

### Requirement: A subscription states what the customer contracted

A RecurringInvoiceProfile MAY state the seats (`contractedSeats`) and the
storage in bytes (`contractedStorageBytes`) the customer contracted, and the
portal `subscriptions` collection SHALL expose both, so the portal can measure
an environment's users and storage in use against them.

#### Scenario: The portal reads the contracted seats and storage
@e2e exclude covered in part by tests/Unit/Portal/PortalContributionScenariosTest.php::testTheSubscriptionsCarryTheContractedSeatsAndStorage (phpunit: the subscriptions collection projects both fields). Not asserted: the values 420 and 2000000000000 on a row

- GIVEN Gemeente Noorderwaard's active subscription of 420 licences and 2 TB
- WHEN the portal reads the customer's subscriptions
- THEN each row carries contractedSeats 420 and contractedStorageBytes 2000000000000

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

### Requirement: A client reads the invoices billed to its organisation

Shillinq SHALL contribute to the portal audience `client` the collections `salesInvoices` and
`paymentRequests`, and no action. Each collection SHALL be scoped by the claim `pipelinq.clientId`
through a one-hop join on CustomerMaster: a row SHALL be shown only when its customer
(`customerId`, or `debtor.customerMasterId` for a payment request) is a customer whose
`externalReference` equals the claim. An account without the claim, or a client without such a
customer, SHALL read no rows.

#### Scenario: Fatima sees what Gemeente Zuiddrecht owes

- **GIVEN** Fatima's client account is linked to the pipelinq client Gemeente Zuiddrecht
- **AND** the shillinq customer of Gemeente Zuiddrecht carries that client's id in `externalReference`
- **AND** that customer has one issued invoice of 4840 ex VAT and paid older ones
- **WHEN** Fatima opens Mijn Conduction
- **THEN** the portal reads those invoices and its Facturen figure shows "€ 4.840"

@e2e exclude contribution manifest and scoping are server-side, covered by PHPUnit PortalContributionProviderTest::testTheClientManifestListsTheLinkedClientsInvoicesReadOnly; the rendered figure is portaliq's (tests/mijn-figures.spec.mjs)

#### Scenario: Another client's invoices stay out

- **GIVEN** Bram's client account is linked to Veldhuis Engineering
- **WHEN** Bram opens Mijn Conduction
- **THEN** no invoice of Gemeente Zuiddrecht is read for him

@e2e exclude scoping is enforced by portaliq's join on the declared via, covered by PHPUnit on the declared scope

### Requirement: A client reads its own strip cards

Shillinq SHALL contribute to the portal audience `client` the collection `myStripCards` on `RetainerPool`, filtered to `poolKind` prepaid. It SHALL be scoped by `clientId` through a one-hop join on CustomerMaster: `clientId` matches the `customerId` of the customer whose `externalReference` equals the claim `pipelinq.clientId`. It SHALL NOT be listable. An account without the claim, or a client without such a customer, SHALL read no row. No other audience SHALL read it.

#### Scenario: Remco sees Conduction's strip card

- **GIVEN** Remco's client account is linked to the pipelinq client Conduction intern
- **AND** the shillinq customer of Conduction intern carries that client's id in `externalReference` and the Tempo customer key in `customerId`
- **AND** a prepaid pool with that `clientId` has 40 hours bought and 12 left
- **WHEN** the portal reads `myStripCards` for Remco
- **THEN** it reads that pool with `purchasedHours` 40 and `remainingHours` 12 (the pool's purchased hours minus its materialized drawdowns, prepaid-hour-bundles REQ-RETN-014; the import's `openingBalanceHours` snapshot never moves and is not what the card shows)

@e2e exclude contribution manifest and scoping are server-side, covered by PHPUnit PortalContributionProviderTest::testTheClientManifestReadsItsOwnStripCards; the rendered card is portaliq's

#### Scenario: Another client's cards stay out

- **GIVEN** Bram's client account is linked to Veldhuis Engineering
- **WHEN** the portal reads `myStripCards` for Bram
- **THEN** it reads only pools of Veldhuis Engineering's customer, or none

@e2e exclude scoping is enforced by portaliq on the declared scopeField, scopeClaim and via join, covered by PHPUnit on the declared scope
