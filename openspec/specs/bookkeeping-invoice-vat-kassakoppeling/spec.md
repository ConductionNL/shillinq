---
status: partial
---

# Spec: bookkeeping-invoice-vat-kassakoppeling

## Purpose

Per-line VAT audit records for issued invoices (kassakoppeling), the per-administration
exceptions to the service-category / VAT-rate matrix, the mapping from VAT rate to the
GL liability account, and the VAT-by-period pages bookkeepers use to cross-check a period
before filing. Synced from the archived change `2026-06-14-bookings-nl-btw-invoice`; only
what the register, the manifest and the code carry today is written here. Requirements of
that change that are not built (the issue precondition wired into the ARInvoice
lifecycle, the VAT accrual GL posting at issue, the settlement-period binding, banker's rounding at issue, the installer seed of the default
GL accounts, and any producer of `VATAuditRecord` rows) are left out.

## Requirements

### Requirement: An invoice line carries its service category (REQ-VAT-001)

`InvoiceLine` SHALL carry `serviceCategory`, one of `product`, `service` and `exempt`,
defaulting to `product`. It decides which VAT rates the line may carry under the default
matrix of REQ-VAT-002bis.

#### Scenario: A line without a category is a product line
@e2e exclude covered by tests/Unit/Scenario/BookkeepingInvoiceVatKassakoppelingScenariosTest.php::testALineWithoutACategoryIsAProductLine (phpunit)


- GIVEN an invoice line created without `serviceCategory`
- WHEN it is read
- THEN its `serviceCategory` is `product`

### Requirement: ServiceCategoryOverride exception register (REQ-VAT-002bis)

The register SHALL declare a `ServiceCategoryOverride` schema for per-administration
exceptions to the default matrix (product: 0, 9, 21; service: 0, 9, 21; exempt: 0; the
Dutch rates: 21% general, 9% reduced since 1 January 2019, 0%). Its
required fields are `administrationId`, `serviceCategory` (`product`, `service`,
`exempt`), `vatRate` (21, 9, 6, 0), `reason`, `createdAt` (date-time) and `createdBy`.
Only `shillinq_admin` and `shillinq_controller` MAY create an override; admins, auditors,
bookkeepers and controllers MAY read them; no role is granted update or delete. Every
creation is audit-trailed.

#### Scenario: A controller records an exception with its reason
@e2e exclude covered by tests/Unit/Scenario/BookkeepingInvoiceVatKassakoppelingScenariosTest.php::testAControllerRecordsAnExceptionWithItsReason (phpunit)


- GIVEN administration `adm-1` and a user with the `shillinq_controller` role
- WHEN the user creates an override with `serviceCategory` `service`, `vatRate` 21 and reason `Special consulting agreement per contract X-2026`
- THEN the override is stored with `createdBy` and `createdAt`
- AND a bookkeeper can read it but cannot create, change or delete it

### Requirement: VATAuditRecord is an append-only per-line record (REQ-VAT-004)

The register SHALL declare a `VATAuditRecord` schema, one record per invoice line per
lifecycle event, with the required fields `invoiceNumber`, `invoiceDate` (date),
`lineSequence`, `lineDescription`, `lineAmount`, `vatRate` (21, 9, 6, 0), `vatAmount`,
`serviceCategory` (`product`, `service`, `exempt`), `lifecycleEvent` (`issued`, `paid`,
`written_off`, `reversed`), `eventDate` (date-time), `settlementPeriod` and
`administrationId`, and the optional `paymentDate` (date) and `overrideId` (uuid, the
`ServiceCategoryOverride` that allowed the line). Bookkeepers and controllers MAY create
records; bookkeepers, controllers and auditors MAY read them; no role is granted update
or delete, so a stored record is never changed. The schema is audit-trailed.

#### Scenario: A stored record cannot be changed
@e2e exclude covered by tests/Unit/Scenario/BookkeepingInvoiceVatKassakoppelingScenariosTest.php::testAStoredRecordCannotBeChanged (phpunit)


- GIVEN a `VATAuditRecord` with `lifecycleEvent` `issued` for line 1 of `INV-C-2026-0001`
- WHEN a bookkeeper tries to update or delete it
- THEN the request is refused and the record stays as it was

### Requirement: VATGLAccounts maps each VAT rate to a GL account (REQ-VAT-006)

