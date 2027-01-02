## MODIFIED Requirements

### Requirement: The own records page is a manifest links page

The own records page MUST be declared in the manifest as a `type: "links"` page whose cards come from the shown record types endpoint, not as a routed custom page.

#### Scenario: The page is declared, not hand-written

- **GIVEN** the page `CustomRecordTypes` on `/records`
- **WHEN** it loads
- **THEN** the manifest declares it as a links page with one section whose cards are read from `GET /api/custom-record-types`, and `CustomRecordTypes` is no longer a routed `type: "custom"` page

#### Scenario: Every function of the old page is still reachable

- **GIVEN** the functions the old page offered
- **WHEN** the new page is live
- **THEN** one card per shown type opens its list page, the page says so when no type is shown, and it warns when a typed URL named a type that is not shown, the rights check staying with the endpoint and the router guard
