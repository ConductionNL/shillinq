# Lease journal lines resolve to the chart's ledger accounts

## Why

`LeaseRecognitionService` and `LeaseReassessmentService` write IFRS 16 journal lines with a `leaseAccountSubtype` and no account. Nothing maps those subtypes to ledger accounts, so no lease can be posted to the general ledger, and the full retrospective transition (shillinq#4337) has no account for its opening retained-earnings catch-up.

## What changes

- Every lease subtype (`rou-vehicles`, `rou-real-estate`, `rou-IT`, `rou-other`, `lease-liability-current`, `lease-liability-noncurrent`, `lease-restoration-obligation`, `lease-modification-gain-loss`) and `opening-retained-earnings` becomes a posting role of `ChartRoleAccounts`, with an RGS 3.5 MKB default and an app-config key.
- The MKB and ZZP chart seeds get the right-of-use, lease-liability, restoration and lease-modification accounts, each marked with its role, and mark their retained-earnings account (MKB 3210, ZZP 3010) as `opening-retained-earnings`. Without these marks a seeded administration would be refused for every lease role, because a chart that marks any role is refused for a role it does not mark.
- `LeaseLineAccounts` resolves a lease journal line to its account per administration. A reassessment's generic `rou-asset` line posts to the lease's own right-of-use account.

## Out of scope

Posting the lease lines to the general ledger, and the transition's catch-up line itself (shillinq#4337). The BBV chart gets no lease accounts: the BBV does not apply IFRS 16. Administrations seeded before this change keep their charts; they are refused for a lease role until an account is marked for it, which names the role.
