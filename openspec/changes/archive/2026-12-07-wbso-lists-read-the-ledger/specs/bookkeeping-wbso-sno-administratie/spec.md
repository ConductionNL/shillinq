# Delta: bookkeeping-wbso-sno-administratie

## ADDED Requirements

### REQ-WBSO-008: The Bookkeeping Transactions and Documents lists SHALL read the ledger and the financial documents

`GET /api/v1/transactions` MUST list the administration's `GLTransaction`
rows (number, journal type, posting date, description, the sum of the
debit `GLLine` amounts, state) and `GET /api/v1/documents` the
administration's quotes, invoices, payment requests and payouts in the row
shape of the financial-documents panel. Neither reads a schema the register
does not declare, and neither offers a write: postings go through the
ledger and documents are issued in their own pages.

#### Scenario: The transactions list shows a posted ledger entry

- **GIVEN** a posted `GLTransaction` `MEM-2026-0007` dated 2026-03-31 with
  debit lines of 100.00 and 25.50
- **WHEN** a bookkeeper of that administration opens Bookkeeping > Transactions
- **THEN** the row reads `MEM-2026-0007`, 2026-03-31, amount 125.50, status
  posted
- **AND** the page offers no create button.

#### Scenario: The documents list shows an issued invoice

- **GIVEN** an `ARInvoice` `INV-2026-0042` issued 2026-04-02
- **WHEN** the caller filters Bookkeeping > Documents on type `invoice`
- **THEN** the invoice is listed with its number, date and status and links
  to its page.
