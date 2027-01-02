## MODIFIED Requirements

### Requirement: The GoodsReceiptNoteForm page is manifest config over the shared form page type

The goods receipt capture page MUST be declared in `src/manifest.d/bookkeeping-purchase-order-3way-04-goods-receipt-note.json` as a `type: "form"` page with a line-items repeater, not as a routed custom page.

#### Scenario: The form is a form page

- **GIVEN** the page `GoodsReceiptNoteForm` on `/inkoop/goods-receipt-notes/new`
- **WHEN** it loads
- **THEN** the manifest declares it as a `form` page with a `lines` field and no `component`, and it is no longer a routed `type: "custom"` page

#### Scenario: Picking orders fills the lines

- **GIVEN** the user picks two purchase orders in the purchase order field
- **WHEN** the answer changes
- **THEN** the lines field shows one row per purchase order line of those orders, with the PO line, description and ordered quantity filled in, and the quantities left for the user

#### Scenario: One request creates the note and its lines

- **GIVEN** a form with at least one line that has a received quantity
- **WHEN** the user submits it
- **THEN** the page posts the orders, carrier, delivery-note reference and lines to `POST /api/goods-receipt-notes`, which stores the note and its lines only when every line passes

#### Scenario: The same rights check applies

- **GIVEN** a user without a session or without access to the active administration
- **WHEN** the form is submitted
- **THEN** the endpoint refuses it as it did when the old page posted there
