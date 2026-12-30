# shillinq-mcp-tool-surface Specification

## Purpose
TBD - created by archiving change shillinq-mcp-adoption. Update Purpose after archive.

## Requirements

### Requirement: REQ-MCP-001 — Derived CRUD tools MUST stay declarative on the schema; action tools MUST live in exactly one hand-written provider

The 26 coarse-CRUD read tools MUST remain derived by OpenRegister's
`SchemaDerivedToolProvider` from the `x-openregister-mcp` blocks in the
register fragments (ADR-037 key-union merge, ADR-063): the 24 of the 12
curated schemas in `lib/Settings/register.d/zzz-mcp-tool-surface.json`, and
the `HelpArticle` search and get that `platform-help-agent.json` declares for
the helper agent — no CRUD-shaped tool may be hand-written. Non-CRUD **action tools**
(verbs that traverse a shillinq service rather than reading/writing one
object) MUST live in a single hand-written provider
`OCA\Shillinq\Mcp\ShillinqToolProvider` implementing
`OCA\OpenRegister\Mcp\IMcpToolProvider`, registered under the container alias
`OCA\OpenRegister\Mcp\IMcpToolProvider::shillinq` (OpenRegister's per-app
discovery convention), with every tool id prefixed `shillinq.`. The provider
MUST follow the decidesk reference shape (`decidesk/lib/Mcp/`): a dispatcher
owning the catalogue, a per-object authorisation gate
(`McpAdministrationGate`, mirroring `McpMeetingGate`'s validate → load →
not_found → authorise ladder with bool-returning helpers never wrapped in
`catch(\Throwable)`), an `McpArgumentValidator`, and a scope resolver.
Exposure stays default-OFF: a schema without the dialect and an action without
a catalogue entry produce no tool.

#### Scenario: the derived read surface is unchanged
@e2e exclude covered by tests/Unit/Settings/McpDerivedToolSurfaceTest.php::testDerivedSurfaceIsReadOnlySearchAndGetPerSchema (phpunit: every exposed schema offers search and get, all scope read and readOnlyHint) and tests/Unit/Mcp/ShillinqToolProviderTest.php::testNoToolIsCrudShapedOrDeletesTheLedger (no provider tool is CRUD-shaped)

- **GIVEN** this change is deployed
- **WHEN** the MCP tool list is enumerated
- **THEN** the 26 `shillinq.{Schema}.{search|get}` derived tools still exist, all `scope: "read"` / `readOnlyHint: true`
- **AND** no CRUD-shaped duplicate of them exists in `ShillinqToolProvider`

#### Scenario: a CRUD-expressible tool is rejected from the provider
@e2e exclude covered by tests/Unit/Mcp/ShillinqToolProviderTest.php::testNoToolIsCrudShapedOrDeletesTheLedger (phpunit: no provider tool id has the shillinq.Schema.search|get|create|update|delete shape)

- **GIVEN** a proposed provider tool that merely searches or gets one schema's objects
- **WHEN** the change is reviewed
- **THEN** it MUST be moved to the `x-openregister-mcp` fragment instead of the provider

#### Scenario: hand-written beats derived on id collision
@e2e exclude spec drift, no test in this repo: the self-suppression lives in OpenRegister's `SchemaDerivedToolProvider`, and today no fragment declares a verb whose derived id collides with a provider tool id (the scenario is about a future fragment), so shillinq has nothing to assert until one does


- **GIVEN** a future fragment declares a verb whose derived id collides with a provider tool id
- **WHEN** `SchemaDerivedToolProvider` builds shillinq's derived tools
- **THEN** it self-suppresses the colliding derived duplicate (hand-written > derived)

### Requirement: REQ-MCP-002 — The exposed surface MUST be limited to the 12 curated schemas, and every declared `search` filter MUST be a real property of its schema

Exactly **12** of shillinq's 482 unique schema slugs MUST carry the dialect: `ARInvoice`,
`SupplierInvoice`, `CustomerMaster`, `Payment`, `Account`, `GLTransaction`, `UrenRegistratie`,
`ExpenseClaimEntry`, `Project`, `VatReturn`, `TrialBalance`, `BankStatement`. Each MUST declare
`enabled: true` and a `tools` map containing **only** `search` and `get`. Each verb MUST carry
agent-facing `description` prose that states what the tool returns and when to reach for it,
plus `scope: "read"` and `readOnlyHint: true`. Each `search` MUST declare a `filters` list in
which **every entry is a real property of that schema** (the union of its properties across
every fragment that defines it) — OpenRegister's `McpAnnotationValidator` rejects an unknown
filter and a single bad filter fails the whole register import. No other schema may carry the
dialect without an explicit spec change that argues against the categorised exclusion
rationale in `design.md`.

