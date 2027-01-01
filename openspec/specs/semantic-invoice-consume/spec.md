---
status: done
---

# semantic-invoice-consume Specification

## Purpose
Shillinq is the consume side of the cross-app semantic handoff chain pipelinq quote → contract → AR invoice (ADR-051 semantic-object-handoff, ADR-048 semantic references, ADR-031 declarative business logic). Its schemas advertise the canonical finance kinds via configuration.implements (exactly one deployed schema per kind), Contract and ARInvoice carry complete handoffContract provider bindings, shillinq-standalone emitters declare the quote-accepted-to-contract (lifecycle-triggered) and contract-to-initial-invoice (manual) handoffs, handed-off objects arrive in the schema initial draft state with scalar-URN provenance pointers plus engine-written provenance relations and audit rows, and finance operators are notified on arrival. Everything is declarative register configuration in one kind-keyed overlay fragment that the abstract-order-primitive consolidation can re-point without consumer-visible change.

## Requirements

### Requirement: REQ-SIC-001 — Shillinq schemas SHALL advertise the canonical finance kinds via `configuration.implements`, exactly one deployed schema per kind

Shillinq MUST declare the ADR-048 semantic-type markers so OpenRegister's
`SemanticTypeResolver` resolves the finance kinds to shillinq when it is
installed — following the live `Payee` → `ns#Vendor` precedent
(`lib/Settings/register.d/bookkeeping-accounts-payable-core.json`,
`configuration.implements`). Exactly ONE deployed (post-merge) schema per
kind MUST carry the marker, so resolution is deterministic without ambiguity
WARNs:

- `ARInvoice` implements `["https://openregister.app/ns#Invoice", "https://schema.org/Invoice"]`
  (NOT the quote-order-invoice `Invoice` schema — `ARInvoice` is the
  operational AR invoice: sub-ledger + GL materialisation, dunning, payment
  links, EN16931 invoice lines, existing notification rules).
- `Contract` implements `["https://openregister.app/ns#Contract"]` — the
  generic `contract-lifecycle-management` schema, and **only** that schema.
  `bookkeeping-ifrs15-revenue`'s revenue-recognition contract is named
  `RevenueContract` (`contracts-single-home`) precisely so it cannot be the
  second schema colliding on this slug; it carries no `ns#Contract` marker
  and is not a kind implementer.
- `SalesOrder` implements `["https://openregister.app/ns#SalesOrder", "https://schema.org/Order"]`.
- `Quote` implements `["https://openregister.app/ns#Quote"]` (so the
  quote → contract handoff also works shillinq-standalone; multiple
  installed providers of a SOURCE kind are acceptable per ADR-048).

