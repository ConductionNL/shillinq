## MODIFIED Requirements

### Requirement: REQ-OSS-014 Invoice ossContext population and validation

Every OSS-eligible invoice MUST have its `ossContext` populated with all required fields at save time, whichever way it was created: directly by a bookkeeper, from a quote or order, or from a webshop order.

#### Scenario: ossContext is populated at save time
@e2e exclude a server-side save rule with no screen of its own; tests/Unit/Listener/InvoiceVatRouteListenerTest.php drives it through the pre-save events

- **GIVEN** an invoice, created directly and not from a webshop order, for a B2C customer in France dated 2026-06-15
- **WHEN** the invoice is saved
- **THEN** `ossContext.destinationCountry` MUST be "FR", `ossContext.appliedVatRate` MUST be the French standard rate, and `ossContext.ossReportingPeriod` MUST be "2026-Q2"

#### Scenario: A domestic invoice is unchanged
@e2e exclude a server-side save rule with no screen of its own; tests/Unit/Listener/InvoiceVatRouteListenerTest.php drives it through the pre-save events

- **GIVEN** an invoice for a customer in the Netherlands
- **WHEN** the invoice is saved
- **THEN** it MUST carry no `ossContext`

### Requirement: REQ-OSS-006 Reverse-charge B2B explicitly excluded

B2B intra-community supplies MUST NOT enter the OSS pipeline; they MUST continue to flow through the ICP / reverse-charge path. A B2B customer without a validated VAT id MUST be treated as B2C, and the bookkeeper MUST be told.

#### Scenario: Validated B2B routes to ICP, not OSS
@e2e exclude a server-side save rule with no screen of its own; tests/Unit/Listener/InvoiceVatRouteListenerTest.php drives it through the pre-save events

- **GIVEN** an invoice for a Belgian B2B customer with a validated VAT id
- **WHEN** the invoice is saved
- **THEN** it MUST carry no `ossContext`, and the OSS threshold counter MUST be unchanged

#### Scenario: Missing VAT id is treated as B2C
@e2e exclude a server-side save rule with no screen of its own; tests/Unit/Listener/InvoiceVatRouteListenerTest.php drives it through the pre-save events

- **GIVEN** an invoice for a Belgian B2B customer without a validated VAT id
- **WHEN** the invoice is saved
- **THEN** the sale MUST be routed through OSS with the Belgian rate, and the bookkeeper MUST see a warning that the missing VAT id forced the reclassification
