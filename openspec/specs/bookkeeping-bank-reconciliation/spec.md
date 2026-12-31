---
status: done
---

# Spec: bookkeeping-bank-reconciliation

**Status:** proposed
**Scope:** shillinq
**Tier:** T2 (compliance + operations)
**Depends on:** `../add-shillinq-bookkeeping-foundation/specs/bookkeeping-general-ledger/spec.md` (T1 GL),
`./bookkeeping-document-attachment-integration/spec.md` (docudesk FK contract for statement archival)

## Purpose

This specification defines the requirements for bookkeeping bank reconciliation in the Shillinq Nextcloud accounting application, establishing the data model, behaviour and acceptance scenarios for this capability.


## Requirements

### REQ-BR-001: Bank reconciliation SHALL be declared as `BankStatement` + `BankStatementLine` + `ReconciliationMatch` + `MatchingRule` registers, not parallel storage

Bank reconciliation MUST be expressed as four new registers in
`lib/Settings/shillinq_register.json` per ADR-024:

- `BankStatement` — per-import header (bank account, period
  covered, opening + closing balance, source file URI to
  docudesk).
- `BankStatementLine` — per-transaction row (date, counterparty,
  amount, reference, raw description).
- `MatchingRule` — operator-authored rule declaring predicates
  for auto-matching against AP / AR / other.
- `ReconciliationMatch` — produced match record linking one or
  more `BankStatementLine` to one or more
  `APInvoice` / `ARInvoice` / `GLTransaction`.

No custom database tables. Per ADR-022, all four consume OR's
audit-trail-immutable abstraction.

#### Scenario: Reviewer confirms no parallel bank-rec storage
@e2e exclude a static register/schema or code-shape rule with no runtime behaviour in the page

- **GIVEN** the shillinq codebase
- **WHEN** scanned for `lib/Db/` Mapper classes naming
  `bank_statement`, `bank_line`, `reconciliation_*`, or
  `match_rule`
- **THEN** no such classes SHALL exist.

#### Scenario: All four registers carry audit-on
@e2e exclude a static register/schema or code-shape rule with no runtime behaviour in the page

- **GIVEN** `lib/Settings/shillinq_register.json`
- **WHEN** the four bank-rec schemas are inspected
- **THEN** each MUST carry `x-openregister-audit: true` per
  REQ-AT-001.

### REQ-BR-002: Bank statement import SHALL accept CAMT.053, MT940, and manual CSV upload; live PSD2 connectors are T4

The `BankStatement` register MUST support import from three
sources:

| Format | File extension | Mechanism |
|---|---|---|
| CAMT.053 (ISO 20022) | `.xml` | Operator uploads via the manifest's "Import statement" action; the file is parsed by the `bankStatementParse` calculation per REQ-BR-003 |
| MT940 (SWIFT) | `.sta` / `.txt` / `.940` | Same upload path; parsed by the same calculation |
| Manual CSV | `.csv` | Operator uploads a CSV matching the documented column shape (`date, counterparty, amount, reference, description`); parsed directly |

The original uploaded file MUST be archived via docudesk per the
`bookkeeping-document-attachment-integration` contract — the
`BankStatement.sourceDocumentUri` field carries the docudesk URI.

PSD2 live-feed connectors (auto-import on bank webhook, real-time
balance polling) are **explicitly deferred to T4**. T2 declares
the registers + import flow only.

#### Scenario: CAMT.053 import produces a BankStatement + lines
<!-- @e2e exclude covered in part by tests/Unit/Scenario/BookkeepingBankReconciliationStatementFormatsScenariosTest.php::testCamt053ProducesOneSignedLinePerTransaction (phpunit) — a CAMT.053 file of 25 transactions parses to 25 lines with their value dates and signed amounts. Not asserted here: the stored BankStatement with its header fields and the archived XML in sourceDocumentUri -->

- **GIVEN** a valid CAMT.053 XML file containing 25 transactions
- **WHEN** an operator uploads it via the manifest's "Import
  statement" action
- **THEN** one `BankStatement` MUST be created with the
  statement-header fields populated; **AND** 25
  `BankStatementLine` records MUST be created against it;
  **AND** the original XML MUST be archived to docudesk and the
  URI persisted in `sourceDocumentUri`.

#### Scenario: MT940 import produces equivalent output
<!-- @e2e exclude covered by tests/Unit/Scenario/BookkeepingBankReconciliationStatementFormatsScenariosTest.php::testMt940ParsesToTheSameLinesAsCamt053 (phpunit) -->

