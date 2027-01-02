# Financial statements (delta)

## ADDED Requirements

### Requirement: The cash flow statement is a report template on the engine (REQ-RCF-005)

The cash flow statement MUST be the report template `statement-cash-flow-statement`, shipped by shillinq as a seed object of OpenRegister's `report-templates` schema and rendered by OpenRegister's report engine with the reader's rights. Every ledger line MUST carry the cash flow category of its account (`cashFlowCategory`), stamped when its transaction is posted: the account's category when it is `cash`, `working-capital`, `fixed-assets`, `financing` or `equity`, `depreciation` for a credit on an accumulated depreciation account a fixed asset names, and `unclassified` otherwise. The template's sections select on that field.

#### Scenario: A line carries its account's cash flow category

- **GIVEN** a posted transaction with lines on a working capital account, an account without a category and an accumulated depreciation account a fixed asset names (credit side)
- **WHEN** the lines are stamped
- **THEN** they carry `working-capital`, `unclassified` and `depreciation`
- **AND** a debit on the accumulated depreciation account carries `fixed-assets`

#### Scenario: The template gives the same figures

- **GIVEN** a fixture of ledger lines and the figures the current cash flow statement code produces for it
- **WHEN** the template `statement-cash-flow-statement` renders for the same administration and date range
- **THEN** every figure (result, depreciation, operating, investing, financing, unclassified, cash change, difference, opening cash) equals the old output
- **AND** a year-closing transaction in the range is left out of both

#### Scenario: The screen and the route read the engine

- **GIVEN** the cash flow statement in shillinq
- **WHEN** a user opens it or a caller asks for its figures or an export
- **THEN** the figures come from the engine (json output, or the engine's csv, xlsx, ods, html and pdf writers), exports and schedules use the engine's, and the user's read rights limit what is counted

#### Scenario: The app's own report code is gone

- **GIVEN** shillinq main after this change
- **WHEN** the tree is searched for `CashFlowCalculator` and the routes that only serve it
- **THEN** they no longer exist, or answer from the engine render
