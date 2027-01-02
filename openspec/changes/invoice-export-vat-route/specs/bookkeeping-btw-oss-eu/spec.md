## ADDED Requirements

### Requirement: REQ-OSS-016 A sale outside the EU is an export

An invoice for a customer in a country outside the EU MUST be saved with `vatRoute` `export` and MUST carry no `ossContext`. An invoice for a customer in the Netherlands MUST stay `domestic`.

#### Scenario: A sale outside the EU is an export
@e2e exclude a server-side save rule with no screen of its own; tests/Unit/Listener/InvoiceVatRouteListenerTest.php drives it through the pre-save events

- **GIVEN** an invoice for a customer in the United States
- **WHEN** the invoice is saved
- **THEN** `vatRoute` MUST be `export` and the invoice MUST carry no `ossContext`

#### Scenario: A Dutch sale stays domestic
@e2e exclude a server-side save rule with no screen of its own; tests/Unit/Listener/InvoiceVatRouteListenerTest.php drives it through the pre-save events

- **GIVEN** an invoice for a customer in the Netherlands
- **WHEN** the invoice is saved
- **THEN** `vatRoute` MUST be `domestic`