The markers MUST be declared in a single ADR-037 overlay fragment (not by
editing the schemas' owning fragments), merged additively by
`SettingsService::deepMergeConfig()`.

@e2e exclude declarative register config; provider resolution is asserted server-side via the OR semantic-types API/unit tests, no UI surface

#### Scenario: ns#Invoice resolves to ARInvoice

- **GIVEN** shillinq is installed and its register imported
- **WHEN** the OR `SemanticTypeResolver` resolves
  `https://openregister.app/ns#Invoice`
- **THEN** it MUST return the `ARInvoice` schema, with no ambiguity WARN from
  a second shillinq schema implementing the same kind

@e2e exclude covered by tests/Unit/Settings/SemanticInvoiceConsumeFragmentTest.php::testExactlyOneSchemaImplementsEachKind (phpunit)

#### Scenario: ns#Contract resolves to Contract

- **GIVEN** shillinq is installed and `bookkeeping-ifrs15-revenue`'s
  contract schema has been renamed to `RevenueContract`
  (`contracts-single-home`)
- **WHEN** `https://openregister.app/ns#Contract` is resolved
- **THEN** it MUST return `contract-lifecycle-management`'s `Contract`
  schema with **no ambiguity WARN** — the schema is no longer a merge of two
  full definitions, it is the one definition that was always meant to answer
  this kind

@e2e exclude covered by tests/Unit/Settings/SemanticInvoiceConsumeFragmentTest.php::testExactlyOneSchemaImplementsEachKind (phpunit)

#### Scenario: Absent provider stays null-safe
@e2e exclude the resolver is OpenRegister's (ADR-048), not shillinq's: no code under lib/ resolves a semantic kind, so the null answer for an absent provider cannot be asserted in this repository. What this change adds is only the schema declarations, which tests/Unit/Settings/SemanticInvoiceConsumeFragmentTest.php asserts (phpunit); null-safe degradation belongs in OpenRegister's resolver tests

- **GIVEN** shillinq is not installed (or disabled)
- **WHEN** any of the four kinds is resolved
- **THEN** the resolver MUST return `null` (per ADR-048) and the referencing
  app MUST keep working with the field unfillable — this change MUST NOT
  introduce any construct that breaks that degradation

### Requirement: REQ-SIC-002 — Shillinq SHALL accept kind-keyed handoffs that land the quote → contract → AR-invoice chain

Shillinq MUST declare the handoff chain against the LANDED ADR-051 dialect
(OpenRegister `lib/Service/Handoff/`, verified at OR HEAD 2026-07-06), keyed
to canonical kind URIs — NEVER to concrete schema slugs or app ids:

- **Consume side (provider bindings)**: the implementing schemas MUST carry
  a complete `configuration.handoffContract` binding block — the landed
  consume-side dialect, mapping each kind-contract field name to an own
  property (validated by OR's `HandoffContractBindingValidator`; a schema
  implementing a kind WITHOUT a complete binding is not a handoff provider):
  - `Contract` binds `ns#Contract` (title→title,
    counterparty→counterpartyReference, currency→currency,
    totalAmount→totalContractValue, startDate→startDate, endDate→endDate,
    source→sourceQuoteReference).
  - `ARInvoice` binds `ns#Invoice` (counterparty→customerId,
    currency→currency, totalAmount→grossAmount, dueDate→dueDate,
    source→sourceContractReference).
  - `ns#SalesOrder` carries no kind contract at OR HEAD
    (`HandoffKindContracts`) — `SalesOrder` gets the ADR-048 marker only.
- **H1** (`quote-accepted-to-contract`): declared as an
  `x-openregister-handoff` emitter entry on shillinq's own `Quote` schema
  with `trigger: lifecycle:accepted` and `targetSemanticType: ns#Contract`,
  so the quote → contract handoff works shillinq-standalone; the
  pipelinq-side quote emitter is authored with the pipelinq produce change
  (no quote schema exists at pipelinq HEAD). The mapping keys are the
  `ns#Contract` kind-contract fields (all mandatory fields mapped, per OR's
  `HandoffAnnotationValidator`).
- **H2** (`contract-to-initial-invoice`): declared as an emitter entry on
  `Contract` with `targetSemanticType: ns#Invoice` and `trigger: manual`.
  The landed v1 dialect has NO condition grammar, so the originally intended
  auto-trigger "on transition to `active` when `direction = outbound` AND
  handoff provenance present" is not expressible — a `lifecycle:active`
  trigger would also draft AR invoices for inbound/purchase contracts.
  Manual is the narrowest safe scope; it MAY be upgraded to a conditional
  lifecycle trigger when the dialect grows conditions. Idempotency is
  likewise operator-gated: the v1 engine performs no correlation-id dedupe.
  Recurring billing MUST remain with `RecurringInvoiceProfile`
  (`recurring-invoicing.json`) — H2 creates only the initial invoice.

Field translation is exclusively contract-field → binding → own property
(the emitter never names a concrete target property); every bound own
property MUST exist on the merged schemas at HEAD. NOTE (runtime reality,
re-verified for this delta): once `contracts-single-home` lands,
`Contract`'s `required` list is CLM's own four fields only — the
`ns#Contract` handoff CREATE (H1) validates cleanly against it. The
remaining validation-failure risk this note originally described is
narrowed to `ARInvoice`'s `required` list, which still unions with
whatever full schema eventually merges under that slug (`ARInvoice`
union-merge debt, owned by whichever change consolidates `ARInvoice` into a
canonical `Invoice` — **not** `contracts-single-home`, and **not**, contrary
to the prior text of this note, `abstract-order-primitive`, whose scope is
the `Order`/`Subsidie`/`PurchaseOrder`/`DBA` family per its own design.md
and never mentions `Contract` or `ARInvoice`). H2 (`contract-to-initial-
invoice`) MAY still fail target validation until that separate debt is
resolved and/or an ADR-041 intake listener lands.

@e2e exclude cross-app backend handoff; asserted via OR-side integration tests of the semantic-object-handoff engine, no shillinq UI surface in this change

#### Scenario: Accepted pipelinq quote lands as a shillinq contract
@e2e exclude partly covered by tests/Unit/Settings/SemanticInvoiceConsumeFragmentTest.php::testHandoffRulesAreKeyedToKinds and ::testHandoffMappingsNeverSetALifecycleState (phpunit: the rule is declared on the quote kind and sets no lifecycle state); the handoff engine is OpenRegister's and runs only on a live pipelinq and shillinq pair, so the created Contract and its validation are not asserted in this repository

- **GIVEN** pipelinq and shillinq are installed and the OR handoff engine is
  live
- **WHEN** a pipelinq object whose schema implements `ns#Quote` reaches its
  accepted state
- **THEN** a shillinq `Contract` MUST be created via the kind-keyed H1 rule,
  populated per the declared mapping, in its initial lifecycle state,
  carrying provenance to the source quote, **and validation MUST pass using
  only `Contract`'s own `required` fields** (no longer blocked by a merged
  `required` list demanding IFRS-15 fields)