- **GIVEN** an MT940 statement covering the same 25 transactions
- **WHEN** the operator uploads it
- **THEN** the resulting `BankStatement` + `BankStatementLine`
  records MUST be functionally equivalent to the CAMT.053 case
  (same line count, same amounts, same dates).

#### Scenario: T2 does not auto-import via PSD2 webhook
@e2e exclude a background event, listener, job or outbound delivery with no screen of its own

- **GIVEN** T2 is live
- **WHEN** scanned for `lib/Controller/*Psd2*.php`,
  `lib/Service/*Psd2*.php`, or `appinfo/routes.php` entries
  matching `/psd2/webhook`
- **THEN** no such files or routes SHALL exist (T4 will add them).

### REQ-BR-003: CAMT.053 / MT940 parsing SHALL be declarative (`x-openregister-calculations`) when OR supports structured-text parsing; otherwise a single-method PHP guard per ADR-031 exception

The bank-statement parser MUST be expressed as an
`x-openregister-calculations` field consuming the uploaded file
and emitting structured `BankStatementLine` records, IF OR's
calculation extension supports XML / structured-text parsing.

If OR's calculation extension does NOT yet support the required
parsing primitives, the shape-neutral fallback per ADR-031
exception is a single-method
`OCA\Shillinq\Lifecycle\StatementParser` called *by* the
calculation engine (single method `parse(string $contents, string
$format): array`, ~50 LOC, no state, no orchestration).

The choice is documented in `bookkeeping-bank-reconciliation/design.md`
discovery. The spec is shape-neutral.

#### Scenario: Reviewer confirms parser shape
@e2e exclude a server-side rule (computation, validation, authorisation or storage) with no screen of its own

- **GIVEN** the shillinq codebase
- **WHEN** scanned
- **THEN** EITHER a `x-openregister-calculations` declaration
  referencing the parse function MUST exist in the register file,
  OR a single-method `StatementParser` MUST exist with an
  ADR-031-exception annotation in its file header; not both.

#### Scenario: Parser handles a CAMT.053 statement with 25 transactions
@e2e exclude a server-side rule (computation, validation, authorisation or storage) with no screen of its own

- **GIVEN** a valid CAMT.053 file
- **WHEN** the parser runs against it
- **THEN** the result MUST be an array of 25 records each with
  `{date, counterparty, amount, reference, description}`;
  amount signs MUST be preserved (debits negative, credits
  positive per CAMT convention).

### REQ-BR-004: `MatchingRule` SHALL declare match predicates as schema metadata; rule evaluation is an aggregation, not a service

`MatchingRule` MUST be a register declaring rule predicates as
schema metadata consumed by an
`x-openregister-aggregations` query that emits candidate
`ReconciliationMatch` records. No `MatchingService.php`,
`RuleEngine.php`, or similar PHP service. Per ADR-031.

Each rule MUST declare:

| Field | Type | Required | Purpose |
|---|---|---|---|
| `ruleName` | string | Yes | Human-readable name |
| `priority` | integer | Yes | Lower = earlier evaluation |
| `targetType` | enum | Yes | One of `ap-invoice`, `ar-invoice`, `gl-transaction`, `customer`, `vendor` |
| `predicates` | array of object | Yes | List of predicate objects (per REQ-BR-005) |
| `autoConfirm` | boolean | Yes (default false) | If true, matches are auto-confirmed; else operator-confirmed |
| `administrationId` | string | Yes | FK to administration |
| `lifecycleState` | enum | Yes | One of `active`, `disabled`, `archived` |

#### Scenario: Reviewer confirms no rule-engine service
@e2e exclude a static register/schema or code-shape rule with no runtime behaviour in the page

- **GIVEN** the shillinq codebase
- **WHEN** scanned for `lib/Service/*Match*.php`,
  `lib/Service/*RuleEngine*.php`, `lib/Service/*Reconcil*.php`
- **THEN** no such files SHALL exist.

#### Scenario: Reordering rules by priority changes match precedence
@e2e exclude a server-side rule (computation, validation, authorisation or storage) with no screen of its own

- **GIVEN** two rules both targeting `ar-invoice` — rule A with
  `priority: 10`, rule B with `priority: 20`
- **WHEN** a bank line could match both
- **THEN** rule A's match MUST be emitted; rule B MUST NOT
  produce a duplicate match for the same line.

### REQ-BR-005: Predicates SHALL include exact-amount, amount-range, reference-match, counterparty-fuzzy, date-window, and counterparty-iban; a rule MAY declare a target GL account

