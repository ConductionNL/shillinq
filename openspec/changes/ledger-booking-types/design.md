# Design: ledger-booking-types

## D1. A booking type fixes the sides

| Type | Main ledger | Lines (net) | Generated VAT line | Main ledger side |
|---|---|---|---|---|
| 1 Invoice received | Accounts payable | Debit | Debit, input-VAT ledger of the VAT code | Credit, gross |
| 2 Invoice sent | Accounts receivable | Credit | Credit, output-VAT ledger of the VAT code | Debit, gross |
| 3 Invoice payment received | Bank/cash | Credit (receivables) | none | Debit |
| 4 Invoice payment sent | Bank/cash | Debit (payables) | none | Credit |
| 5 Money received | Bank/cash | Credit | Credit, output-VAT ledger | Debit |
| 6 Money spent | Bank/cash | Debit | Debit, input-VAT ledger | Credit |
| 7 Memorial | none | each line its own side | as booked | none |

The lines take the side opposite the main ledger; the VAT line takes the side of its line. A negative amount (a credit note) flips the side of that line. Types 3 and 4 settle an open item and carry no VAT.

## D2. Amounts in cents

All arithmetic is in integer cents. VAT on an excluding amount is `round(net * rate / 100)`; on an including amount it is `gross - round(gross * 100 / (100 + rate))`. Rounding half away from zero, per line, as the source does.

## D3. The balance refusal

`JournalBalance` sums debit and credit cents per entry. Unequal totals raise `UnbalancedJournalException` carrying both totals. Nothing is written for a refused entry. Lines that net to zero on the same ledger are kept; the balance is a sum, not a set.

## D4. Ledgers by identity

A journal line names its ledger by `ledgerId` (the ledger's uuid or source reference). `accountNumber` stays on the line for display and for existing readers, but is never the join key for a booking built here. A ledger code shared by two ledgers is a finding (`ledger-code-not-unique`), not an error.

## D5. VAT codes as configuration

A VAT code is `{code, rate, direction: output|input|none, ledgerId, reverseCharge: bool}`. Reverse charge books the VAT both ways (owed and deductible), so it nets to zero on the entry. The Dutch defaults (high 21, low 9, zero, exempt, reverse charge for purchases and for sales, EU goods, services and distance sales, non-EU export and import) ship as seed configuration in a register fragment.

## D6. Generic names only

No class, schema or field in shillinq names the source package. Its booking system is the model; its name appears only in the integriq configuration package that maps onto these types.

## D7. VatCode next to VatTariff

shillinq already has `VatTariff`: the statutory rate as the law states it (high, low, zero, exempt, reverse charge, intra-EU, export, import), used by VAT returns and invoice generation. A `VatCode` is how a booking line uses a tariff: it adds the direction (sales or purchases), the return box and the ledgers the VAT line posts to, and points at its tariff with `tariffCode`. The tariff is not changed, so its existing readers keep working.

The seeded codes carry no `ledgerId`: a seed cannot know an administration's ledgers, and a code is never joined to a ledger by its account code (D4). `ledgerHint` names the usual account code to help the bookkeeper link it. `VatCodeTable` builds what `BookingJournal` reads and lists the codes that carry VAT but have no linked ledger, so they are refused on a line ("Unknown VAT code") instead of booking VAT nowhere. A later object with the same code replaces an earlier one: defaults first, then the administration's own codes.
