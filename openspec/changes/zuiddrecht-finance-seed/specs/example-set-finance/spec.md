## ADDED Requirements

### Requirement: The Zuiddrecht set seeds current receivables for the finance dashboard

The Zuiddrecht example set SHALL seed debtors and sales invoices in the default administration ADM-001, so the finance dashboard shows receivables. Every sales invoice's invoice date and due date MUST be relative to the install day (`{{date:N}}`). Each invoice MUST bill one of the set's own debtors, and its gross amount MUST equal its net amount plus VAT.

#### Scenario: Receivables read as current

- **GIVEN** the Zuiddrecht example set installed on any day
- **WHEN** Pieter opens the shillinq dashboard
- **THEN** the open receivables come from three debtors, with three invoices open, one overdue and one paid, all dated around that day

@e2e exclude example-set data with no screen of its own yet; proven by tests/Unit/Settings/ExampleSetFinanceRecordsTest.php::testTheDashboardInvoicesAreCurrentAndBillTheSetsDebtors (phpunit). The dashboard screenshot follows with the ledger slice.