The system SHALL satisfy this requirement: Predicates SHALL include exact-amount, amount-range, reference-match, counterparty-fuzzy, date-window, and counterparty-iban.

The supported predicate shapes (extensible in later tiers) MUST include:

| Predicate | Shape | Semantics |
|---|---|---|
| `exact-amount` | `{op: "exact-amount", amount: <number>}` | `abs(line.amount)` equals the predicate amount to the cent |
| `amount-range` | `{op: "amount-range", min: <n>, max: <n>}` | `abs(line.amount)` within range |
| `reference-match` | `{op: "reference-match", pattern: "<regex>"}` | Line reference (or narrative) matches the regex; an invalid regex fails closed |
| `counterparty-fuzzy` | `{op: "counterparty-fuzzy", name: "<string>", threshold: <0-1>}` | Normalised Levenshtein similarity on `counterpartyName` ≥ threshold |
| `counterparty-iban` | `{op: "counterparty-iban", iban: "<IBAN>"}` | Case-insensitive exact equality on `counterpartyIban` |
| `date-window` | `{op: "date-window", days: <integer>}` | Line date within N days of the target/anchor date; INDETERMINATE (never a match on its own) when no anchor is available |

Predicates in the same rule MUST be combined with logical AND.
Cross-rule combinations are handled by REQ-BR-004's priority
ordering. A `MatchingRule` MAY additionally declare an optional
`targetGlAccount` string — the GL account a matched line is
categorised to (used with `targetType: gl-transaction`). The
`counterparty-iban` op and `targetGlAccount` field are additive and
non-breaking; rules without them behave exactly as before.

#### Scenario: Exact-amount + reference-match rule matches an AR invoice
@e2e exclude a server-side rule (computation, validation, authorisation or storage) with no screen of its own

- **GIVEN** an AR invoice for €500 with `invoiceNumber:
  INV-C-2026-0001` and a bank line of €500 with reference
  containing `INV-C-2026-0001`
- **AND** a `MatchingRule` with predicates `[{op:
  "exact-amount", amount: 500}, {op: "reference-match", pattern:
  "INV-C-2026-0001"}]`
- **WHEN** the matching aggregation runs
- **THEN** a `ReconciliationMatch` MUST be emitted linking the
  bank line to the AR invoice.

#### Scenario: Counterparty fuzzy match handles typos
@e2e exclude a server-side rule (computation, validation, authorisation or storage) with no screen of its own

- **GIVEN** a `MatchingRule` with `counterparty-fuzzy:
  {name: "Acme BV", threshold: 0.85}`
- **AND** a bank line with counterparty `"Acme B.V."` (similarity
  0.91)
- **WHEN** the aggregation runs
- **THEN** a candidate match MUST be emitted; **AND** because
  `autoConfirm` is `false`, the operator MUST confirm before the
  match is finalised per REQ-BR-006.

### REQ-BR-006: Confirmed matches SHALL emit lifecycle events that AP/AR consume to transition `posted → paid` (or `partially-paid`)

The system SHALL satisfy this requirement: Confirmed matches SHALL emit lifecycle events that AP/AR consume to transition `posted → paid` (or `partially-paid`).

When a `ReconciliationMatch` is confirmed (either auto via
`autoConfirm: true` or operator-confirmed via UI), the match
engine MUST emit a CloudEvent (or OR-native equivalent) that the
matched AP/AR invoice's lifecycle consumes per REQ-AP-008 /
REQ-AR-007. No shillinq matcher service forwards the event;
declarative emission is OR's responsibility.

Partial matches (bank line amount < invoice total) MUST emit an
event tagged `partial: true`; AP/AR specs transition to
`partially-paid` (AR) or remain `posted` with a partial-payment
audit event (AP) per their respective REQ-*-004/008/007.

Multi-line matches (one bank line covering multiple invoices, or
multiple bank lines covering one invoice) MUST be supported — the
`ReconciliationMatch` schema MUST carry `bankLineRefs: array<string>`
and `targetRefs: array<string>` with N×M cardinality.

#### Scenario: Auto-confirmed match marks invoice paid
@e2e exclude a server-side rule (computation, validation, authorisation or storage) with no screen of its own

- **GIVEN** a `MatchingRule` with `autoConfirm: true`
- **AND** a candidate match is emitted per REQ-BR-005
- **WHEN** the matching aggregation runs
- **THEN** the `ReconciliationMatch` MUST be created with
  `confirmedAt` set; **AND** the matched AR invoice MUST
  transition to `paid` per REQ-AR-007.

