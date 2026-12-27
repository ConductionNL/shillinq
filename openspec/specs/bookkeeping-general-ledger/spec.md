---
status: done
---

# Spec: bookkeeping-general-ledger

**Status:** proposed
**Scope:** shillinq
**Tier:** T1 (foundation)
**Depends on:** bookkeeping-chart-of-accounts

## Purpose

This specification defines the requirements for bookkeeping general ledger in the Shillinq Nextcloud accounting application, establishing the data model, behaviour and acceptance scenarios for this capability.

## Requirements


### REQ-GL-001: The system SHALL store general-ledger postings as a header (`GLTransaction`) plus N balanced lines (`GLLine`)

The general ledger MUST be expressed as two registers declared in
`lib/Settings/shillinq_register.json`: `GLTransaction` (the header,
owns the lifecycle and the balance invariant) and `GLLine` (the
debit-or-credit row). One `GLTransaction` MUST own N ≥ 2 `GLLine`
rows whose sum of `debit` equals sum of `credit` in the
administration's base currency (per REQ-GL-005). The header/line
split is required for the balance constraint to be expressible
declaratively (per design.md Decision D2).

This requirement supersedes the flat `GeneralLedgerEntry` shape
documented in `openspec/architecture/adr-000-data-model.md`; a
reconciliation note is added to ADR-000 during the implementing
cycle. No custom database tables — both registers are
OpenRegister-managed objects per ADR-022 / ADR-024.

#### Scenario: Reviewer confirms no parallel storage

- **GIVEN** the shillinq codebase
- **WHEN** scanned for `lib/Db/` Mapper classes naming `gl_`,
  `general_ledger_`, or `posting_`
- **THEN** no such classes SHALL exist; all GL data flows through
  the OR object API.

@e2e exclude covered by tests/Unit/Scenario/NoParallelStorageScenariosTest.php::testTheAppOwnsNoDatabaseLayerForAnyDomain (phpunit)

### REQ-GL-002: The `GLTransaction` schema SHALL declare a fixed minimum field set

The `GLTransaction` schema MUST carry the Schema.org annotation
`schema:AccountingTransaction`: a GL posting is a recorded financial
transaction and maps cleanly to that vocabulary term.

| Field | Type | Required | Purpose |
|---|---|---|---|
| `transactionNumber` | string | Yes | Sequential transaction number unique per administration + fiscal year |
| `postingDate` | date | Yes | Effective accounting date of the posting |
| `periodId` | string | Yes | FK to the `FiscalPeriod` record (declared in T3; stub string acceptable until then) |
| `currency` | string (ISO 4217) | Yes | The administration's base currency for this posting (multi-currency translation is T5) |
| `description` | string | Yes | Human-readable summary of the posting |
| `sourceReference` | string | No | External document number (invoice no., bank statement ref, asset repair ID, etc.) |
| `state` | enum | Yes | One of `draft`, `posted`, `reversed` |
| `journalEntryId` | string | No | Back-reference to the `JournalEntry` that materialised this posting, if any |
| `administrationId` | string | Yes | FK to the administration owning the posting |

#### Scenario: A draft posting can be created without lines

@e2e exclude a server-side schema rule with no screen of its own; covered by tests/Unit/Scenario/GeneralLedgerSchemaScenariosTest.php::testADraftPostingCanBeCreatedWithoutLines (phpunit: a draft GLTransaction without lines passes the merged schema, and `lines` is not a required field)

- **GIVEN** the schema is loaded
- **WHEN** a `GLTransaction` with `state: draft` and no lines is
  created
- **THEN** the save MUST succeed (lines may be added incrementally
  before the posting is transitioned to `posted`).

### REQ-GL-003: The `GLLine` schema SHALL declare a fixed minimum field set and encode sign in `side`

The `GLLine` schema MUST carry the Schema.org annotation
`schema:MonetaryAmount`: a GL line is the canonical record of a
currency-typed amount and maps cleanly to that vocabulary term.

