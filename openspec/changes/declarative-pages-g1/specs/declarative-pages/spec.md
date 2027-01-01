## MODIFIED Requirements

### Requirement: The appointment detail is a manifest detail page

The appointment detail page MUST be declared in the manifest as a `type: "detail"` page over the bookings endpoint, not as a routed custom page.

#### Scenario: The appointment opens as a detail page

- **GIVEN** the page `AfspraakDetail` on `/verkoop/afspraken/:id`
- **WHEN** it loads
- **THEN** the manifest declares it as a detail page reading `/api/v1/bookings/{id}`, with a facts card of the booking fields, the Pipelinq profile widget and the paged history widget, and it is no longer a routed `type: "custom"` page

#### Scenario: The history still loads more

- **GIVEN** a booking whose history first page is full
- **WHEN** the reader chooses Load more
- **THEN** the next page is read from the bookings endpoint with `limit` and `offset` and appended, and a failed read shows the server's message

#### Scenario: An unknown or hidden booking

- **GIVEN** a booking id that does not exist or that the reader may not see
- **WHEN** the page loads
- **THEN** the shared not-found state renders