#### Scenario: Activated handed-off contract yields exactly one draft AR invoice
@e2e exclude partly covered by tests/Unit/Settings/SemanticInvoiceConsumeFragmentTest.php::testHandoffMappingsNeverSetALifecycleState (phpunit: the invoice rule maps no lifecycle state, so what it creates starts as draft); the manual trigger and the one-invoice boundary belong to OpenRegister's handoff engine and are not asserted in this repository

- **GIVEN** a shillinq `Contract` created by H1 (provenance present) with
  `direction = outbound` that has been activated
- **WHEN** the operator triggers the `contract-to-initial-invoice` handoff
  (manual trigger — the v1 dialect cannot condition an auto-trigger on
  direction/provenance)
- **THEN** ONE `ARInvoice` MUST be created in `draft` with provenance to the
  contract, subject to the separate, still-open `ARInvoice` union-merge
  debt noted above; the operator-gated manual trigger is the v1 idempotency
  boundary (the engine performs no correlation-id dedupe); recurring
  schedules are NOT created by this rule

#### Scenario: Handoff keys survive slug changes

- **GIVEN** the H1/H2 declarations
- **WHEN** they are inspected
- **THEN** they MUST reference kinds (`ns#Quote`, `ns#Contract`,
  `ns#Invoice`) and MUST NOT contain a pipelinq schema slug, a shillinq
  schema slug as a resolution key, or an app id as the routing key

@e2e exclude covered by tests/Unit/Settings/SemanticInvoiceConsumeFragmentTest.php::testHandoffRulesAreKeyedToKinds (phpunit)

### Requirement: REQ-SIC-003 — Handed-off objects SHALL carry provenance links back to their source objects

Shillinq MUST declare provenance pointer properties bound to the mandatory
kind-contract field `source`, so every handed-off object links back to what
produced it. Per the LANDED engine (verified at OR HEAD), uuid-level
provenance is written unconditionally by `HandoffService` as typed relations
(`handoff:<id>:originated-from` on the target, `…:handed-off-to` on the
source — the Related-widget surface) plus one immutable audit row per side
carrying sourceApp, source register/schema/uuid and the correlationId (ADR-041
envelope). The schema properties carry the in-data pointer:

- `Contract.sourceQuoteReference` — nullable string; scalar URN
  `shillinq:quote:<quoteNumber>` written by H1's `source` template mapping.
- `ARInvoice.sourceContractReference` — nullable string; scalar URN
  `shillinq:contract:<contractNumber>` written by H2's `source` template
  mapping.

The pointer is a scalar (not the `provenance`-expression envelope object)
because the notification created-filter grammar is scalar-only — objects
string-cast to `''`, which would make the REQ-SIC-005 condition dead config.
Emitters targeting these bindings MUST map `source` to a scalar pointer until
the filter grammar learns non-scalars, at which point the property MAY widen
to the envelope. Both properties MUST be nullable and additive
(operator-created contracts and invoices remain valid without them), and the
chain MUST degrade null-safe when the providing app is uninstalled later.