#### Scenario: Operator-confirmed match marks invoice paid

- **GIVEN** an unconfirmed candidate `ReconciliationMatch`
- **WHEN** the operator opens the bank-rec detail page and
  confirms the match
- **THEN** the match MUST be confirmed; **AND** the matched
  invoice MUST transition per REQ-AP-008 / REQ-AR-007.

#### Scenario: Multi-line aggregate match

- **GIVEN** three bank lines of €100, €200, €700 with the same
  customer reference and an AR invoice for €1 000 from the same
  customer
- **WHEN** an operator manually creates a `ReconciliationMatch`
  with `bankLineRefs: [line1, line2, line3]` and `targetRefs: [invoice1]`
- **THEN** the match MUST be confirmed; **AND** the AR invoice
  MUST transition to `paid`.

### REQ-BR-007: Unmatched lines SHALL route to a designated suspense account; the assignment is a lifecycle action, not a service

The administration MUST designate exactly one `Account` (or one
per bank account) as the "bank reconciliation suspense account"
— per T1 REQ-CoA-009's closing-account pattern, declared either
by an additive `isSuspenseAccount` boolean on T1's `Account`
schema or by an administration-settings field. The choice is
documented in `bookkeeping-bank-reconciliation/design.md`
discovery; the spec is shape-neutral.

