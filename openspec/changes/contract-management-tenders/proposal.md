# Contract management carries the tender lifecycle

Contract management in Shillinq owns the tender lifecycle, so tenders are specified in the app that owns contracts and not in Dossiq (story 5521, decision of 1 Jan 2027). This change adopts the scenarios of the four Dossiq procurement specs, reworded to Shillinq's registers, in English and without bespoke Dutch procurement names (Dutch terms appear only as labels).

## This slice: tender management

The first slice adopts `dossiq-procurement-tender-management` as the new capability `tender-management`. The three other specs follow in later slices of the same change.

| Dossiq scenario | Adopted as | Owning build story |
| --- | --- | --- |
| A tender is a case in my-work like any other | A tender is a contract-management record in the user's work list | ConductionNL/shillinq#5524 |
| Reviewer confirms no parallel storage | A tender has no hand-written storage | ConductionNL/shillinq#5524 (as an architecture test) |
| A direct write to `state: "definitief-gegund"` is rejected | A direct write to the awarded state is rejected | ConductionNL/shillinq#5524 |
| Minimum term enforcement on publication | Minimum term enforcement on publication | later story |
| Reviewer scans for forbidden HTTP | Publication has no hand-written transport | later story (as an architecture test) |
| A published NOI surfaces aggregated answers | Published answers are gathered in one document | later story |
| A bid is recorded against a lot's child case | A bid is recorded against its lot | later story |
| Standstill end is computed from preliminary award | The standstill end is computed from the provisional award | ConductionNL/shillinq#5525 |
| A bid arriving after the deadline is kept, marked late | A bid after the closing date is kept, marked late | ConductionNL/shillinq#5524 |
| A late-published NOI does not silence the deadline reminder | A late-published answer document does not silence the deadline reminder | later story |
| The tenders index lists case-type tenders only | The tenders page lists tenders only | later story |
| A late bid is kept, marked late (case page) | merged into "A bid after the closing date is kept, marked late" | ConductionNL/shillinq#5524 |
| The formula ranks the bids | The formula ranks the bids | ConductionNL/shillinq#5525 |
| The award waits for the standstill | The award waits for the standstill | ConductionNL/shillinq#5525 |

The last column names the Shillinq story that owns the scenario: the tender records, award criteria and bids are ConductionNL/shillinq#5524, the evaluation and award are ConductionNL/shillinq#5525, and a scenario that names a later story was specified in Dossiq and is adopted as specified, for that later story. Which scenarios Dossiq really built is checked by those two stories when they move the code.

## Slice 2: evaluation and award

`dossiq-procurement-evaluation-award` is adopted as the capability `tender-evaluation-award`. The award is recorded on the contract decision register (ConductionNL/shillinq#5522) with the types `provisional-award`, `final-award` and `rejection`, renamed from the Dutch decision types.

| Dossiq scenario | Adopted as | Owning build story |
| --- | --- | --- |
| A bid receives one Evaluation per panel member | A bid receives one evaluation per panel member | ConductionNL/shillinq#5525 |
| Reviewer confirms no duplicate Award register | There is no duplicate Award register | ConductionNL/shillinq#5525 (as an architecture test) |
| A voorlopige-gunning decision triggers the tender transition | A provisional award advances the tender | ConductionNL/shillinq#5525 |
| A rejection decision carries motivering | A rejection carries its reasoning | ConductionNL/shillinq#5525 |
| Switching a formula does not require a code change | Switching a formula needs no code change | later story |
| A calibration session updates linked evaluations | A calibration session updates the linked evaluations | later story |
| A premature gunningsbesluit is blocked | A premature final award is blocked | ConductionNL/shillinq#5525 |
| An open bezwaar blocks gunningsbesluit past standstill | An open objection blocks the final award past the standstill | ConductionNL/shillinq#5525 |
| Reviewer scans for forbidden PDF generation in dossiq | No PDF engine in Shillinq for award documents | later story (as an architecture test) |
| An evaluator sees only their own drafts | An evaluator sees only their own drafts | later story |

## Slice 3: publication platform

`dossiq-procurement-publication-platform` is adopted as the capability `tender-publication`. All of it is specified ahead of its build: Dossiq marked the code chain as pending, and the build story for it is not written yet.

| Dossiq scenario | Adopted as | Owning build story |
| --- | --- | --- |
| One tender carries multiple notices | One tender carries several notices | later story |
| Reviewer confirms no parallel storage | A notice has no hand-written storage | later story (as an architecture test) |
| A submitted notice with payload not matching its template is rejected | A payload that does not match its template is rejected | later story |
| A confirmation event sets externalRef | A confirmation event sets the external reference | later story |
| A CPV code change after publication recommends rectificatie | A classification code change after publication recommends a corrigendum | later story |
| A whitespace edit on tender description is not material | A whitespace edit to the description is not material | later story |
| What counts is the register's | What counts is the register's | later story |
| Reviewer scans for forbidden HTTP | Publication has no hand-written transport | later story (as an architecture test) |
| A publication notification dispatch reaches the right slot | A submission reaches the right slot | later story |
| The publications index filters by platform | The publications page filters by platform | later story |

## Slice 4: compliance

`dossiq-procurement-compliance` is adopted as the capability `tender-compliance`. The UEA register is renamed `SelfDeclaration` and the Dutch thresholds and statutes are given as examples of jurisdiction rule data. All of it is specified ahead of its build.

| Dossiq scenario | Adopted as | Owning build story |
| --- | --- | --- |
| A threshold is editable without a deploy | A threshold is editable without a deploy | later story |
| A €250k werken tender is recommended onderhands | A works tender of 250,000 euro is recommended a multiple-quotation procedure | later story |
| An overridden recommendation notifies compliance | An overridden recommendation notifies compliance | later story |
| A UEA is reusable across multiple tenders within validity | A self-declaration is reusable across tenders within its validity | later story |
| EML export carries the structured fields | The export carries the structured fields | later story |
| An award without timely publication surfaces in the dashboard | An award without a timely publication surfaces on the dashboard | later story |
| An overridden procedure recommendation fires a single notification | An overridden procedure recommendation fires one notification | later story |
| The compliance dashboard is hidden for non-compliance roles | The compliance dashboard is hidden from other roles | later story |

## Names

Schema, property and state names are English. Dutch statute and document names (Nota van Inlichtingen, Alcatel-termijn, aanbestedingsdossier) appear as labels only. The statutory minimum terms and standstill lengths are values of a jurisdiction rule set, not constants of the spec; the Dutch figures in the scenarios are examples.

## Reconciliation

- `procurement-governance` covers supplier qualification, duplicate suppliers and framework agreements. This change adds none of them; a tender's supplier still passes the qualification gate when an order follows.
- `bookkeeping-tenderned-integratie` imports awarded TenderNed contracts as obligations (REQ-001 to REQ-003) and syncs their status back (REQ-006). This change covers the outbound side: notices a buyer publishes about its own tenders. The two meet only where a tender awarded here is also imported there; the later build stories decide whether an award made in Shillinq replaces the import for that tender, and that decision is left open here on purpose.
- No requirement of this change repeats one of those two specs.