#### Scenario: the derived surface is 24 read tools and nothing else
@e2e exclude covered by tests/Unit/Settings/McpDerivedToolSurfaceTest.php::testDerivedSurfaceIsReadOnlySearchAndGetPerSchema (phpunit: 26 tools in all, the 24 of the 12 curated schemas plus the two HelpArticle reads, every one read-only)
- **GIVEN** OpenRegister's derived-tool engine is deployed
- **WHEN** the MCP tool list is enumerated
- **THEN** exactly 24 shillinq tools exist (12 schemas x `search` + `get`)
- **AND** every one of them is `readOnlyHint: true` and `scope: "read"`

#### Scenario: an unknown search filter fails the import rather than shipping
@e2e exclude covered by tests/Unit/Settings/McpDerivedToolSurfaceTest.php::testEverySearchFilterIsADeclaredProperty (phpunit: every declared search filter is a property of its schema, so a bad one turns the test red before the import can)
- **GIVEN** a `search.filters` entry that is not a property of its schema
- **WHEN** the register is imported
- **THEN** `McpAnnotationValidator` rejects the schema and the import fails loudly
- **AND** no partially-valid tool surface is published

#### Scenario: a non-curated schema produces no tools
@e2e exclude covered by tests/Unit/Settings/McpDerivedToolSurfaceTest.php::testNonCuratedSchemasExposeNoTool (phpunit: GLLine, XBRLMapping and MatchingRule carry no MCP block)
- **GIVEN** a schema in the OFF list (e.g. `GLLine`, `Employee`, `XBRLMapping`, `MatchingRule`)
- **WHEN** the MCP tool list is enumerated
- **THEN** no `shillinq.{that-schema}.{verb}` tool exists

@e2e exclude covered by tests/Unit/Mcp/McpDerivedReadSurfaceFragmentTest.php::testLedgerCannotBeDeletedFromAndOffSchemasStayOff (phpunit)

### Requirement: REQ-MCP-003 — Write tools MUST be exposed only under hermiq's default-deny scope×reach grant model; BSN- and credential-bearing schemas stay excluded outright

The blanket refusal of write verbs is lifted **only because** the two platform
capabilities it named as prerequisites now exist in hermiq: agent-principal
attribution with a per-invocation audit record, and a human-in-the-loop
approval gate, fronted by a **default-deny** grant matrix (OpenRegister's
`ToolGrantResolver::requiresGrant()` over the agent's grants; hermiq's
`ActionAuthService` is its controller action RBAC, not this matrix) keyed on
each tool's declared `scope` (`read`/`create`/`update`/`delete`) and `reach`
(`ToolReachResolver::REACH_SELF/USER/INSTANCE/EXTERNAL`). Accordingly:

- Every write tool MUST declare `scope` and `reach`; a write tool without both
  annotations MUST NOT be published.
- Every read tool MUST declare reach `user`. OpenRegister infers a reach only
  for a derived `search`/`get` id and resolves any other undeclared reach to
  `external`, which would make a read such as `period_close.status` need a
  grant.
- Writes remain **default-deny**: absent an explicit per-agent grant, every
  write tool invocation fails.
- Tools with `reach: external` (Digipoort, Peppol, SEPA, dunning dispatch) and
  `reach: instance` writes (approvals, period close, write-off) MUST be
  gateable by hermiq's human-approval step.
- Every provider invocation — read, write, or failed — MUST write one
  immutable audit record (parity with the derived provider's
  `AuditTrailMapper::createToolInvocationEntry` behaviour), so agent action is
  always distinguishable from human action.
- `GLTransaction` MUST still have no delete tool of any kind; corrections are
  postings, not deletions. The only `delete`-scope tool is
  `shillinq.vat_return.destroy`, which is valid solely for non-submitted
  returns (the same constraint `VATReturnController::destroy()` enforces).
