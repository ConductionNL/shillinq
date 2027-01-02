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
| Entering a KvK number auto-populates the supplier | adopted in slice 6 | REQ-PG-010, on the `company-register` slot of REQ-CLM-015 |
| A failed TenderNed publication surfaces as a task | adopted, generalised | REQ-CLM-015, "A failed outbound dispatch surfaces as a task" (a Nextcloud task through REQ-CLM-003's bridge, since Shillinq has no case task register) |
| Non-admin users do not see the Integrations entry | adopted | REQ-CLM-015 |
| Admin users land on the shared integration UI | adopted | REQ-CLM-015 |

The task-through-the-bridge choice replaces Dossiq's task on a case; a reviewer should confirm it.

## Slice 4: `contract-decision-delegation` (17 scenarios)

Story 5522 says contract decisions still go to decidiq: Shillinq raises the request and handles the outcome, and fails closed when decidiq does not answer. Only the part that is about a contract and its decision is adopted (REQ-PDCD-001, 002, 003's outcome half and 008, as REQ-CLM-016 and 017). The part that is about Dossiq's ZGW case management is not, because Shillinq has no ZGW cases.

| Dossiq scenario | Outcome | Where |
| --- | --- | --- |
| Nightly expiry scan still flags contracts | dropped | ZGW case scan of Dossiq; Shillinq's lifecycle moves a contract to `expiring` itself (REQ-CLM-002) |
| Supplier portal still scopes contracts fail-closed | dropped | supplier portal stays in Dossiq (story 5522, context) |
| Publish operates on the recorded Besluit, not a local authoring path | dropped | ZGW Besluit engine, not present in Shillinq |
| bvw decision-type templates are deprecated | dropped | Dossiq's own template migration |
| Mandate answer comes from decidesk | dropped | mandate checking of Dossiq's case flow; decisions in Shillinq are raised as REQ-CLM-016 and the decision app owns the mandate |
| Open case is linked to a decidesk Decision | dropped | migration of in-flight Dossiq cases |
| Already-decided case keeps its historical Besluit | dropped | migration of in-flight Dossiq cases |
| Renewal request dispatches a DecisionRequestedEvent | adopted | REQ-CLM-016, "A renewal request puts the contract under Decision needed" (the ZGW case of Dossiq is not carried) |
| Bezwaar and advice decisions dispatch the same event | dropped | objection and advice are Dossiq case flows; a contract objection is not specified in Shillinq |
| decidesk not installed blocks the decision | adopted | REQ-CLM-017, "Without the decision app nothing changes" |
| Unhandled event blocks the decision | adopted | REQ-CLM-017, "An unhandled event blocks the decision" |
| Concluded decision materialises a ZGW Besluit | adopted, changed | REQ-CLM-016, "The outcome comes back onto the contract" (an outcome on the contract instead of a ZGW Besluit) |
| Event from another source app is ignored | adopted | REQ-CLM-016, the filter on `sourceApp` and on the waited-for decision |
| No dossiq-local poll of decidesk remains | dropped | Shillinq never had the poll path |
| A renewal request puts the contract under Decision needed (decidiq) | adopted | REQ-CLM-016, same scenario |
| Without decidiq nothing changes | adopted | REQ-CLM-017 |
| The outcome comes back onto the contract | adopted | REQ-CLM-016 |

Open for review: Dossiq moves a contract to the states `renewal-decision` and `termination-decision` while it waits. This slice does not add those states; the contract keeps its status and carries `decisionRef`, and "Decision needed" is the filter on an open `decisionRef`. The alternative is two more lifecycle states.

## Slice 5: `procurement-pages` (2) and `example-set-supplier-contracts` (2)

All four are dropped, each with its reason.

| Dossiq scenario | Outcome | Reason |
| --- | --- | --- |
| An admin on the contracts list | dropped | the Contracts, Suppliers and Portal accounts page tabs belong to Dossiq's supplier portal, which story 5522 leaves in Dossiq |
| A buyer on the contracts list | dropped | same: the admin-only Portal accounts tab and its count |
| The contracts list (Zuiddrecht example set) | dropped | it counts the contracts and suppliers of Dossiq's Zuiddrecht example set; Shillinq's example data is its own and is not moved |
| The status filter | dropped | it names the labels of Dossiq's `supplierContract.status`; Shillinq's contract states and labels are those of REQ-CLM-002 |

## Slice 6: `dossiq-procurement-supplier-management` (16 scenarios)

Shillinq has no `Supplier` schema of its own. A supplier is the `supplierId` on a `SupplierQualification` (REQ-PG-002 and REQ-PG-003) and on its purchase orders and invoices, and the counterparty is a Nextcloud contact. So the scenarios about a Dossiq `Supplier` are adopted onto `SupplierQualification`, or dropped when they belong to Dossiq's case management or supplier portal.

| Dossiq scenario | Outcome | Where or why |
| --- | --- | --- |
| A supplier is created via OR's generic API | adopted | REQ-PG-006, on `SupplierQualification` |
| Reviewer confirms no parallel storage | adopted | REQ-PG-006 |
| A supplier-onboarding case shows up in my-work | dropped | onboarding as a Dossiq case type; Shillinq gates a supplier with its qualification (REQ-PG-002) |
| The supplier register is reachable from the onboarding case sidebar | dropped | same: it needs a Dossiq case |
| A direct write to `state: "excluded"` is rejected | adopted, generalised | REQ-PG-007, for `qualified`: the guarded state Shillinq has; Shillinq's lifecycle has `revoked` and no `excluded` |
| Exclusion requires a documented decision | dropped | it needs an `excluded` state that the qualification lifecycle does not have; `revoked` is terminal today. Add it in its own change if a buyer asks for it |
| A qualification questionnaire is reused across suppliers | dropped | each qualification states its own `requiredDocuments` (REQ-PG-002); a shared questionnaire schema is a new model that the gate does not need |
| An expiring certificate fires a renewal notification | adopted | REQ-PG-008, merged with the three-reminders scenario |
| An expiring qualification fires three reminders | adopted | REQ-PG-008 |
| A scorecard recomputes on the next delivery | adopted | REQ-PG-009 |
| Reviewer scans for the aggregation anti-pattern | adopted | REQ-PG-009 |
| A portal user updates their own bank account | dropped | the supplier portal stays in Dossiq (story 5522 does not move `supplier-portal`), and citizen-facing and external access belongs to Portaliq (ADR-108) |
| A portal user attempts to read another supplier | dropped | same |
| A portal user attempts to set their own qualificationLevel | dropped | same |
| The supplier index lists active suppliers | dropped | Dossiq's supplier navigation; Shillinq's own pages are manifest config |
| An admin-only menu entry is hidden for a non-admin | dropped | the `Qualification questionnaires` entry belongs to the questionnaire schema that is not adopted |

The scenario "Entering a KvK number auto-populates the supplier" of the system-integration spec, left to this slice by slice 3, is adopted as REQ-PG-010 on the `company-register` slot of REQ-CLM-015.

## Later slices

Task 1.8 archives the change once the PR is merged.
