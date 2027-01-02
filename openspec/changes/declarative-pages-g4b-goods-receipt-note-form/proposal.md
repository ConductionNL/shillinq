# Proposal: GoodsReceiptNoteForm is a manifest form page

## Why

`GoodsReceiptNoteForm` (`/inkoop/goods-receipt-notes/new`) is a routed `type: "custom"` page, so it does not share the fleet's header, actions and cards. It is converted to a `type: "form"` page over the shared form page (ConductionNL/shillinq#5508, part of ConductionNL/shillinq#5020).

## What changes

- The page declares the fields purchase order(s) (options from the register), carrier, delivery-note reference and a `lines` field.
- The `lines` field fills one row per purchase order line of the orders picked (`rowsFrom`), with the PO line id, description and ordered quantity filled in. The user enters received, accepted and rejected quantities, a rejection reason and a batch reference.
- Submit posts the note and its lines in one request to `POST /api/goods-receipt-notes` (ConductionNL/shillinq#5545). The server checks every line before it stores anything and takes the administration from the user's active administration.
- `GoodsReceiptNoteForm.vue`, its registry entry and its unit specs are gone. `@conduction/nextcloud-vue` is bumped to 2.313.0-dev.105 for `rowsFrom`.

## Decision

The old form also attached delivery photos through the docudesk upload and opened the new note afterwards. The form page type shows a success banner and has no upload that hands file ids to an endpoint, so the page has no photo field and does not redirect. Photos can still be attached to a note through `POST /api/goods-receipt-notes/{id}/photos`; a photo field on the form page is a follow-up story.