| Field | Type | Required | Purpose |
|---|---|---|---|
| `transactionId` | string | Yes | FK to the parent `GLTransaction.id` |
| `lineNumber` | integer | Yes | Stable ordering within the transaction (1-based) |
| `accountNumber` | string | Yes | FK to `Account.accountNumber` |
| `side` | enum | Yes | `debit` or `credit` |
| `amount` | number ≥ 0 | Yes | Non-negative amount in the transaction's currency |
| `currency` | string (ISO 4217) | Yes | The line's transaction currency (T1 single-currency invariants below; multi-currency rules per `bookkeeping-multi-currency` spec) |
| `periodId` | string | Yes | Resolved at posting time per REQ-GL-006; the equality invariant against the parent is checked on the `post` transition only (see below) |
| `subLedgerType` | enum | No | `ap`, `ar`, `project`, `none` (T2 owns the actual sub-ledger registers) |
| `subLedgerRef` | string | No | FK identifier into the sub-ledger when `subLedgerType` ≠ `none` |
| `costCenter` | string | No | Cost-center / department code for allocation reporting |
| `description` | string | No | Line-level description |

`amount` MUST be non-negative; the debit/credit polarity MUST live in
the `side` enum (per design.md Decision D2 — encoding sign in a
separate enum makes the balance aggregation a single SQL `SUM(CASE
WHEN side='debit' THEN amount END) = SUM(CASE WHEN side='credit' THEN
amount END)` and avoids negative-zero edge cases).

**Single-currency invariant (T1 scope).** In the absence of the
multi-currency extension (per `bookkeeping-multi-currency` spec),
`GLLine.currency` MUST equal the parent `GLTransaction.currency`. The
multi-currency extension supersedes this invariant by introducing
`transactionCurrency` and `baseCurrency` fields; consult that spec
when it is in force. This T1 spec stays correct in isolation when
multi-currency is not installed.

