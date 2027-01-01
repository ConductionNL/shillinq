## MODIFIED Requirements

### Requirement: The WBSO transaction and document lists are manifest index pages

The WBSO transactions and documents lists MUST be declared in the manifest as `type: "index"` pages over their endpoints, not as routed custom pages, and MUST keep every filter the lists offered.

#### Scenario: The transactions open as an endpoint index

- **GIVEN** the page `WbsoTransactions` on `/bookkeeping/transactions`
- **WHEN** it loads
- **THEN** the manifest declares it as an index page reading `/api/v1/transactions`, with the transaction date, number, type, description, amount and status columns, and it is no longer a routed `type: "custom"` page

#### Scenario: The documents open as an endpoint index

- **GIVEN** the page `WbsoDocuments` on `/bookkeeping/documents`
- **WHEN** it loads
- **THEN** the manifest declares it as an index page reading `/api/v1/documents`, with the document number, type, date, status and file reference columns, and it is no longer a routed `type: "custom"` page

#### Scenario: The filters still narrow the lists

- **GIVEN** either index
- **WHEN** the reader picks a status tab, a type in the filter strip, or a date
- **THEN** the endpoint is read again with `status`, `type` and `dateFrom`/`dateTo` (transactions) or `filedFrom` (documents), as it was from the old page
