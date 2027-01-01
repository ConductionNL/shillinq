## ADDED Requirements

### Requirement: The period close detail page is a declared detail page

The `PeriodCloseDetail` page on `/bookkeeping/period-close/:id` SHALL be a manifest page of type `detail` on the `FiscalPeriod` schema, not a routed custom page. It SHALL offer the four lifecycle transitions as ribbon actions, each only in the state it leaves, SHALL ask for a required close reason before a reopen, and SHALL show the close checklist, the assistant flags and the reopen history. Checklist items SHALL be tickable, untickable and addable only while the period is open or closing.

#### Scenario: The page is a declared detail page
<!-- @e2e tests/e2e/bookkeeping-period-close.spec.ts -->
- **GIVEN** the manifest of Shillinq
- **WHEN** the `PeriodCloseDetail` page is read
- **THEN** it is of type `detail` with register `shillinq` and schema `FiscalPeriod`
- **AND** no component `PeriodCloseDetail` is registered

#### Scenario: A transition is offered only in its own state
<!-- @e2e exclude covered by tests/vitest/periodCloseDetailPage.spec.js: the ribbon actions and their visibleWhen are manifest config the shared detail page renders -->
- **GIVEN** a fiscal period in state `open`, `closing` or `closed`
- **WHEN** its detail page loads
- **THEN** only the transitions that leave that state are shown (Start close while open, Close period while closing, Reopen and Lock for audit while closed)
- **AND** each posts to its endpoint under `/api/period-close/{id}/`

#### Scenario: Reopening asks for a reason
<!-- @e2e exclude covered by tests/vitest/periodCloseDetailPage.spec.js: the required reason is the shared action's reason config -->
- **GIVEN** a closed fiscal period
- **WHEN** the controller chooses Reopen
- **THEN** the page asks for a close reason and does not post without one
- **AND** the server still decides whether the caller may reopen

#### Scenario: The checklist is editable only while the period is open or closing
<!-- @e2e exclude covered by tests/vitest/periodCloseDetailPage.spec.js: the two checklist widgets and their visibleWhen are manifest config -->
- **GIVEN** a fiscal period with checklist items
- **WHEN** its detail page loads while the period is open or closing
- **THEN** items can be ticked, unticked and added through the period close endpoints
- **AND** once the period is closed or audit-locked the checklist is read-only
