# Proposal: grn-create-with-lines

## Why
The goods receipt capture form posts the note, then one request per received line. A declared form page submits once, so the note and its lines must be created in one request (shillinq#5545, found while triaging #5508).

## What changes
- `POST /api/goods-receipt-notes` takes an optional `lines[]`, each line the body of `POST /api/goods-receipt-notes/{id}/lines`.
- With `lines`, the note and every line with a quantity received above 0 are stored together, or nothing is stored and the answer names the failing row.
- Without `lines` the endpoint behaves as before.

## Out of scope
The form page itself (#5508).
