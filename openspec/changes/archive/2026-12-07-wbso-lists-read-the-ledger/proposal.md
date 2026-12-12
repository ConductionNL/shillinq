# Proposal: wbso-lists-read-the-ledger

## Why

The Bookkeeping menu's Transactions and Documents pages read
`/api/v1/transactions` and `/api/v1/documents`. Their services
(`WbsoTransactionService`, `WbsoDocumentService`) read and write the
schemas `Transaction` and `Document`, which the shillinq register does not
carry: the archived change `bookkeeping-wbso-sno-administratie` marked them
"already satisfied by existing schemas" and never pointed the code at those
schemas. Every call answers 500 (cov-newman-2, 7 Dec 2026), and
`DocumentArchiveCron` fails on every run for the same reason.

Decided 7 Dec 2026 12:01Z (coordinator, delegated by Ruben; FINISH-ORDER
DECISIONS): retire the routes after a caller check, and where a caller turns
up, map onto GLTransaction / the financial documents instead (option (a)).
The caller check found the two list pages (manifest `WbsoTransactions`,
`WbsoDocuments`, src/views/bookkeeping/{Transactions,Documents}View.vue,
GET only). Nothing calls the six write routes (create, post, reverse, file,
archive), not in src/, the manifest or another app.

## What changes

- `GET /api/v1/transactions[/{id}]` reads the ledger: `GLTransaction` rows of
  the administration, with the amount from their debit `GLLine` rows. No new
  schema.
- `GET /api/v1/documents[/{id}]` reads the financial documents
  (`ARInvoice`, `Quote`, `PaymentRequest`, `InboundPayable`) through the one
  row shape `FinancialDocumentRows` already gives the documents panel.
- The six write routes go: posting runs through the ledger's own balanced
  posting path, documents are issued in their own pages, and retention is
  `DocumentRetention`'s (Archiefwet). `canCreate` is false, so the pages hide
  their create and upload buttons.
- `DocumentArchiveCron` and the unused `WbsoDocumentGuard` go with the
  document writes.
