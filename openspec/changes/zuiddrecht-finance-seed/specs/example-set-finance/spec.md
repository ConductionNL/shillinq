## ADDED Requirements

### Requirement: The Zuiddrecht set seeds current receivables for the finance dashboard

The Zuiddrecht example set SHALL seed debtors and sales invoices in the default administration ADM-001, so the finance dashboard shows receivables. Every sales invoice's invoice date and due date MUST be relative to the install day (`{{date:N}}`). Each invoice MUST bill one of the set's own debtors, and its gross amount MUST equal its net amount plus VAT.

#### Scenario: Receivables read as current

- **GIVEN** the Zuiddrecht example set installed on any day
- **WHEN** Pieter opens the shillinq dashboard
- **THEN** the open receivables come from three debtors, with three invoices open, one overdue and one paid, all dated around that day

@e2e exclude example-set data with no screen of its own yet; proven by tests/Unit/Settings/ExampleSetFinanceRecordsTest.php::testTheDashboardInvoicesAreCurrentAndBillTheSetsDebtors (phpunit). The dashboard screenshot follows with the ledger slice.

### Requirement: The Zuiddrecht set seeds a posted general ledger for the finance dashboard

The Zuiddrecht example set SHALL seed posted general ledger transactions (GLTransaction with GLLine) in ADM-001 for the six full months before the install month, so the dashboard's revenue, result and cash figures and its monthly series show data. Every transaction MUST be dated relative to the install day (`{{date:m-N+D}}`), carry the period of its posting month and balance (debits equal credits). Every line MUST post to an account the shipped RGS MKB chart seeds, covering revenue, expenses and a bank account.

#### Scenario: The ledger figures read as current

- **GIVEN** the Zuiddrecht example set installed on any day
- **WHEN** Pieter opens the shillinq dashboard
- **THEN** revenue, costs and the bank balance show figures for each of the six months before that day's month, and every posting balances

@e2e exclude example-set data with no screen of its own yet; proven by tests/Unit/Settings/ExampleSetFinanceRecordsTest.php::testTheLedgerIsPostedBalancedAndOnTheShippedChart (phpunit). The dashboard screenshot follows in the PR.