- Unchanged and absolute: no schema bearing credential material
  (`WidgetAccessKey.apiKeyHash`, `ConfirmationToken.tokenString`) or
  special-category PII (`Employee.bsn`, `Werknemer.bsn`, `IBAangifte.bsn`,
  `IB47Record.ontvangerBSN`) may be reached through any shillinq tool — read
  or write, derived or hand-written.

#### Scenario: an ungranted write is refused by default

- **GIVEN** an agent with no explicit grant for `shillinq.dunning.execute_run`
- **WHEN** it invokes the tool
- **THEN** hermiq's default-deny matrix refuses the invocation
- **AND** the refusal is recorded in the audit trail attributed to the agent principal
@e2e exclude the shillinq side is covered by tests/Unit/Mcp/ShillinqToolProviderTest.php::testGatedWritesDeclareTheScopeAndReachTheGrantMatrixKeysOn (phpunit: `shillinq.dunning.execute_run` is a write declared `update`/`external`, so the grant matrix keys on it); the refusal and its audit record are hermiq's and OpenRegister's, asserted in those apps

#### Scenario: an external-reach write requires human approval

- **GIVEN** an agent granted `shillinq.vat_return.submit` (`scope: update`, `reach: external`)
- **AND** the organisation's hermiq guardrail policy classifies that tool `confirm` (a granted call is otherwise dispatched; the gate is the policy's to switch on)
- **WHEN** it invokes the tool
- **THEN** the invocation MUST pass hermiq's human-approval gate before `VATReturnController::submit()`'s service path runs
- **AND** without approval nothing reaches Digipoort
@e2e exclude the shillinq side is covered by tests/Unit/Mcp/ShillinqToolProviderTest.php::testGatedWritesDeclareTheScopeAndReachTheGrantMatrixKeysOn (phpunit: `shillinq.vat_return.submit` is declared `update`/`external`, the reach the approval gate keys on); the gate itself and the policy that switches it on are hermiq's

#### Scenario: the ledger still cannot be deleted from
@e2e exclude covered by tests/Unit/Settings/McpDerivedToolSurfaceTest.php::testLedgerHasNoWriteOrDeleteTool and tests/Unit/Mcp/ShillinqToolProviderTest.php::testNoToolIsCrudShapedOrDeletesTheLedger (phpunit: GLTransaction exposes only search and get, and no provider tool targets gl_transaction)

- **WHEN** the MCP tool list is enumerated
- **THEN** no `shillinq.*` tool with `scope: delete` targets `GLTransaction`
- **AND** no BSN- or credential-bearing schema is reachable through any tool

@e2e exclude covered by tests/Unit/Mcp/McpDerivedReadSurfaceFragmentTest.php::testLedgerCannotBeDeletedFromAndOffSchemasStayOff, ::testEveryDeclaredToolIsReadOnly for the derived tools, and tests/Unit/Mcp/ShillinqToolProviderTest.php::testNoToolIsCrudShapedOrDeletesTheLedger for the hand-written ones (phpunit); the no-BSN clause is not asserted

### Requirement: REQ-MCP-004 — The provider SHALL cover every user action, one tool per action, reads separated from writes

`ShillinqToolProvider` SHALL expose one tool per real user action enumerated
from `lib/Controller/` + `lib/Service/`, delegating to the same service path
as the controller action, in the caller's ambient Nextcloud session (no
impersonation — RBAC identical to REST). The initial catalogue, grounded
action-by-action:

| Tool id | Backing action | scope | reach |
|---|---|---|---|
| `shillinq.invoice.draft` | `InvoiceApiController::generate()` / `InvoiceGenerationService` | create | user |
| `shillinq.invoice.issue` | `InvoiceApiController::post()` (sequential numbering) | update | instance |
| `shillinq.invoice.render_pdf` | `InvoiceApiController::pdf()` / `InvoicePdfGenerator` | read | user |
| `shillinq.invoice.send_einvoice` | `ARInvoiceEInvoiceController` (UBL/Peppol dispatch) | update | external |
| `shillinq.recurring_invoice.generate` | `RecurringInvoiceGenerator` | create | user |
| `shillinq.recurring_invoice.decide_held_period` | `RecurringInvoiceGenerator::decideHeldPeriod()` | update | user |
| `shillinq.dunning.dossier` | `DunningController::dossier()` | read | user |
| `shillinq.dunning.execute_run` | `DunningController::executeRun()` / `DunningRunService` | update | external |
| `shillinq.dunning.pause` / `shillinq.dunning.resume` | `DunningController::pause()` / `resumePause()` | update | user |
| `shillinq.dunning.write_off` | `DunningController::writeOff()` | update | instance |
| `shillinq.payment_run.export_sepa` | `PaymentRunController::export()` | update | external |
| `shillinq.payment_run.reconcile` | `PaymentRunController::reconcile()` | update | user |
| `shillinq.bank_statement.import` | `BankStatementImportController::import()` | create | user |
| `shillinq.bank_reconciliation.resolve` | `ReconciliationResolutionController::resolve()` / `bulkResolve()` | update | user |
| `shillinq.vat_return.create` | `VATReturnController::create()` / `VATReturnService` | create | user |
| `shillinq.vat_return.rebase` | `VATReturnController::rebase()` | update | user |
| `shillinq.vat_return.submit` | `VATReturnController::submit()` (Digipoort) | update | external |
| `shillinq.vat_return.destroy` | `VATReturnController::destroy()` (non-submitted only) | delete | user |
| `shillinq.receipt.book` | receipt-extraction consume flow (`Receipt` + `claimId` link) | create | user |
| `shillinq.expense_claim.approve` | `ExpenseClaimEntry.approvalState` transition | update | instance |
| `shillinq.requisition.create` / `shillinq.requisition.submit` | `RequisitionController::create()` / `submit()` | create / update | user |
| `shillinq.requisition.decide` | `RequisitionController::approve()` / `reject()` | update | instance |
| `shillinq.requisition.convert` | `RequisitionController::convert()` / `RequisitionConversionService` | create | instance |
| `shillinq.purchase_order.decide` | `PurchaseOrderApprovalController::decide()` | update | instance |
| `shillinq.period_close.status` | `PeriodCloseController::show()` / `aiFlags()` | read | user |
| `shillinq.period_close.start` / `shillinq.period_close.close` / `shillinq.period_close.reopen` | `PeriodCloseController::startClose()` / `close()` / `reopen()` | update | instance |
| `shillinq.hours.book` | `TimeIntakeService` (`UrenRegistratie`) | create | self |

Read tools MUST carry `readOnlyHint: true` and MUST NOT share a tool id
namespace entry with a write; a new controller action added later without a
catalogue entry (or a recorded exclusion rationale) is a spec violation.

#### Scenario: an action tool runs the same guards as its REST twin
@e2e exclude covered in part by tests/Unit/Mcp/McpRequisitionToolsTest.php::testEveryActionAgreesWithTheController (phpunit: for submit, approve, reject and convert, the tool and the REST controller reach the same outcome for a signed-out caller, an inaccessible administration and a service refusal); the scenario's purchase-order tool `shillinq.purchase_order.decide` has no such parity test, and the audit record on a refusal is not asserted


- **GIVEN** a caller lacking approval rights on a purchase order
- **WHEN** the agent invokes `shillinq.purchase_order.decide` for that PO
- **THEN** `McpAdministrationGate` refuses exactly where `PurchaseOrderApprovalController::decide()` would
- **AND** the refusal produces an audit record, not a silent skip

#### Scenario: every catalogue write carries both grant axes
@e2e exclude covered by tests/Unit/Mcp/ShillinqToolProviderTest.php::testEveryToolDeclaresItsGrantAxes (phpunit: every tool declares scope and reach, reads are readOnlyHint true and writes false)

- **WHEN** `ShillinqToolProvider::getTools()` is enumerated
- **THEN** every non-read tool declares both `scope` and `reach`
- **AND** every read tool declares `readOnlyHint: true`

#### Scenario: a new action cannot ship untooled silently
@e2e exclude a verification rule for reviewers, not behaviour: no code runs when a controller action is added, and no test lists the public actions against the catalogue, so only the review of a PR can check it


- **GIVEN** a PR adding a new public controller action
- **WHEN** the change is verified against this spec
- **THEN** the action has a catalogue tool OR a recorded exclusion rationale in this spec

### Requirement: REQ-MCP-005 — A user SHALL be able to command shillinq from chat, with agent-facing descriptions carrying the routing knowledge

