# Proposal: ledger-booking-types

## Why

Ruben decided on 23 Dec 2026 that shillinq books on the ledger principle and follows the booking system of a mainstream Dutch bookkeeping package (one of seven booking types, one main ledger, lines with a VAT code, a generated VAT line). Today an import adds the VAT into the revenue or cost line: a sale of 10,000 plus 21% is staged as 12,100 revenue, and only 4 of 10,819 imported mutations touch a VAT ledger. A staged accounting-source batch is also rejected at parse, so nothing books at all.

## What changes

- **Booking types.** Seven generic booking types (invoice received, invoice sent, invoice payment received, invoice payment sent, money received, money spent, memorial). Each type fixes the side of its main ledger and of its lines.
- **Generated VAT line.** Every line carries an amount, a VAT code and whether the amount is including or excluding VAT. The VAT line is generated on the VAT code's own ledger. Nobody books it by hand.
- **The ledger principle, enforced.** A booking becomes one journal entry whose debit total equals its credit total, in cents. An entry that does not balance is refused, not stored. A ledger balance is the sum of its lines and is never stored as truth.
- **Ledgers by identity.** Lines reference a ledger by its identity, not by its code. Two ledgers may share a code (seen in a real import: two ledgers with code `1600`); a shared code is reported as a finding.
- **VAT codes are configuration.** Code, rate, direction (output or input), VAT ledger, and reverse-charge / zero-rate behaviour. The Dutch defaults ship as seed configuration.
- **Import and native bookings are one system.** Imported mutations map onto the booking types; staged accounting-source batches post as journal entries, idempotent per source reference.
- **Proof.** A read-only reconciliation compares, per ledger and per year, shillinq's derived balance with the source's own balance, and lists every difference.

## Out of scope

The provider mapping itself (source VAT code names onto shillinq VAT codes) lives in the integriq configuration package, not in shillinq.

## Impact

- New generic code under `lib/Service/Ledger/Booking/`.
- `bookkeeping-journal-entries` spec: requirements for booking types, generated VAT lines and the balance refusal.
- Later tasks touch the import pipeline (`lib/Service/Import/`) and the register (VAT code configuration).
