## ADDED Requirements

### Requirement: The portal pages read in the reader's language

The words of every portal manifest that a visitor reads (page, block, column and action labels, the
page group and the invoice state names) MUST be English catalogue keys translated through
shillinq's own IL10N for the language of the request, which portaliq sets to the portal's language.
A Dutch portal MUST read them in Dutch and an English one in English. Identifiers, field names and
tones MUST NOT be translated.

#### Scenario: Wilma Brands reads her invoices in English
- GIVEN a portal with locales nl and en
- WHEN the overview is read with `?lang=en`
- THEN the invoice card reads "Invoices" and "All invoices", and an unpaid invoice reads "Unpaid"

#### Scenario: The same card in Dutch
- GIVEN the same portal
- WHEN the overview is read in Dutch
- THEN the card reads "Facturen" and "Alle facturen", and an unpaid invoice reads "Open"