Every tool description SHALL be agent-facing prose stating what the tool does
and when to reach for it (the style already used in
`zzz-mcp-tool-surface.json`, e.g. ARInvoice search: "Use for 'which invoices
are overdue?'"), so a chat model can route a natural-language command to the
right tool without shillinq-specific prompting. The surface MUST serve both
OpenRegister MCP surfaces (JSON-RPC + chat `ToolRegistry`/`McpProviderBridge`).

#### Scenario: "what invoices are overdue?" needs no write grant

- **GIVEN** a user asking an agent "what invoices are overdue?"
- **WHEN** the agent routes via tool descriptions
- **THEN** it answers with the derived `shillinq.ARInvoice.search` read tool (amountDue/dunning live there)
- **AND** no write grant, approval, or provider tool is involved
@e2e exclude covered by tests/Unit/Settings/McpDerivedToolSurfaceTest.php::testTheOverdueInvoiceQuestionIsAnsweredByAReadOnlyDerivedSearch (phpunit: ARInvoice exposes a derived search scoped `read` and read-only); the agent's routing by tool description is not asserted

#### Scenario: "book this receipt" is a granted create with a visible trail
@e2e exclude covered by tests/Unit/Mcp/McpExpenseToolsTest.php::testAReceiptIsBookedOnTheClaimThroughTheConsumeFlow (phpunit: a `Receipt` is committed with `claimId` through the consume flow), tests/Unit/Mcp/ShillinqToolProviderTest.php (the tool is catalogued as a `create` with reach `user`) and tests/Unit/Mcp/McpInvocationAuditTest.php::testTheRecorderIsResolvedThoughTheAppContainerDeniesHavingIt (the call is recorded); that the audit entry is under the agent principal is OpenRegister's, not asserted here


- **GIVEN** a user telling an agent "book this receipt against my open expense claim", and the agent holding a `create`/`user` grant for `shillinq.receipt.book`
- **WHEN** the agent invokes the tool with the receipt image reference
- **THEN** a `Receipt` object is created and linked via `claimId` through the same consume flow the UI uses
- **AND** the invocation is audit-recorded under the agent principal

#### Scenario: "submit the Q2 BTW return" pauses for a human
@e2e exclude covered in part by tests/Unit/Mcp/McpVatReturnToolsTest.php::testCreateRunsTheService and ::testSubmitRefusesExactlyWhereTheControllerDoes (phpunit: create runs the service, submit runs it only where the controller would), and tests/Unit/Mcp/ShillinqToolProviderTest.php (`shillinq.vat_return.submit` is declared reach `external`); the pause until a person approves is hermiq's human-approval gate and cannot be asserted from shillinq


- **GIVEN** a user instructing an agent to prepare and submit the Q2 VAT return
- **WHEN** the agent invokes `shillinq.vat_return.create` (granted) and then `shillinq.vat_return.submit`
- **THEN** the create proceeds under its grant, and the submit — `reach: external` — halts at hermiq's human-approval gate until the user approves
- **AND** upon approval the return is submitted and `VatReturn.state`/`submittedAt` update as if filed from the UI

### Requirement: The user guide is held as help articles (REQ-PHA-001)

Shillinq SHALL keep a `HelpArticle` per user guide page, seeded from the
app's `docs/` on install and upgrade, with its documentation link and the
manifest page ids it explains, and SHALL leave unchanged articles untouched.

#### Scenario: An upgrade refreshes a changed article
@e2e exclude a repair step that runs on upgrade with no screen of its own; covered by phpunit tests/Unit/Repair/SeedHelpArticlesTest.php::testNewChangedAndUnchangedFiles (the changed article is saved by its uuid, the unchanged one is left alone).

- GIVEN the article "Periode afsluiten" and a new app version whose markdown for it changed
- WHEN the upgrade runs
- THEN the article's body is the new text and other articles keep their version

### Requirement: A shillinq helper agent is offered to hermiq (REQ-PHA-002)

When hermiq is installed, shillinq SHALL offer a "Shillinq helper" agent
template that searches only help articles, uses shillinq's read tools, and
answers with the documentation link of the article it used.

#### Scenario: An administrator adds the helper

- GIVEN hermiq installed next to shillinq
- WHEN an administrator opens hermiq's agent templates
- THEN "Shillinq helper" is listed and can be instantiated

### Requirement: The helper answers for the page the user is on (REQ-PHA-003)

The helper SHALL prefer articles whose page ids include the page the user
asks from.

#### Scenario: A bookkeeper asks on the period close page

- GIVEN a bookkeeper on the period close detail page with the shillinq helper chosen in the companion
- WHEN they ask "hoe sluit ik september af?"
- THEN the answer gives the steps from "Periode afsluiten" and links to its documentation page
