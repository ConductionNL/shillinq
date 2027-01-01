## MODIFIED Requirements

### Requirement: The banking and taxes cluster landing pages are manifest links pages

The banking and cashflow and the taxes cluster landing pages MUST be declared in the manifest as `type: "links"` pages with titled sections of link cards, not as routed custom pages.

#### Scenario: The landing pages are manifest config

- **GIVEN** the pages `BankingCashflowOverview` on `/banking-cashflow/overview` and `TaxesOverview` on `/taxes/overview`
- **WHEN** they load
- **THEN** the manifest declares each as a links page with the sections of the old page, and neither is a routed `type: "custom"` page

#### Scenario: Every card is still reachable

- **GIVEN** any card either old landing page offered
- **WHEN** the new pages are live
- **THEN** the card is still there with the same route and query, and every card route is the id of a declared page, so it opens under the same rights check