When the operator marks a `BankStatementLine` as "unmatched and
final" (no more matching attempts), the line's lifecycle action
MUST materialise a `GLTransaction` debiting (or crediting,
depending on the bank line's sign) the suspense account against
the bank account's GL account. The materialisation is declarative
per the same T1 REQ-JE-007 pattern, not a PHP service.

The suspense balance is itself reportable through trial balance
(per REQ-TB-001); a non-zero suspense balance is a follow-up flag
the administration tracks until resolved.

#### Scenario: Marking a line unmatched posts to suspense
@e2e exclude a server-side rule (computation, validation, authorisation or storage) with no screen of its own

- **GIVEN** a `BankStatementLine` of €50 credit (incoming) that
  the operator marks "unmatched final"
- **WHEN** the lifecycle action fires
- **THEN** a balanced `GLTransaction` MUST be materialised
  debiting the bank-account GL (€50) and crediting the
  designated suspense account (€50); **AND** the line MUST be
  marked `routed-to-suspense`.

#### Scenario: Suspense balance is visible in trial balance
<!-- @e2e exclude covered in part by tests/Unit/Scenario/BankReconciliationSuspenseScenarioTest.php::testFiveLinesRoutedToSuspenseCloseTheSuspenseAccountAtTwoHundredFifty (phpunit) — the register designates the suspense account with isSuspenseAccount, and five routed lines totalling 250 close it at 250 in the trial balance arithmetic. Not asserted here: the outstanding-suspense indicator in the bank-rec screen -->

- **GIVEN** five unmatched lines totalling €250 routed to the
  suspense account over a period
- **WHEN** the period's trial balance is requested per REQ-TB-002
- **THEN** the suspense account row MUST show a €250 closing
  balance; **AND** the auditor MUST see this flagged via the
  bank-rec UI's outstanding-suspense indicator.

### REQ-BR-008: `BankStatement` SHALL declare an imported → in-progress → reconciled → audit-locked lifecycle

`BankStatement` MUST declare an `x-openregister-lifecycle` block
with the following transitions:

| From | To | Trigger | Guard |
|---|---|---|---|
| `imported` | `in-progress` | first matching action (auto or operator) | none |
| `in-progress` | `reconciled` | operator action | every `BankStatementLine` on the statement MUST be matched OR `routed-to-suspense` |
| `reconciled` | `audit-locked` | auditor sign-off (role `auditor`) | none |
| `imported` | `imported` | re-import attempt for the same file | rejected — duplicate import detection via file checksum + statement-period overlap |

Per ADR-031, no PHP service implements transitions; the lifecycle
is declared in the schema. Audit per ADR-022.

#### Scenario: Reconcile fails with unmatched lines

- **GIVEN** a `BankStatement` with 25 lines of which 23 are
  matched and 2 are still unmatched (not routed to suspense)
- **WHEN** the operator attempts the `in-progress → reconciled`
  transition
- **THEN** the transition MUST fail with a "2 lines outstanding
  — match or route to suspense first" error.

#### Scenario: Audit-lock is irreversible
@e2e exclude a server-side rule (computation, validation, authorisation or storage) with no screen of its own

- **GIVEN** a `BankStatement` in state `audit-locked`
- **WHEN** any actor attempts the `audit-locked → reconciled`
  transition
- **THEN** the transition MUST be rejected — audit-locked
  statements are immutable per the same REQ-PC-003 pattern.

### REQ-BR-009: Duplicate import detection SHALL be a declarative uniqueness constraint, not a PHP service

When an operator uploads a bank statement, the system MUST
reject the import if (a) a `BankStatement` with the same file
checksum already exists in the administration, OR (b) a
`BankStatement` with overlapping bank-account + period exists.

The constraint MUST be declared as an OR uniqueness rule on
`BankStatement` (composite key on `administrationId + fileChecksum`
and a range overlap on `bankAccount + periodFrom + periodTo`).
If OR's uniqueness validator cannot express composite-key + range-
overlap shapes, a thin lifecycle precondition on
`BankStatement.create` MAY enforce it per ADR-031 exception.

#### Scenario: Re-uploading the same CAMT file fails
@e2e exclude a server-side rule (computation, validation, authorisation or storage) with no screen of its own

- **GIVEN** a CAMT.053 file was imported on Monday producing
  `BankStatement BS-001`
- **WHEN** the same file is uploaded again on Tuesday
- **THEN** the import MUST fail with a "duplicate statement —
  file already imported on Monday as BS-001" error referencing
  the existing statement.

#### Scenario: Overlapping-period import fails

- **GIVEN** `BankStatement BS-001` covers `2026-04-01` to `2026-04-30`
  on bank account `NL00ABNA0123456789`
- **WHEN** the operator imports a different file covering
  `2026-04-15` to `2026-05-15` on the same account
- **THEN** the import MUST fail with a "overlapping statement
  period" error naming the conflicting statement.

### REQ-BR-010: Bank reconciliation SHALL be reachable through the shillinq manifest navigation

`src/manifest.json` MUST declare:

- `Bookkeeping > Bank Reconciliation` — `type: index` +
  `type: detail` on `BankStatement`. Detail page MUST surface
  the lines grid, the candidate matches sub-grid, the
  manual-match action, the route-to-suspense action, and the
  lifecycle transition buttons.
- `Bookkeeping > Matching Rules` — `type: index` +
  `type: detail` on `MatchingRule` for operator authoring of
  rules.

Rendering MUST use `@conduction/nextcloud-vue` generic components
per ADR-024 Tier-4 — no bespoke Vue files (with the standard
caveat that the manifest may bind a `CnGridPage` or similar if
the lines grid needs specialised affordances; bespoke Vue is
out of scope).

#### Scenario: Bank reconciliation index lists statements

- **GIVEN** the manifest declares the Bank Reconciliation pages
- **WHEN** an operator opens
  `/index.php/apps/shillinq/bank-reconciliation`
- **THEN** `CnIndexPage` MUST render columns including
  `bankAccount`, `periodFrom`, `periodTo`, `state`, line count,
  matched count.

#### Scenario: Statement detail surfaces lines + candidate matches

- **GIVEN** a `BankStatement` with 25 lines, 18 matched, 5
  unmatched candidates, 2 routed-to-suspense
- **WHEN** an operator opens the detail page
- **THEN** the page MUST render the lines grid with the match
  state per line; **AND** a candidate-matches sub-grid showing
  the 5 unmatched candidates with one-click confirm /
  route-to-suspense actions.

### REQ-BR-011: An operator SHALL be able to dry-run a draft matching rule against recent unmatched transactions before saving

The system MUST provide a read-only preview that evaluates a supplied (possibly
unsaved) `MatchingRule`'s predicates against a bounded window of recent
`matchState = unmatched` `BankStatementLine`s for the resolved administration and
returns which lines the rule WOULD match. The preview MUST NOT create, update, or
delete any `ReconciliationMatch`, `BankStatementLine`, or `MatchingRule` — it has
no side effects. A line is reported as matched iff ALL of the rule's determinable
predicates pass (AND, per REQ-BR-005); a `date-window` predicate with no anchor is
indeterminate and MUST NOT by itself cause a match.

The preview is exposed at `POST /api/v1/bank-rules/preview` (`#[NoAdminRequired]`,
administration resolved server-side per ADR-005) and returns `{matchedLineIds,
matchedCount, totalEvaluated, sample, predicateBreakdown}`. A companion
`POST /api/v1/bank-rules/suggest-account` returns, for one bank line, the target
GL account of the highest-priority active rule that matches it (or null). Per
ADR-031 the evaluator is an exception (1) — OpenRegister's `candidateMatches`
aggregation has no dry-run-an-unsaved-rule primitive; the service is read-only and
bound to the REQ-BR-005 predicate vocabulary (not a generic rule engine).


#### Scenario: Dry-run preview matches the right transactions and none of the wrong ones
@e2e exclude a server-side rule (computation, validation, authorisation or storage) with no screen of its own

- **GIVEN** five unmatched bank lines: L1 €500 ref `INV-C-2026-0001` from
  `Acme B.V.`, L2 €500 ref `INV-C-2026-0002` from `Acme B.V.`, L3 €500 ref
  `INV-C-2026-0001` from `Globex`, L4 €99 ref `INV-C-2026-0001` from `Acme B.V.`,
  L5 €500 no reference from `Acme B.V.`
- **AND** a draft rule with predicates `[{op: "exact-amount", amount: 500},
  {op: "reference-match", pattern: "INV-C-2026-0001"}, {op: "counterparty-fuzzy",
  name: "Acme BV", threshold: 0.8}]`
- **WHEN** the rule is previewed against the five lines
- **THEN** the result MUST report exactly `[L1]` as matched — matchedCount 1,
  totalEvaluated 5.

#### Scenario: A saved rule suggests a GL account on a matching transaction
@e2e exclude a server-side rule (computation, validation, authorisation or storage) with no screen of its own

- **GIVEN** an active `MatchingRule` `priority: 10` matching an IBAN with
  `targetGlAccount: "4000"`, and a `priority: 50` rule also matching the same
  IBAN with `targetGlAccount: "4500"`, and an unmatched line from that IBAN
- **WHEN** `suggest-account` runs for the line
- **THEN** it MUST return the `priority: 10` rule's `targetGlAccount: "4000"`
  (lowest-priority wins, REQ-BR-004); **AND** null for a line from an unknown IBAN.

### REQ-BR-012: The system SHALL suggest a matching rule from repeated manual categorisations, and MUST never auto-apply it

When the same counterparty has been manually categorised to the same GL account
K or more times across confirmed reconciliation history, the system MUST offer a
*proposed* `MatchingRule` (deterministic, history-based — no AI required). The
proposal MUST NOT be persisted or activated automatically; it becomes a real
`MatchingRule` only when the operator explicitly accepts it via
`POST /api/v1/bank-rules/suggestions/accept`. Below K repeats, no suggestion is
offered for that counterparty.

If a Nextcloud TaskProcessing / Assistant provider is present, it MAY re-rank the
suggestions; when no provider is available, or the provider errors or returns a
malformed result, the system MUST degrade gracefully to deterministic ordering
(occurrences desc) and MUST still return the suggestions. Suggestions are exposed
at `GET /api/v1/bank-rules/suggestions`. Per ADR-031 the suggestion service is a
permitted domain heuristic that only PROPOSES — it persists nothing (the accept
endpoint does the single OpenRegister write, ADR-022).


#### Scenario: Repeated categorisation suggests a rule after K repeats but does not apply it
@e2e exclude a server-side rule (computation, validation, authorisation or storage) with no screen of its own

- **GIVEN** confirmed history where `Acme B.V.` was categorised to GL `4000`
  three times and `Globex` to GL `4500` once, with K = 3
- **WHEN** suggestions are computed from the history
- **THEN** exactly one proposal MUST be returned — for `Acme B.V.` → `4000`,
  with `occurrences: 3`; **AND** no `MatchingRule` MUST be persisted by computing
  the suggestion; **AND** the single `Globex` categorisation MUST NOT produce a
  proposal (below K).

#### Scenario: Suggestions degrade gracefully without an AI provider
@e2e exclude a server-side rule (computation, validation, authorisation or storage) with no screen of its own

- **GIVEN** history yielding two proposals (`Acme B.V.` ×4, `Beta N.V.` ×3) and
  no TaskProcessing/Assistant provider available
- **WHEN** suggestions are computed
- **THEN** both proposals MUST be returned in deterministic order (`Acme B.V.`
  first, by occurrences desc); **AND** the same call with a ranker that throws
  MUST also return both proposals in the deterministic order — the absence or
  failure of AI MUST NOT drop or error the suggestions.

### Requirement: A bank line is matched to open invoices by hand (REQ-BMM-001)

Shillinq SHALL offer a "Match by hand" action on every unmatched bank
statement line, on the bank statement page and on the unmatched items page.
It SHALL list open sales invoices for a credit line and open AP
transactions for a debit line, searchable by number, counterparty and
amount, and let the user select one or more. Confirming SHALL write a
confirmed `ReconciliationMatch` with the user as confirmer and mark the line
matched. Several selected invoices MUST add up to the line amount: a
selection whose total exceeds the line MUST be refused, naming the
difference, and so MUST a line that exceeds its selection. One selected
invoice larger than the line SHALL be recorded as a partial match naming the
remainder.

#### Scenario: A bookkeeper pairs a supplier payment with its invoice

- GIVEN a bookkeeper on the bank statement page with an unmatched debit line of EUR 2,420.00 to Schoonmaakbedrijf De Vries, remittance factuur sept
- WHEN they choose Match by hand, search De Vries, select AP transaction DV-7781 of EUR 2,420.00 and confirm
- THEN the line shows matched
- AND DV-7781 shows state paid

#### Scenario: A selection larger than the line is refused

- GIVEN an unmatched credit line of EUR 1,000.00
- WHEN the bookkeeper selects two invoices of EUR 800.00 each and confirms
- THEN the match is refused with a message that the selection exceeds the line by EUR 600.00


#### Scenario: A part payment is recorded as partial
@e2e exclude covered by tests/Unit/Service/Bank/ManualMatchServiceTest.php::testPartPaymentIsPartial (phpunit)

- GIVEN an unmatched credit line of EUR 1,000.00 and open sales invoice VF-2026-0901 of EUR 1,500.00
- WHEN the bookkeeper selects VF-2026-0901 and confirms
- THEN the match is recorded as partial with a remainder of EUR 500.00

### Requirement: A bank line is booked to a ledger account by hand (REQ-BMM-002)

The same action SHALL let the user book a line to a ledger account with an
optional VAT rate and VAT account, and a description. Shillinq SHALL write and post a
balanced `JournalEntry` between the bank's ledger account and the chosen
account, with the VAT split out when a rate is given, and record the
confirmed match against the resulting ledger transaction.

#### Scenario: Monthly bank costs are booked from the statement

- GIVEN an unmatched debit line of EUR 12.50 with remittance Kosten zakelijk pakket
- WHEN the bookkeeper chooses Ledger account 4910 Bankkosten and confirms
- THEN a posted journal entry debits 4910 and credits the bank ledger account for EUR 12.50
- AND the line shows matched

### Requirement: A confirmed match settles the invoice it names (REQ-BMM-003)

When a `ReconciliationMatch` is confirmed, by a person, a rule or the bank
feed, shillinq SHALL move each invoice it names to paid through that
invoice's own lifecycle transition: `mark-paid` or `pay-overdue` for a
sales invoice, `matchFull` or, for a partial match, `matchPartial` for an
AP transaction. An invoice that is not in a payable state SHALL be left
unchanged and the reason logged. Settling SHALL happen once per match.

@e2e exclude settlement runs in a listener on the confirm transition, asserted by ManualMatchServiceTest::testOverdueInvoiceIsPaid and InvoiceSettlementServiceTest through the declared lifecycles

#### Scenario: An overdue sales invoice is paid by a matched line

- GIVEN overdue sales invoice VF-2026-0850 of EUR 605.00
- WHEN a match between a EUR 605.00 line and VF-2026-0850 is confirmed
- THEN VF-2026-0850 shows state paid

@e2e exclude a repeated event is not reachable from the browser, asserted by InvoiceSettlementServiceTest::testListenerSettlesOnConfirmOnce

#### Scenario: A second confirmation event changes nothing
@e2e exclude a background event, listener, job or outbound delivery with no screen of its own

- GIVEN a match whose invoice is already paid
- WHEN the confirm event for that match is delivered again
- THEN the invoice stays paid and no second transition is recorded

### Requirement: An exact feed payment is booked on arrival (REQ-BCON-003)

When a statement line arrives from the bank feed and exactly one open
`ARInvoice` or `APTransaction` has the same amount and its invoice number or
payment reference appears as a whole word in the line's remittance
information or end-to-end reference, shillinq
SHALL write and confirm a `ReconciliationMatch` for that pair, recording
`system:bankfeed` as the confirmer and the reason it matched, so that the
invoice moves to paid through the same settlement step a person's
confirmation uses. A line with
no candidate, more than one candidate, or only a partial match MUST stay
unmatched for a person to resolve.


#### Scenario: A customer payment settles its invoice as it arrives

- GIVEN open sales invoice VF-2026-0877 of EUR 1,210.00
- WHEN a feed line of EUR 1,210.00 with remittance VF-2026-0877 arrives
- THEN the invoice shows state paid
- AND its reconciliation match names system:bankfeed and the exact amount and reference as the reason

@e2e exclude covered by tests/Unit/Service/Bank/BankfeedIntakeServiceTest.php::testExactPaymentSettlesItsInvoice (phpunit)

#### Scenario: An ambiguous payment waits for a person
@e2e exclude covered by tests/Unit/Service/Bank/BankfeedIntakeServiceTest.php::testAmbiguousPaymentWaits (phpunit)

- GIVEN two open invoices of EUR 99.95 and a feed line of EUR 99.95 with remittance abonnement
- WHEN the line arrives
- THEN no match is confirmed
- AND the line appears on the unmatched items page

### Requirement: Provider payouts are listed on the receivables page (REQ-RPT-001)

Shillinq SHALL hold a `ProviderPayout` per settlement of a payment provider,
scoped to an administration, with the fields of
`receivables-provider-payouts` design.md Seed Data. It SHALL also hold
`matchedLineCount` and `unmatchedLineCount`, the number of its lines with
status `matched` and `unmatched`. The receivables page SHALL show the payouts
in a Provider payouts tab of its tab strip, newest first, with the number of
payouts on the tab.

#### Scenario: A Mollie payout with one unmatched payment

- GIVEN Mollie paid out EUR 4.912,35 to Gemeente Voorbeeld on 7 October after EUR 38,65 fees, 14 of its 15 lines matched
- WHEN a bookkeeper opens the Provider payouts tab on the receivables page
- THEN the payout is listed first with the amount paid out, the fees, 14 matched and 1 open


#### Scenario: A payout without its provider is refused
@e2e exclude covered by tests/Unit/Service/ProviderPayoutSchemaTest.php::testAPayoutWithoutProviderOrAmountIsRefused (phpunit)

- GIVEN a bookkeeper records a payout
- WHEN the payout names no provider or no amount paid out
- THEN the register refuses it


### Requirement: A payout integriq reports is recorded with its transactions (REQ-RPPO-001)

For every settlement integriq reports, shillinq SHALL keep one `ProviderPayout`
with its reference, date, gross, fees, refunds, chargebacks and net amounts and
one line per transaction, and MUST NOT keep a second record for the same
settlement reference.

#### Scenario: The weekly Mollie payout arrives

- GIVEN integriq reports settlement st_example0001 of 2026-10-02 with 14 payments, one refund and EUR 4.06 fees
- WHEN the report is received
- THEN the Provider payouts page lists st_example0001 with net EUR 585.49 and 15 lines

### Requirement: Each payout line is matched to what it paid (REQ-RPPO-002)

Each payment line SHALL be matched by provider payment id to the payment request,
booking deposit or web shop invoice it paid, and each refund or chargeback line
to the invoice of its original payment. A line without a match SHALL be shown
as unmatched with its payment id and amount, and the bookkeeper SHALL be
notified.

#### Scenario: One payment nobody raised in shillinq

- GIVEN a payout line for provider payment tr_example0099 that no request, deposit or invoice carries
- WHEN the payout is matched
- THEN the payout page shows that line as unmatched with EUR 18.00 and tr_example0099
- AND the other lines link to their invoices

### Requirement: Captures and payouts are booked through the clearing account (REQ-RPPO-003)

When a provider capture settles an invoice-backed request, shillinq SHALL post
debit the clearing account and credit debtors for the invoice. When a payout is
matched, shillinq SHALL post one balanced transaction: debit the bank account
for the net amount, debit the fee account for the fees, credit the clearing
account for the gross amount, and book refunds and chargebacks against the
debtors they concern.

#### Scenario: The ledger shows the fees

- GIVEN payout st_example0001 matched
- WHEN it is booked
- THEN the general ledger shows EUR 585.49 debited to the bank, EUR 4.06 to 4720 Bankkosten, and the clearing account reduced by the gross

### Requirement: The payout's bank line is reconciled to the payout (REQ-RPPO-004)

A bank statement line whose amount equals a booked payout's net amount and
whose remittance names its settlement reference SHALL be matched to that payout
with one reconciliation match, and that match MUST NOT book the line a second
time.

#### Scenario: The bookkeeper opens the bank statement

- GIVEN the ING statement line "MOLLIE B.V. st_example0001" of EUR 585.49
- WHEN the bookkeeper opens the statement on the Bank reconciliation page
- THEN the line is shown as reconciled to payout st_example0001 and needs no action
