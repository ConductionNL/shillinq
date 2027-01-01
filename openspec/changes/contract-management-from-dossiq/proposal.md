# Contract management adopts the contract scenarios of Dossiq

Shillinq's `Contract` stays the one home for contracts (`contracts-single-home`). This change reconciles the seven Dossiq specs named in story 5522 with `contract-lifecycle-management` and `procurement-governance`, one spec per slice. Each Dossiq scenario ends up adopted, covered by an existing Shillinq scenario, or dropped with a reason. No adopted scenario declares a second contract schema.

Shillinq's existing requirements keep their ids (REQ-CLM-001 to REQ-CLM-009). Requirements adopted from Dossiq get new ids from REQ-CLM-010 up, so the two numberings do not collide.

## Slice 1: `dossiq-procurement-contract-lifecycle` (11 scenarios)

| Dossiq scenario | Outcome | Where |
| --- | --- | --- |
| A contract is created via OR's generic API | covered | REQ-CLM-001, "Operator lists contracts via the OpenRegister API" |
| Reviewer confirms no parallel storage | adopted | REQ-CLM-010, "A contract has no hand-written storage" |
| A contract case opens with the seeded workflow | dropped | Shillinq has no case engine; the lifecycle is on the `Contract` itself (REQ-CLM-002) |
| A direct write to `state: "signed"` is rejected | adopted | REQ-CLM-011, "A direct write to the signed state is rejected" |
| An expired tacit contract is auto-renewed only if policy allows | adopted | REQ-CLM-012, "A tacit contract enters renewal and is warned three times" |
| A signed event from OpenConnector closes the route | adopted | REQ-CLM-011, "A signed event closes the signature step" |
| Reviewer scans for forbidden HTTP | adopted | REQ-CLM-011, "Signature collection has no hand-written transport" |
| The signed PDF is fetched via docudesk | covered | REQ-CLM-005, documents live in Nextcloud Files and are referenced; the signed copy is one of them |
| A renewal-window-missed notification fires once | adopted | REQ-CLM-012, "A missed renewal window notifies once" |
| A dashboard widget reads aggregations directly | covered | REQ-CLM-006 and REQ-CLM-008 declare the aggregations and pages; the expiring-soon widget is REQ-CLM-008's "Expiring-soon filter" |
| The renewals page lists pending-renewal contracts | covered | REQ-CLM-008, "Expiring-soon filter surfaces contracts in the decision window" |

## State model: open for review

Dossiq's `pending-renewal` is Shillinq's `expiring` (the renewal decision window), so no state is added for it. Dossiq's `awaiting-signature` and `signed` do not exist in Shillinq's lifecycle; REQ-CLM-011 adds them between `draft` and `active`. That is a change to REQ-CLM-002's state list and is the one decision in this slice a reviewer should confirm; the alternative is to keep signing outside the contract lifecycle and drop the two signature scenarios.

The "route" of Dossiq's signature step is an endorsement route that Shillinq does not have; the adopted scenario states only the part Shillinq has, the signed event from the e-signature source.

## Later slices

Tasks 1.3 to 1.8 carry `dossiq-procurement-supplier-management`, `dossiq-procurement-system-integration`, `dossiq-procurement-spend-analytics-integration`, `contract-decision-delegation` (decisions still go to decidiq, fail closed), `procurement-pages` and `example-set-supplier-contracts`.