**`periodId` post-transition invariant.** `GLLine.periodId` is
auto-resolved at posting time by the lifecycle engine per REQ-GL-006
(against the parent's `postingDate` and the active `FiscalPeriod`).
The equality rule "`GLLine.periodId` MUST equal the parent
`GLTransaction.periodId`" is enforced as a precondition on the
`post` state transition (per REQ-GL-004), NOT as a write-time
validation on `draft` lines. A `draft` line MAY temporarily carry a
mismatched or absent `periodId`; the `draft → posted` transition
runs the auto-resolution first, then the equality check is the gate
that lets the transition succeed.

#### Scenario: Negative amounts are rejected
@e2e exclude covered by tests/Unit/Scenario/RequiredFieldRefusalScenariosTest.php::testAGeneralLedgerLineWithANegativeAmountIsRefused (phpunit)

- **GIVEN** the schema
- **WHEN** a `GLLine` with `amount: -100` is saved
- **THEN** the save MUST fail with a "amount must be non-negative"
  validation error.

#### Scenario: Line currency must match parent (T1 single-currency)

- **GIVEN** the multi-currency extension is NOT installed AND a
  parent transaction with `currency: "EUR"`
- **WHEN** a `GLLine` with `currency: "USD"` is created against it
- **THEN** the save MUST fail with a "currency mismatch with parent
  transaction" error.

#### Scenario: Draft line with mismatched periodId is accepted
@e2e exclude covered by tests/Unit/Scenario/GeneralLedgerSchemaScenariosTest.php::testDraftLineWithMismatchedPeriodIdIsAccepted (phpunit)

- **GIVEN** a parent transaction with `periodId: "2026-Q1"` in
  `state: draft`
- **WHEN** a `GLLine` is saved against it with `periodId: "2026-Q2"`
  (or with `periodId` unset)
- **THEN** the save MUST succeed; the mismatch is only flagged at
  `post`-transition time.

#### Scenario: Post transition rejects line whose periodId does not match parent's

- **GIVEN** a draft transaction with `periodId: "2026-Q1"` and a
  child `GLLine` whose `periodId` is `"2026-Q2"`
- **WHEN** the operator transitions the transaction to `posted`
- **THEN** the transition MUST fail with a "line periodId does not
  match parent" error.

### REQ-GL-004: `GLTransaction` SHALL declare a declarative draft → posted → reversed lifecycle

The `GLTransaction` schema MUST declare an `x-openregister-lifecycle`
block with the following states:

- `draft` — under construction; lines may be added/edited/deleted
- `posted` — immutable on header and lines; appears in trial balance
  (T3), reportable
- `reversed` — superseded by an inverse posting; remains queryable
  for audit but excluded from balance aggregations

Transitions:

| From | To | Trigger | Guard |
|---|---|---|---|
| `draft` | `posted` | operator action (or journal-entry post) | balance invariant per REQ-GL-005 + all referenced accounts in REQ-CoA-005 `active` state |
| `posted` | `reversed` | operator action | a new compensating `GLTransaction` exists referencing this one as its `reversesTransactionId` |

Per ADR-031, no PHP service implements transitions; the lifecycle is
declared in the schema. Audit-trail-immutable per ADR-022 records
every transition with actor, before/after, hash chain.

#### Scenario: Posting a draft with all guards green succeeds

- **GIVEN** a balanced draft `GLTransaction` with all-`active`
  account references
- **WHEN** the operator transitions it to `posted`
- **THEN** the state MUST become `posted`; **AND** an immutable
  audit event MUST be appended; **AND** the lines MUST become
  immutable (subsequent edit attempts MUST fail).

#### Scenario: Reversing requires a compensating posting

@e2e exclude spec drift, pinned by tests/Unit/Scenario/GeneralLedgerSchemaScenariosTest.php::testTheReverseTransitionDeclaresNoGuardForTheCompensatingPosting (phpunit): reverse is the only transition into reversed, but it declares no guard or precondition that looks for the compensating posting, so a direct reversal is not rejected by the lifecycle; the rule is only in the transition's description

- **GIVEN** a posted transaction `T1`
- **WHEN** the operator attempts to transition `T1` directly to
  `reversed` without a compensating posting
- **THEN** the transition MUST be rejected.

### REQ-GL-005: The system SHALL enforce the balance invariant declaratively as a precondition on `GLTransaction.post`

`GLTransaction.post` MUST NOT succeed unless the sum of `GLLine.amount`
WHERE `side='debit'` equals the sum of `GLLine.amount` WHERE
`side='credit'` for all lines whose `transactionId` matches, computed
in the parent transaction's currency. The constraint MUST be expressed
as an `x-openregister-lifecycle.requires` precondition (per ADR-031).
**If** OR's lifecycle engine cannot express cross-line aggregations
inside `requires`, the implementing cycle MAY reference a single-method
PHP guard (`OCA\Shillinq\Lifecycle\BalanceGuard::isBalanced(string $transactionId): bool`)
from `requires` per ADR-031.

The balance is computed at the cent level (2 decimal places for EUR,
appropriate scale per ISO 4217); rounding tolerance MUST be zero —
unbalanced postings differing by €0.01 MUST fail.

#### Scenario: A balanced 2-line transaction posts

@e2e exclude A server-side posting guard, not a browser journey. `BalanceGuardTest::testBalancedTwoLineTransactionReturnsTrue` (phpunit) asks the guard whether a debit of 100 and a credit of 100 balance, and it says yes. The post transition itself is the lifecycle engine's part and is not driven there.

- **GIVEN** a draft transaction with lines `{accountNumber:"1000", side:"debit", amount:100}` and `{accountNumber:"4100", side:"credit", amount:100}`
- **WHEN** the operator transitions to `posted`
- **THEN** the transition MUST succeed.
@e2e exclude covered in part by tests/Unit/Lifecycle/BalanceGuardTest.php::testBalancedTwoLineTransactionReturnsTrue (phpunit: debit 100 against credit 100 is balanced) and tests/Unit/Lifecycle/Action/MaterialiseGlTransactionActionTest.php::testABalancedJournalEntryPostsOneTransaction (phpunit: a balanced journal entry posts one transaction). Not asserted: the lifecycle engine running the draft to posted transition on a GLTransaction with these two lines.

#### Scenario: An unbalanced 2-line transaction is rejected

@e2e exclude A server-side posting guard, not a browser journey. `BalanceGuardTest::testUnbalancedTransactionReturnsFalse` (phpunit) asks the guard about a debit of 100 against a credit of 99.99, and it says no. The status staying `draft` is the lifecycle engine's part and is not asserted there.

- **GIVEN** a draft transaction with lines summing to debit `100`,
  credit `99.99`
- **WHEN** the operator transitions to `posted`
- **THEN** the transition MUST fail with a "transaction is not
  balanced" error.
@e2e exclude covered in part by tests/Unit/Lifecycle/BalanceGuardTest.php::testUnbalancedTransactionReturnsFalse (phpunit: debit 100 against credit 99.99 is not balanced) and tests/Unit/Lifecycle/Action/MaterialiseGlTransactionActionTest.php::testAnUnbalancedJournalEntryIsRefusedAndWritesNothing (phpunit: an unbalanced journal entry is refused, writes nothing and the message says "not balanced" with both totals). The wording differs from the scenario's: the action's message names the entry and its totals; no test asserts the lifecycle error on a GLTransaction transition.

#### Scenario: A balanced N-line transaction posts

@e2e exclude A server-side posting guard, not a browser journey. `BalanceGuardTest::testABalancedTransactionOfSeveralLinesReturnsTrue` (phpunit) balances a debit of 100 against credits of 60 and 40, and `testAThreeLineTransactionOneCentShortDoesNotBalance` refuses the same lines with 39.99 as the last credit.

- **GIVEN** a draft transaction with N ≥ 3 lines whose `side=debit`
  amounts sum equal to the `side=credit` amounts sum
- **WHEN** the operator transitions to `posted`
- **THEN** the transition MUST succeed.
@e2e exclude covered in part by tests/Unit/Lifecycle/BalanceGuardTest.php::testFloatRoundingHandledByIntegerCents (phpunit: three lines, two debits of 0.10 and 0.20 against one credit of 0.30, are balanced in whole cents). Not asserted: a longer transaction, or the transition itself.

#### Scenario: Posting against a blocked account fails

- **GIVEN** a balanced draft transaction whose first line references
  account `4100` and that account is in lifecycleState `blocked`
- **WHEN** the operator transitions the transaction to `posted`
- **THEN** the transition MUST fail with an "account is blocked"
  error.
@e2e exclude no test and no guard found: the account lifecycle has a `blocked` state (`lib/Settings/shillinq_register.json`), but a search of the post-transition guards (`RuleComplianceGuard`, `BalanceGuard`, `JournalEntryGuard`) finds nothing that reads it, and no test posts against a blocked account. If a compliance rule in configuration already refuses it, a test is what is missing; if not, the guard is. Either way the scenario needs a first assertion before it counts.

### REQ-GL-006: `GLLine.periodId` SHALL be auto-resolved against the active fiscal-period record on the `post` transition, and the resolved value MUST equal the parent's

The system SHALL satisfy this requirement: `GLLine.periodId` SHALL be auto-resolved against the active fiscal-period record on the `post` transition, and the resolved value MUST equal the parent's.

`GLLine.periodId` is owned by the lifecycle engine, not by write-time
validation. The contract is two-phase:

1. **Auto-resolution (lifecycle hook on `post`).** When the parent
   `GLTransaction` transitions `draft → posted`, the lifecycle engine
   MUST, for every child `GLLine`, set `periodId` to the period whose
   date range contains the parent's `postingDate`. If the line
   already carries a `periodId`, the engine MUST overwrite it with
   the resolved value.
2. **Post-transition equality invariant.** After auto-resolution,
   every `GLLine.periodId` MUST equal the parent
   `GLTransaction.periodId`. The `post` transition MUST fail if any
   line's resolved `periodId` differs from the parent's.

T3 owns the `FiscalPeriod` register; T1 accepts a string field with
no FK validation until T3 lands. Per design.md Decision D3, this
stamping is the single mechanism by which T3's trial-balance
aggregation operates.

#### Scenario: Draft lines accept any periodId (or none)
@e2e exclude covered by tests/Unit/Scenario/GeneralLedgerSchemaScenariosTest.php::testDraftLinesAcceptAnyPeriodIdOrNone (phpunit)

- **GIVEN** a parent transaction with `periodId: "2026-Q1"` in
  `state: draft`
- **WHEN** a `GLLine` is created with `periodId: "2026-Q2"`
- **THEN** the save MUST succeed.

#### Scenario: Post transition auto-resolves and stamps lines

- **GIVEN** a parent transaction with `postingDate: 2026-02-15`,
  `periodId: "2026-Q1"`, and 3 child lines with mixed `periodId` values
- **WHEN** the operator transitions to `posted`
- **THEN** the engine MUST set each line's `periodId` to `"2026-Q1"`;
  **AND** the transition MUST succeed.

### REQ-GL-007: General ledger SHALL be reachable through the shillinq manifest navigation

`src/manifest.json` MUST declare a navigation entry (`Bookkeeping >
General Ledger`) with a `type: index` page binding to the
`GLTransaction` register and a `type: detail` page that renders the
header fields from REQ-GL-002 alongside a grid of the child
`GLLine` rows. Rendering MUST use `@conduction/nextcloud-vue`'s
generic `CnIndexPage` / `CnDetailPage` components — no bespoke Vue
files (per ADR-024).

#### Scenario: Index page lists postings with state

- **GIVEN** the manifest declares the General Ledger pages
- **WHEN** an operator opens the General Ledger index
- **THEN** `CnIndexPage` MUST render columns including
  `transactionNumber`, `postingDate`, `description`, `state`.

#### Scenario: Detail page renders header + lines

- **GIVEN** a `GLTransaction` with 3 lines
- **WHEN** the operator drills in
- **THEN** the detail page MUST render the header fields **AND** a
  grid of the 3 lines showing `accountNumber`, `side`, `amount`.

### REQ-GL-008: Sub-ledger references SHALL be plain foreign-key strings; the actual sub-ledger registers are out of T1 scope

`GLLine.subLedgerType` and `GLLine.subLedgerRef` MUST be plain
string/enum fields with no schema-level FK validation against
sub-ledger registers in T1 (those registers ship with T2's AP / AR /
project capabilities). T1 only allocates the fields so T2 can attach
without a destructive migration. Posting a line with
`subLedgerType: "ap"` and a `subLedgerRef` that won't resolve until
T2 lands MUST succeed in T1.

#### Scenario: AP sub-ledger reference is accepted in T1

- **GIVEN** T1 is live and T2 has not yet shipped
- **WHEN** a `GLLine` is posted with
  `subLedgerType: "ap"`, `subLedgerRef: "INV-2026-0001"`
- **THEN** the save MUST succeed; OR MUST NOT attempt to
  resolve the reference.

@e2e exclude covered by tests/Unit/Scenario/GeneralLedgerSchemaScenariosTest.php::testASubLedgerReferenceThatResolvesToNothingIsAccepted (phpunit)

### REQ-GL-009: Posted lines and headers SHALL be immutable; corrections happen through reversing + new postings

The system SHALL satisfy this requirement: Posted lines and headers SHALL be immutable; corrections happen through reversing + new postings.

Once a `GLTransaction` transitions to `posted`, neither the header
fields nor any child `GLLine` rows MAY be edited or deleted.
Corrections MUST be made by posting a compensating transaction.
The immutability MUST be enforced by OR's lifecycle engine; a
write attempt against a posted transaction MUST fail with an
"object is locked / posted" error.

#### Scenario: Edit on posted header fails

- **GIVEN** a posted `GLTransaction`
- **WHEN** an operator attempts to update its `description`
- **THEN** the save MUST fail with a posted-immutability error.
@e2e exclude the refusal is OpenRegister's lifecycle engine, as the requirement says, not shillinq code: shillinq only declares `posted` as the immutable state of GLTransaction in `lib/Settings/shillinq_register.json`, and no unit test here can drive a write through the engine. No test in this repository asserts the refusal; it needs a running OpenRegister (a Newman or Playwright test that updates a posted transaction's description).

