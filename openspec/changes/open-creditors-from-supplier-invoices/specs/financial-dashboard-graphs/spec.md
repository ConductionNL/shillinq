## MODIFIED Requirements

### Requirement: Financial KPI strip

The open crediteuren metric SHALL count open `APTransaction` objects and the approved, unpaid `SupplierInvoice` objects, each invoice with its amount including VAT in euros.

#### Scenario: An approved supplier invoice counts under Open creditors

- **GIVEN** an approved, unpaid SupplierInvoice in an administration the user is a member of
- **WHEN** the dashboard's financial summary loads
- **THEN** Open creditors counts it, with its amount including VAT

@e2e exclude a figure computed by the summary service, no screen of its own; covered by phpunit FinancialSeriesCalculatorTest::testOpenSupplierInvoiceRowsCountApprovedInvoicesInEurosIncludingVat and ::testComputeKpisCountsApprovedSupplierInvoicesAsOpenCreditors

#### Scenario: Paid and unapproved invoices do not count

- **GIVEN** supplier invoices in the states `received`, `matching`, `rejected` and `paid`
- **WHEN** the dashboard's financial summary loads
- **THEN** none of them counts under Open creditors

@e2e exclude a figure computed by the summary service, no screen of its own; covered by phpunit FinancialSeriesCalculatorTest::testOpenSupplierInvoiceRowsCountApprovedInvoicesInEurosIncludingVat (paid, matching and rejected invoices add no row)

#### Scenario: The Zuiddrecht example set shows its open invoice

- **GIVEN** the Zuiddrecht example set installed
- **WHEN** Pieter opens the dashboard
- **THEN** Open creditors shows De Linde's invoice DL-2026-0412 instead of €0

@e2e exclude the Zuiddrecht example set is not in this repository; the same figure is covered by phpunit FinancialSeriesCalculatorTest::testComputeKpisCountsApprovedSupplierInvoicesAsOpenCreditors, and the check as Pieter stays open in tasks.md