The register SHALL declare a `VATGLAccounts` schema, one record per administration, with
the required fields `administrationId`, `vat21Account`, `vat9Account`, `vat6Account`,
`vat0Account`, `createdAt` and `updatedAt`. The four account fields SHALL default to the
RGS accounts `2020`, `2021`, `2022` and `2023`. Admins and controllers MAY create and
update the record; bookkeepers and auditors MAY read it. Every reassignment is
audit-trailed.

#### Scenario: The schema offers the RGS defaults
@e2e exclude covered by tests/Unit/Scenario/SchemaShapeScenariosTest.php::testVatGlAccountsDefaultsToTheRgsAccountsAndBookkeepersOnlyRead (phpunit)

- GIVEN the shillinq register as installed
- WHEN the `VATGLAccounts` schema is read
- THEN `vat21Account` defaults to `2020`, `vat9Account` to `2021`, `vat6Account` to `2022` and `vat0Account` to `2023`
- AND a bookkeeper can read a mapping but cannot create or change one

### Requirement: VAT by period is a declarative aggregation (REQ-VAT-009)

`VATAuditRecord` SHALL declare an `x-openregister-aggregations` entry `vatByPeriod`
grouped by `administrationId` and `settlementPeriod`, filtered to `lifecycleEvent`
`issued` (so paid, written-off and reversed records do not count twice), computing
`totalNetAmount` (sum of `lineAmount`), `totalVAT21`, `totalVAT9`, `totalVAT6` and
`totalVAT0` (sum of `vatAmount` per rate), `totalGrossAmount` (net plus the four VAT
totals), `invoiceCount` (distinct `invoiceNumber`) and `recordCount`. No app-local
service computes these totals.

#### Scenario: May 2026 totals
@e2e exclude covered by tests/Unit/Scenario/BookkeepingInvoiceVatKassakoppelingScenariosTest.php::testMay2026Totals (phpunit): evaluates the declared vatByPeriod aggregation over the scenario's records; it does not run the aggregation inside OpenRegister

- GIVEN administration `adm-1` with three `issued` records in `2026-05`: 100.00 at 21% (VAT 21.00), 200.00 at 9% (VAT 18.00) and 300.00 at 0% (VAT 0.00), each on its own invoice
- AND one `paid` record in `2026-05` for the first invoice
- WHEN `vatByPeriod` is read for `adm-1` and `2026-05`
- THEN `totalNetAmount` is 600.00, `totalVAT21` 21.00, `totalVAT9` 18.00, `totalVAT6` 0.00, `totalVAT0` 0.00
- AND `totalGrossAmount` is 639.00, `invoiceCount` 3 and `recordCount` 3

### Requirement: VAT by Period and VAT Reconciliation pages (REQ-VAT-010)

The manifest SHALL carry an index page `VATByPeriod` (route `/belastingen/vat-by-period`,
title "VAT by Period") on `VATAuditRecord`, grouped by settlement period, with the columns
`settlementPeriod`, `totalNetAmount`, `totalVAT21`, `totalVAT9`, `totalVAT6`,
`totalVAT0`, `totalGrossAmount` and `invoiceCount`, whose rows open the detail page
`VATReconciliation` (route `/belastingen/vat-by-period/:settlementPeriod`, title "VAT
Reconciliation", `indexRoute` `VATByPeriod`). The detail page's sidebar SHALL have the
tabs "VAT Audit Records", "GL Account Balances" (from `VATGLAccounts`), "Ready for
Filing" and "Audit Trail". "VAT by Period" SHALL be a menu entry under the Taxes group,
not a top-level item, and a card in the Reports overview (category `tax`).

#### Scenario: A bookkeeper opens one period
@e2e exclude covered by tests/Unit/Scenario/BookkeepingInvoiceVatKassakoppelingScenariosTest.php::testABookkeeperOpensOnePeriod (phpunit): asserts the manifest declares the pages, columns, tabs and menu entry; it does not open the screen

- GIVEN `VATAuditRecord` rows in the settlement periods `2026-05` and `2026-06`
- WHEN the bookkeeper opens Taxes > VAT by Period
- THEN one row per period shows the eight columns
- WHEN they open the `2026-05` row
- THEN the VAT Reconciliation page for `2026-05` opens with the four sidebar tabs