#### Scenario: Delete on posted line fails

- **GIVEN** a posted `GLLine`
- **WHEN** any actor attempts to delete it
- **THEN** the delete MUST fail; the line remains queryable.
@e2e exclude same as the edit scenario above: the refusal belongs to OpenRegister's lifecycle engine and no test in this repository asserts it. It needs a running OpenRegister (a Newman test that deletes a posted GLLine and reads it back).

### REQ-GL-010: Asset repair linked GL transactions SHALL use sub-ledger reference and posting date fields

The system SHALL satisfy this requirement: Asset repair linked GL transactions SHALL use sub-ledger reference and posting date fields.

Asset repair module may link GL transactions using the `subLedgerType: "ar"`
and `subLedgerRef: <asset-repair-id>` fields. The `postingDate` field
permits the linked GL entry to use a completion date different from the
current date, addressing market demand for asset repair reconciliation.

#### Scenario: Asset repair GL link is recorded

- **GIVEN** an asset repair completed on 2026-02-15
- **WHEN** the GL posting is created with `postingDate: "2026-02-15"`,
  `subLedgerType: "ar"`, `subLedgerRef: <repair-id>`
- **THEN** the posting MUST succeed; **AND** the repair module MAY
  query GL lines by `subLedgerRef` for reconciliation reporting.

