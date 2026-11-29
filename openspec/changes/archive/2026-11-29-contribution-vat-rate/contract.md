# Contract delta: extracurricular-fee-to-shillinq v1.1

Version 1.1, 2026-11-29. Additive to version 1 (`openspec/changes/archive/2026-10-07-extracurricular-fee-to-shillinq/contract.md`); every v1 call keeps its meaning. Implemented by this change (REQ-SCON-015).

## `POST /apps/shillinq/api/contributions/raise`

One new optional request field:

| Field | Required | Meaning |
|---|---|---|
| `vatRate` | no | VAT percentage, 0 to 100. Default none (VAT-free, category E). Above 0, `amount` and every `recipients[].amount` are excluding VAT; the invoice carries the VAT (category S at this rate) and the payment request asks the gross. |

One new 400 condition: `vatRate` is not a number from 0 to 100.

The response is unchanged.
