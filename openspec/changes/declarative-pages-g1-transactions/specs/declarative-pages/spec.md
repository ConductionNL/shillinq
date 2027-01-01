## MODIFIED Requirements

### Requirement: The transactions list is a manifest index page

The WBSO transactions list MUST be declared in the manifest as a `type: "index"` page over the transactions endpoint, not as a routed custom page, and MUST keep every filter the list offered.

#### Scenario: The transactions open as an endpoint index

- **GIVEN** the page `WbsoTransactions` on `/bookkeeping/transactions`
- **WHEN** it loads
- **THEN** the manifest declares it as an index page reading `/api/v1/transactions`, with the transaction date, number, type, description, amount and status columns, and it is no longer a routed `type: "custom"` page

#### Scenario: The filters still narrow the list

- **GIVEN** the transactions index
- **WHEN** the reader picks a status tab, a type in the filter strip, or a From and To date
- **THEN** the endpoint is read again with `status`, `type`, `dateFrom` and `dateTo` as it was from the old page