@e2e exclude proven in part by tests/Unit/Scenario/GeneralLedgerSchemaScenariosTest.php::testAnAssetRepairPostsOnItsCompletionDateWithAReceivableLink (phpunit): a line with the receivable sub-ledger type and a repair reference, and a transaction with its own posting date, both validate against the schema; the posting itself and querying lines by subLedgerRef are not asserted by any test

### Requirement: A balanced transaction posts from the general ledger page (REQ-LPP-001)

Shillinq SHALL register a lifecycle action handler under the name
`evaluate-allocation-rules`, so that the `post` transition of
`GLTransaction` completes when its `requires` guard passes. The transition
MUST NOT abort because the declared action has no handler.


#### Scenario: A bookkeeper posts a balanced memorial entry

- GIVEN a bookkeeper on the general ledger detail page of a draft transaction with a debit line of EUR 1,200 on 4000 and a credit line of EUR 1,200 on 1100
- WHEN they press Post transaction
- THEN the transaction shows state posted
- AND no error about an unresolved lifecycle action appears

#### Scenario: A posted entry is locked, kept and on the audit trail

- GIVEN the balanced memorial entry of the scenario above, dated 2026-09-20
- WHEN the bookkeeper presses Post transaction
- THEN the posted transaction is locked against edits and marked intact
- AND it is kept until 2036-12-31
- AND its audit trail names the bookkeeper and the moment of posting

