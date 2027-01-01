## MODIFIED Requirements

### Requirement: The bookkeeping cluster landing page is a manifest links page

The bookkeeping cluster landing page MUST be declared in the manifest as a `type: "links"` page with titled sections of link cards, not as a routed custom page.

#### Scenario: The landing page is manifest config

- **GIVEN** the page `BookkeepingOverview` on `/bookkeeping/overview`
- **WHEN** it loads
- **THEN** the manifest declares it as a links page with the sections ledger, dimensions, framework, consolidation and payroll, and `BookkeepingOverview` is no longer a routed `type: "custom"` page

#### Scenario: Every card is still reachable

- **GIVEN** any card the old landing page offered
- **WHEN** the new page is live
- **THEN** the card is still on the page with the same route and query, and every card route is the id of a declared page, so it is opened under the same rights check
