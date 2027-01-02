# Tasks

- [x] 1.1 Read `dossiq-procurement-tender-management`.
- [x] 1.2 Write the `tender-management` spec delta (this slice).
- [x] 1.3 Read `dossiq-procurement-evaluation-award` and adopt its scenarios.
- [x] 1.4 Read `dossiq-procurement-publication-platform` and adopt its scenarios.
- [x] 1.5 Read `dossiq-procurement-compliance` and adopt its scenarios.
- [x] 1.6 Reconcile with `bookkeeping-tenderned-integratie` and `procurement-governance`.
- [ ] 1.7 Archive the change.

## Tender records (ConductionNL/shillinq#5524)

- [x] 2.1 Declare the `Tender`, `TenderQuestion`, `Bid` and `AwardCriterion` schemas with their lifecycles in `lib/Settings/register.d/contract-management-tender-records.json`.
- [x] 2.2 Refuse an award before the standstill period ends, a publication without a source or a future bid deadline, and a late bid without a reason (`DeadlineGuard`).
- [x] 2.3 Add example data: a tender with questions, bids and award criteria, with English property names.
- [x] 2.4 Unit tests for the lifecycle guards and the register checks.
- [ ] 2.5 The Tenders pages, the tender detail page and the tender dashboard (REQ-TND-009, REQ-TND-010).