#### Scenario: An unbalanced transaction is still refused

- GIVEN a draft transaction with debit EUR 1,200 and credit EUR 1,000
- WHEN the bookkeeper presses Post transaction
- THEN the transition is refused with the message that the entry is not balanced
- AND the transaction stays in draft

<!-- @e2e exclude partly covered by tests/Unit/Lifecycle/BalanceGuardTest.php::testUnbalancedTransactionReturnsFalse and tests/Unit/Lifecycle/JournalEntryGuardTest.php::testUnbalancedJournalCannotPost (phpunit) — a transaction with EUR 100.00 debit and EUR 99.99 credit is not balanced and cannot post, compared in whole cents. Not asserted: the scenario's EUR 1,200 against EUR 1,000, the refusal message (`the entry is not balanced`: the guards answer false and carry no message) or that the transaction stays in draft -->

### Requirement: Active per-posting allocation rules run when a transaction posts (REQ-LPP-002)

When `GLTransaction.post` runs, the `evaluate-allocation-rules` handler SHALL
append the balanced `GLLine` pairs prescribed by every `AllocationRule` in
state `active` with cadence `per-posting` whose `sourceAccountPattern`
matches a line of the transaction. It SHALL write nothing when no rule
matches, and it SHALL NOT append the same rule's lines twice for one
transaction.


#### Scenario: A rent allocation splits a posted cost over two departments

- GIVEN an active per-posting allocation rule that moves 40 percent of account 4000 to cost centre Burgerzaken and 60 percent to Sociaal Domein
- WHEN a transaction with EUR 1,200 debit on 4000 posts
- THEN the posted transaction carries allocation lines of EUR 480 and EUR 720 that balance
- AND the transaction still balances in total

#### Scenario: A transaction no rule matches posts unchanged

- GIVEN no active rule matches account 1100
- WHEN a transaction on 1100 and 1200 posts
- THEN it posts with exactly the lines it had

### Requirement: Posting works in every open fiscal year (REQ-LPP-003)

A transaction whose date falls in any `FiscalYear` in state `open` SHALL
post through the same path, with no limit on how many fiscal years are open
at once.


#### Scenario: A bookkeeper books a late invoice in last year while this year is open

- GIVEN fiscal years 2025 and 2026 both open
- WHEN the bookkeeper posts a balanced transaction dated 2025-12-20
- THEN the transaction posts and counts in the 2025 trial balance

### Requirement: An issued sales invoice posts to the ledger (REQ-LPP-007)

