# The move into BBV mode proposes an RGS-decentraal code for every account

## Why

REQ-BBV-001 asks that an administration moving into BBV mode runs a mapping step that gives
every ledger account a D-code from RGS-decentraal. `RgsAccountMapper` computes those
proposals, but nothing calls it: only its own unit tests name it. A bookkeeper therefore has
no way to move an administration into BBV mode with its accounts mapped.

## What changes

- `Administration` gains `bbvCompliance` (boolean, default false) and the self-transition
  `enterBbv` on its `status` lifecycle (from `actief` to `actief`).
- `enterBbv` declares a `requires` guard, `RgsMappingGuard::requireEveryAccountMapped`, which
  refuses the move while an account has neither `rgsDecentraalCode` nor a code
  `RgsAccountMapper` can propose. It fails closed when the accounts cannot be read.
- `enterBbv` declares the action `ProposeRgsCodesAction` (`propose-rgs-codes`), which writes
  the proposed code and its confidence onto every unmapped account
  (`proposedRgsDecentraalCode`, `rgsProposalConfidence`) and sets `bbvCompliance` on the
  administration. The bookkeeper's approval sets `rgsDecentraalCode` with a normal save.
- `Account` gains `rgsDecentraalCode`, `proposedRgsDecentraalCode` and `rgsProposalConfidence`.
- `RgsAccountMapper` reports the unmapped accounts it found no candidate for, under `unmatched`.
- The register version goes to 0.7.10 (`000-register-declaration`); `Administration` to 0.4.1 and `Account` to 0.5.1, in the last fragment that declares each (`seller-postal-address`, `zz-reporting-cash-flow-statement`), which is where the register loader takes the version from.

No controller and no background job: the move is a declared transition (ADR-031).

## Out of scope

The approval screen for the proposals, and the check that refuses a new account without a
code once an administration is in BBV mode (the first scenario of REQ-BBV-001).
