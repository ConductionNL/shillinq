# Proposal: refund-account-reads-as-the-board

## Why

Board zuidwaard/PtAccount writes Wilma Brands' refund account as "NL98 BANK 0000 1234 56 · W. Brands":
the number in groups of four and the name on the account. Mijn gegevens shows the set's placeholder
"NL00DEMO0000000388" and no name (helper-portaliq-1 FREE note, 5 Dec 2026).

## What changes

- `CustomerMaster` 0.8.0 gets `ibanHolder`, the name on the customer's bank account.
- `myBilling` projects `ibanHolder` and keeps it off the card as a row of its own (`detail.fields`);
  the account reads `format: iban` inside the template "{value} · {ibanHolder}" (portaliq change
  a-detail-field-names-an-account-and-its-holder).
- The Zuidwaard example set gives Wilma's debtor the board's account and holder.