When an AR invoice is issued, shillinq SHALL write one balanced general ledger
transaction debiting the receivables control account for the invoice total
and crediting revenue and VAT per line.


#### Scenario: A bookkeeper issues an invoice and it reaches the ledger

- GIVEN a draft AR invoice of EUR 1,000 plus EUR 210 VAT to Bakkerij Jansen
- WHEN the bookkeeper presses Issue on the AR invoice detail page
- THEN the general ledger shows one posted transaction with EUR 1,210 debit on receivables, EUR 1,000 credit on revenue and EUR 210 credit on VAT

### Requirement: A balance account can be kept by open item (REQ-LOIC-001)

`Account` SHALL carry `openItemManaged`, settable only on accounts of a
balance type. The open items page SHALL list the uncleared posted lines of
such an account.

#### Scenario: A bookkeeper opens the kruisposten account

- GIVEN account 1950 Kruisposten marked open-item managed with three uncleared posted lines
- WHEN the bookkeeper opens the open items page for 1950
- THEN the three lines are listed with date, description, side and amount

### Requirement: A bookkeeper clears selected lines into a group (REQ-LOIC-002)

The open items page SHALL let a person select posted lines of one account
and clear them into a `ClearingGroup`, recording who and when, and SHALL let
them undo a clearing. A line MUST NOT be in two groups at once.

#### Scenario: Clearing a savings transfer

- GIVEN the two EUR 5,000 lines of "Spaaropdracht 0903" on 1950
- WHEN the bookkeeper selects both and presses Clear
- THEN both lines leave the uncleared list and one group with balance EUR 0 is shown under cleared

### Requirement: Groups that do not net to zero are listed (REQ-LOIC-003)

The page SHALL list every group on the account whose signed balance is not
zero, and every reopened group.

#### Scenario: A group left EUR 250 short

- GIVEN a group cleared with lines of EUR 5,000 debit and EUR 4,750 credit
- WHEN the bookkeeper views groups not netting to zero on 1950
- THEN that group is listed with a balance of EUR 250

### Requirement: The page suggests exact pairs (REQ-LOIC-004)

The page SHALL suggest pairs of uncleared lines with equal amounts, opposite
sides and the same reference, and SHALL NOT clear any suggestion without a
person confirming it.

#### Scenario: A suggestion is confirmed

- GIVEN the two EUR 5,000 lines are uncleared
- WHEN the bookkeeper opens the suggestions on 1950
- THEN the pair is suggested
- AND nothing is cleared until they press Clear on the suggestion

### Requirement: Journal entry lines carry dimension codes onto the ledger (REQ-LJD-001)

A `JournalEntry` line SHALL accept `costCenterCode`, `costCarrierCode` and `projectCode`. Posting the entry SHALL copy each code present on a line onto the `GLLine` made from it.

#### Scenario: Humaniq's payroll journal keeps its cost centres

- GIVEN humaniq's draft payroll journal with a gross debit of 6,000.00 on CC-100 and 4,000.00 on CC-200
- WHEN a bookkeeper posts it
- THEN the ledger holds two gross lines with `costCenterCode` CC-100 and CC-200
- AND the cost centre report shows 6,000.00 and 4,000.00

#### Scenario: A bookkeeper books a line on cost centre CC-100

- GIVEN a draft journal entry and an active cost centre CC-100 in the administration
- WHEN a bookkeeper edits the entry, opens a line and chooses CC-100 in its Cost centre field
- THEN the lines table shows CC-100 on that line, next to the Cost Carrier Code and Project columns
- AND after Save the stored line carries `costCenterCode` CC-100

### Requirement: Posting refuses an unknown or inactive code (REQ-LJD-002)

The journal entry post guard SHALL refuse the post when a line's code names no active `AnalyticalDimension` of the matching type in the entry's administration on the entry date, and SHALL name the line and the code in the refusal. Lines without codes SHALL post as before.

#### Scenario: A cost centre humaniq knows but shillinq does not

- GIVEN a draft journal entry with a line on cost centre KP-900, which no dimension in the administration carries
- WHEN a bookkeeper posts it
- THEN the post is refused with "Line 3: cost centre KP-900 does not exist or is not active in this administration"
- AND the entry stays a draft
