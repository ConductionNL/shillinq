# Proposal: lease-audit-pack-export

## Why

`LeaseAuditPackGenerator::generate()` builds the audit-pack index of a lease, but only its unit test calls it: no route, command or job reaches it. An auditor cannot get the schedule, the reassessment events and the IBR evidence of a lease in one place without asking the bookkeeper to collect them (ConductionNL/shillinq#4322, REQ-LD-004).

## What changes

- `GET /api/leases/audit-pack?lease_id=&administration_id=` returns the pack index as a JSON download. It needs a signed-in user; the administration must be one the caller is a member of, and a lease outside it is answered "not found".
- Each export writes an audit-trail entry (`lease.audit_pack_exported`) naming the operator, the lease and the administration. An export that cannot be recorded is not handed over.
- The lease contract page gets an "Export audit pack" action that calls the route.

Out of scope: turning the index into a ZIP, which is the document pipeline's later step.
