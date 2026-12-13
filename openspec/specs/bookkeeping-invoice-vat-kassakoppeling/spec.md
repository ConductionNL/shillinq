---
status: partial
---

# Spec: bookkeeping-invoice-vat-kassakoppeling

**Status:** partial (registers, aggregation and pages built; the issue-time producer is not)
**Scope:** shillinq
**Tier:** T3 (operational + NL regulatory)
**Depends on:** `bookkeeping-general-ledger` (T1), `bookkeeping-vat-btw-filing` (T3)
**OpenSpec changes**:
- [bookings-nl-btw-invoice](../../changes/archive/2026-06-14-bookings-nl-btw-invoice/) _(archived 2026-06-14)_

## Purpose

Per-line VAT evidence for issued invoices (kassakoppeling): an append-only
`VATAuditRecord` register, the per-administration VAT GL account mapping,
administration-specific exceptions to the service-category / VAT-rate
matrix, and the VAT-by-period pages bookkeepers use to cross-check invoice
VAT before filing. Written from the code on main (224b76b); the schemas
live in `lib/Settings/shillinq_register.json`.

Not built (so not specified here): the per-line `vatRate` / `vatAmount` /
`serviceCategory` fields on `ARInvoice` lines (archived REQ-VAT-001), the
issue-time VAT bucket GL posting (REQ-VAT-003), the producer that writes a
`VATAuditRecord` per line and lifecycle event (REQ-VAT-004) with its
settlement-period binding (REQ-VAT-005), a shared banker's-rounding helper
(REQ-VAT-007), and wiring `OCA\Shillinq\Lifecycle\VatPreconditionGuard`
(REQ-VAT-002, REQ-VAT-008) into `ARInvoice.issue`: the guard class exists
but no lifecycle references it.

## Requirements

### Requirement: ServiceCategoryOverride exception register (REQ-VAT-002bis)

The register MUST declare a `ServiceCategoryOverride` schema with the
required fields `administrationId`, `serviceCategory` (`product`,
`service`, `exempt`), `vatRate` (21, 9, 6, 0), `reason`, `createdAt` and
`createdBy`. Only `shillinq_admin` and `shillinq_controller` MAY create an
override; no role is granted update or delete, so overrides are
append-only. Its audit trail MUST be enabled.

The default matrix the overrides extend is: `product` permits 0, 6 and 21;
`service` permits 0, 9 and 21; `exempt` permits only 0
(`VatPreconditionGuard::PERMITTED_RATES`).

#### Scenario: An override records who allowed which rate and why

- GIVEN administration `adm-1` and controller `accountant1`
- WHEN `accountant1` creates an override for `service` at 21% with reason "Special consulting agreement per contract X-2026"
- THEN the override is stored with `createdBy: accountant1` and its `createdAt`
- AND a bookkeeper can read it but cannot change or delete it

### Requirement: VATGLAccounts per-administration configuration (REQ-VAT-006)

The register MUST declare a `VATGLAccounts` schema with the required
fields `administrationId`, `vat21Account`, `vat9Account`, `vat6Account`,
`vat0Account`, `createdAt` and `updatedAt`: the GL accounts the VAT
payable of each rate bucket is booked to. `shillinq_admin` and
`shillinq_controller` MAY create and update it; bookkeepers and auditors
read it.

#### Scenario: A controller maps the VAT buckets

- GIVEN administration `adm-2`
- WHEN the controller saves `vat21Account: 2020`, `vat9Account: 2021`, `vat6Account: 2022`, `vat0Account: 2023`
- THEN one `VATGLAccounts` record for `adm-2` holds the four accounts

### Requirement: VAT-by-period aggregation for compliance reporting (REQ-VAT-009)

`VATAuditRecord` MUST declare its fields (`invoiceNumber`, `invoiceDate`,
`lineSequence`, `lineDescription`, `lineAmount`, `vatRate`, `vatAmount`,
`serviceCategory`, `lifecycleEvent` of `issued`, `paid`, `written_off` or
`reversed`, `eventDate`, `paymentDate`, `settlementPeriod`, `overrideId`,
`administrationId`), grant only create (bookkeeper, controller) and read
(also auditor), keep its audit trail, and declare the `vatByPeriod`
aggregation (`x-openregister-aggregations`) grouped by
`(administrationId, settlementPeriod)` and filtered to
`lifecycleEvent: issued`, computing `totalNetAmount`, `totalVAT21`,
`totalVAT9`, `totalVAT6`, `totalVAT0`, `totalGrossAmount` (net plus the
four VAT totals), `invoiceCount` (distinct invoice numbers) and
`recordCount`.

#### Scenario: May 2026 VAT totals

- GIVEN three `issued` records in settlement period `2026-05` of `adm-1`: 100.00 at 21% (21.00 VAT), 200.00 at 9% (18.00 VAT), 300.00 at 0%
- WHEN `vatByPeriod` is read for `adm-1` and `2026-05`
- THEN `totalNetAmount` is 600.00, `totalVAT21` 21.00, `totalVAT9` 18.00, `totalGrossAmount` 639.00, `invoiceCount` 3 and `recordCount` 3

#### Scenario: A reversal does not double-count

- GIVEN an `issued` record and a later `reversed` record for the same line
- WHEN `vatByPeriod` is read
- THEN only the `issued` record counts

### Requirement: Manifest entries for VAT by Period and VAT Reconciliation (REQ-VAT-010)

`src/manifest.json` MUST declare the menu entry "VAT by Period" under the
tax menu next to "BTW returns", the index page `VATByPeriod` on
`VATAuditRecord` (period totals from `vatByPeriod`, rows linking to the
detail) and the detail page `VATReconciliation` (contributing VAT audit
records, the four `VATGLAccounts` balances and a ready-for-filing
checklist), with `VATByPeriod` as its index route.

#### Scenario: From the period list to its reconciliation

- GIVEN VAT audit records for May and June 2026
- WHEN the bookkeeper opens VAT by Period and clicks the May row
- THEN the VAT Reconciliation page for May opens