@e2e exclude additive schema properties + stored provenance; asserted via schema import + object round-trip checks, no UI change in this change

#### Scenario: Handed-off invoice links to its contract
@e2e exclude partly covered by tests/Unit/Settings/SemanticInvoiceConsumeFragmentTest.php::testDemoHandedOffInvoiceIsADraftLinkedToItsContract (phpunit: sourceContractReference holds the contract's pointer on the demo invoice); the engine-written relation entry and the audit trail's sourceApp and correlationId are written by OpenRegister and are not asserted in this repository

- **GIVEN** an `ARInvoice` created by H2
- **WHEN** the object is read
- **THEN** `sourceContractReference` MUST hold the scalar provenance pointer
  to the source Contract, the object's relations MUST carry the engine-written
  `handoff:contract-to-initial-invoice:originated-from` entry holding the
  source Contract's UUID, and the audit trail MUST identify sourceApp and the
  correlationId of the originating handoff chain

@e2e exclude the engine writes the relation and audit rows; the fragment half (the handoff's source template writes the pointer the invoice holds) is covered by tests/Unit/Settings/SemanticInvoiceConsumeFragmentTest.php::testHandedOffInvoiceHoldsTheContractPointerTheHandoffWrites (phpunit)

#### Scenario: Operator-created objects are unaffected

- **GIVEN** an operator creates an `ARInvoice` by hand
- **WHEN** it is validated
- **THEN** it MUST validate with `sourceContractReference` absent/null — the
  provenance properties MUST NOT be required

@e2e exclude covered by tests/Unit/Settings/SemanticInvoiceConsumeFragmentTest.php::testProvenancePointersAreBoundAndOptional (phpunit)

### Requirement: REQ-SIC-004 — Handed-off objects SHALL start in the schema's initial lifecycle state and never trigger accounting side effects on arrival

A handoff MUST create objects in the target schema's declared
`x-openregister-lifecycle.initialState` — `draft` for both `Contract`
(contract-lifecycle-management) and `ARInvoice`
(add-shillinq-bookkeeping-compliance) — and MUST NOT write any other state.
Since `ARInvoice`'s `issued` transition materialises a balanced GLTransaction
and runs the credit-limit check, arrival-in-draft guarantees no GL posting, no
credit decision and no dispatch happens without an operator advancing the
lifecycle.

@e2e exclude lifecycle placement is declarative register config; asserted via object-state checks after a handoff, no UI surface

#### Scenario: Handed-off AR invoice arrives as draft

- **GIVEN** H2 fires for an activated handed-off contract
- **WHEN** the `ARInvoice` is created
- **THEN** `lifecycleState` MUST be `draft`, no GLTransaction MUST have been
  materialised, and the invoice MUST NOT have been dispatched

@e2e exclude covered by tests/Unit/Settings/SemanticInvoiceConsumeFragmentTest.php::testHandoffMappingsNeverSetALifecycleState, ::testDemoHandedOffInvoiceIsADraftLinkedToItsContract (phpunit)

#### Scenario: Handoff cannot inject a non-initial state
@e2e exclude covered by tests/Unit/Settings/SemanticInvoiceConsumeFragmentTest.php::testHandoffMappingsNeverSetALifecycleState (phpunit: no handoff mapping sets lifecycleState or status, so what a rule creates starts in the schema's initial state)

- **GIVEN** a (malformed or malicious) handoff payload proposing
  `lifecycleState = issued`
- **WHEN** the acceptance rule processes it
- **THEN** the created object MUST still be in `draft` — the acceptance
  declaration maps no lifecycle field and the initial state is fixed by the
  schema's lifecycle declaration

### Requirement: REQ-SIC-005 — Finance operators SHALL be notified when a handed-off object arrives (ADR-031)

Shillinq MUST declare `x-openregister-notifications` rules (canonical dialect,
gate-18; bilingual nl/en subjects, metadata-only) on `Contract` and
`ARInvoice`: trigger `created` with the canonical created-filter
`{field: <provenance property>, operator: notIn, values: [""]}` — the landed
grammar's expression of "handoff provenance present" (scalar comparison;
absent property string-casts to `''` and does not fire) — recipients
`object-acl` (manage) plus the `shillinq-finance` group. The rules MUST live
under `components.schemas.<Schema>` in the overlay fragment (OR's
`ImportHandler` iterates `components.schemas` only). The pre-existing
misplaced `components.ARInvoice` block in `shillinq-notifications.json` MUST
be relocated under `components.schemas` in the same batch AND modernised to
the canonical dialect: it filtered on a non-existent `state` field (the
schema's lifecycle field is `lifecycleState`) and used a non-canonical
`{all: […]}` filter grammar with operators (`notIn`, `before`) the canonical
scheduled-filter grammar does not know — relocation alone would have left it
dead a second way.

@e2e exclude declarative notification rules; delivery is asserted via the OR notification engine's own tests + a manual NC bell check during verification

#### Scenario: Handed-off contract notifies the finance group
@e2e exclude covered by tests/Unit/Settings/SemanticInvoiceConsumeFragmentTest.php::testHandoffNotificationsGoToTheFinanceGroupOnlyWithProvenance (phpunit: the created-trigger rule sends to the shillinq-finance group with a nl and en subject that names the number and carries no amount)

- **GIVEN** the notification rules are imported
- **WHEN** H1 creates a `Contract` with `sourceQuoteReference` set
- **THEN** members of `shillinq-finance` MUST receive an NC notification whose
  subject (nl/en) names the contract number — metadata only, no amounts beyond
  the declared metadata fields

#### Scenario: Operator-created objects do not notify as handoffs
@e2e exclude covered by tests/Unit/Settings/SemanticInvoiceConsumeFragmentTest.php::testHandoffNotificationsGoToTheFinanceGroupOnlyWithProvenance (phpunit: the rule's filter requires the provenance pointer to hold a value, seen failing when the filter field is changed)

- **GIVEN** an operator creates a `Contract` without provenance
- **WHEN** the `created` trigger evaluates
- **THEN** the handoff-received rule MUST NOT fire (condition on the provenance
  property being present)

### Requirement: REQ-SIC-006 — The consume side SHALL survive the abstract-order-primitive consolidation without consumer-visible change

This change MUST NOT deepen the schema-dedup debt that BLOCKS
`abstract-order-primitive` (three colliding `Order` schemas, a triplicated
`Subsidie`, and the Invoice merge it names as its next template) and MUST
survive that consolidation:

- It MUST NOT declare any new `Order`-slug schema and MUST NOT add fields to
  the colliding `Order` declarations.
- All markers, handoff rules and provenance references MUST be keyed to kind
  URIs; the concrete schema a kind maps to is explicitly expected to change
  when the consolidation lands (e.g. `ARInvoice`/`Invoice` merging, `SalesOrder`
  folding into the Order primitive).
- All consume-side declarations MUST live in the single overlay fragment
  `semantic-invoice-consume.json`, so the consolidation moves the markers by
  re-pointing ONE file; kind-keyed consumers (pipelinq, the OR resolver, the
  handoff engine) MUST require no change.


#### Scenario: Consolidation re-points the marker, consumers unchanged
@e2e exclude describes a future schema merge that has not happened, so there is nothing to run; partly covered by tests/Unit/Settings/SemanticInvoiceConsumeFragmentTest.php::testHandoffRulesAreKeyedToKinds and ::testExactlyOneSchemaImplementsEachKind (phpunit: the handoff rules name kinds, never a schema slug or an app id, and exactly one schema implements each kind, so the marker can move to another schema without a consumer change). Re-test when the consolidation lands.


- **GIVEN** a future consolidation replaces `ARInvoice` with a merged canonical
  invoice schema
- **WHEN** the `implements: ns#Invoice` marker and the H2 target mapping are
  moved to the merged schema by editing only `semantic-invoice-consume.json`
- **THEN** pipelinq's kind-keyed references and the handoff chain MUST keep
  resolving with no change on the produce side

#### Scenario: No new Order-slug debt
@e2e exclude covered by tests/Unit/Settings/SubsidieOrderConsolidationSchemaTest.php::testTheSemanticInvoiceFragmentAddsNoOrderSlugDebt (phpunit)

- **GIVEN** the shipped fragment
- **WHEN** it is inspected
- **THEN** it MUST contain no `"slug": "Order"` declaration and no property
  additions to the `Order` schemas declared by `bookings-deposit-to-invoice.json`
