## ADDED Requirements

### Requirement: The 3-way match detail page is a declared detail page

The `ThreeWayMatchDetail` page on `/inkoop/3way-matches/:id` SHALL be a manifest page of type `detail` on the `ThreeWayMatch` schema, not a routed `type: "custom"` page. It SHALL compare the supplier invoice with its purchase order and with its goods receipt, and SHALL offer the three exception dispositions as header actions with a required reason, visible only while the match is unresolved.

#### Scenario: The page is a declared detail page
- **GIVEN** the manifest of Shillinq
- **WHEN** the `ThreeWayMatchDetail` page is read
- **THEN** it is of type `detail` with register `shillinq` and schema `ThreeWayMatch`
- **AND** no component `ThreeWayMatchExceptionPanel` is registered

#### Scenario: The invoice is compared with its order and its receipt
- **GIVEN** a 3-way match with an invoice, a matched purchase order and a matched goods receipt
- **WHEN** its detail page loads
- **THEN** one compare widget shows the invoice against the first matched purchase order
- **AND** another shows the invoice against the first matched goods receipt

#### Scenario: A disposition posts the match with its reason
- **GIVEN** an unresolved 3-way match
- **WHEN** the crediteuren-administrateur chooses Accept with motivation, File dispute or Reject and block payment and enters a reason
- **THEN** the page posts `matchId`, `administrationId` and the reason (`resolutionNotes`, `disputeReason` or `rejectionReason`) to the matching endpoint under `/api/three-way-match/exceptions/`
- **AND** the server decides whether the disposition is allowed

#### Scenario: A resolved match offers no disposition
- **GIVEN** a 3-way match with `resolvedAt` or `resolutionAction` set
- **WHEN** its detail page loads
- **THEN** none of the three disposition actions is shown
