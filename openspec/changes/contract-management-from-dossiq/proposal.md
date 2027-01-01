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

## Slice 2: `dossiq-procurement-spend-analytics-integration` (7 scenarios)

Dossiq's spec is a contract with launchpad and the future financeq: Dossiq emits the commitment side, financeq the posting side, and launchpad owns the analytics surface. Shillinq is the bookkeeping app, so it holds both sides (REQ-CLM-006, committed against invoiced per contract) and has no `[future]` financeq gap. The two requirements that exist only because of that split are dropped.

| Dossiq scenario | Outcome | Where |
| --- | --- | --- |
| A signed contract emits an in-effect CloudEvent | adopted | REQ-CLM-013, "An activated contract emits an event" (`in-effect` is Shillinq's `active`) |
| Reviewer scans for parallel event mechanisms | adopted | REQ-CLM-013, "There is no parallel event machinery" |
| LaunchPad queries dossiq contracts via GraphQL | adopted | REQ-CLM-014, "Another app queries contracts through GraphQL" |
| A user without procurement role gets empty results | adopted | REQ-CLM-014, "A user without a procurement role gets empty results" |
| A launchpad widget renders a `[future]` gap | dropped | Shillinq owns the posting side, so there is no future gap; REQ-CLM-006 already says the rollup is honestly empty before the chained schemas land |
| Reviewer confirms no dossiq-side analytics page | dropped | Shillinq has its own spend dashboard (REQ-CLM-006, REQ-CLM-008); there is no rule that the analytics surface lives elsewhere |
| A launchpad widget deep-links to a dossiq contract | open | not adopted here: a deep link to the contract detail page is schema metadata in OpenRegister's deep link registry, and whether Shillinq already declares it was not checked. A later slice or the build story decides |

## Slice 3: `dossiq-procurement-system-integration` (8 scenarios)

| Dossiq scenario | Outcome | Where |
| --- | --- | --- |
| Reviewer scans for forbidden HTTP | covered | REQ-CLM-011, "Signature collection has no hand-written transport", and the tender change's REQ-TND-003 and REQ-PPP-005 |
| A slot resolves at runtime | adopted | REQ-CLM-015 |
| A Mercell bid-received event updates the Tender | left to the tender change | it is a bid event of a tender, so it belongs to `tender-management`; a later slice of ConductionNL/shillinq#5521 adds it |
| A slot mapping is editable in the register file alone | adopted | REQ-CLM-015 |
| Entering a KvK number auto-populates the supplier | left to the supplier slice | it enriches the supplier register, which the supplier-management slice reconciles |
| A failed TenderNed publication surfaces as a task | adopted, generalised | REQ-CLM-015, "A failed outbound dispatch surfaces as a task" (a Nextcloud task through REQ-CLM-003's bridge, since Shillinq has no case task register) |
| Non-admin users do not see the Integrations entry | adopted | REQ-CLM-015 |
| Admin users land on the shared integration UI | adopted | REQ-CLM-015 |

The task-through-the-bridge choice replaces Dossiq's task on a case; a reviewer should confirm it.

## Later slices

Tasks 1.3 to 1.8 carry `dossiq-procurement-supplier-management`, `contract-decision-delegation` (decisions still go to decidiq, fail closed), `procurement-pages` and `example-set-supplier-contracts`.
