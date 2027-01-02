# administration-import-migration Specification

## Purpose

An administration moves over from another package through one guided run.
From shillinq matrix row `plt-import`.

## Requirements

### Requirement: The import lifecycle runs the pipeline (REQ-AIW-001)

Each step of an import batch SHALL run its part of the import pipeline and
store its result on the batch: parsing stages the data, validation writes
findings and blocks on an error, the dry run writes the would-be result,
posting writes the opening entry, open items and relations, and reversing
undoes a posted import while its period is open.

#### Scenario: An error finding blocks posting

- GIVEN a staged batch whose auditfile has an unbalanced opening entry
- WHEN the administrator validates it
- THEN the batch shows state validation failed with the finding naming the entry
- AND posting is not offered

#### Scenario: The same import is not posted twice
@e2e exclude covered by tests/Unit/Service/Import/ImportBatchStepsTest.php::testTheSameImportIsNotPostedTwice (phpunit)

- GIVEN a batch that was posted
- WHEN a second batch with the same files and mappings is posted
- THEN the app refuses and names the first batch

### Requirement: A wizard guides the import (REQ-AIW-002)

The import wizard SHALL take the administrator from choosing files in
Nextcloud Files and the source package, through mapping review, validation
findings and the dry run, to posting, on one page, and SHALL refuse a file
the administrator cannot read.

#### Scenario: An administrator moves over from Snelstart

- GIVEN an XAF auditfile exported from Snelstart in the administrator's Files
- WHEN they open the import wizard, pick the file, choose Snelstart, confirm the suggested mappings, pass validation and look at the dry run
- THEN the dry run shows the opening balance and the open items
- AND choosing post shows the batch posted with the opening entry

### Requirement: A posted import is reversible while its period is open (REQ-AIW-003)

The app SHALL reverse a posted import, entries, open items and relations it
created, while the period of its migration date is open, and SHALL refuse
once that period is closed.

#### Scenario: An administrator reverses a wrong import
@e2e exclude covered by tests/Unit/Service/Import/ImportBatchStepsTest.php::testReversingPostsTheReversingEntryAndRemovesTheImportedCustomer (phpunit): reversing a posted batch in an open year marks it reversed and posts a reversing entry whose every line swaps the side of the opening entry; testReversingIntoAPeriodThatIsNotOpenIsRefused covers the closed period

- GIVEN a posted import whose period is open
- WHEN the administrator chooses reverse on the batch
- THEN the batch shows reversed and its opening entry is reversed

### Requirement: REQ-AIM-001 — The system SHALL track every migration as an OpenRegister-managed ImportBatch with the source file living in Nextcloud Files

Every import MUST be an `ImportBatch` object (register fragment
`administration-import-migration.json`) holding the administration,
`sourceSystem`, `sourceFiles` (references to files in Nextcloud Files,
not copies), `migrationDate`, `scope`, `status`, the staged counts and
payload, the validation, dry-run and posting reports, `postingRefs`, an
`idempotencyKey`, the mapping profile and the owner.

#### Scenario: A batch points at the user's file
<!-- @e2e exclude partly covered by tests/Unit/Scenario/ImportBatchSourceFileScenarioTest.php::testABatchReferencesTheFileAndStoresNoCopy (phpunit) — a source file of an `ImportBatch` is a Nextcloud Files path (and file id) with no property that holds the file, and a batch starts as a draft. Not asserted: that starting an import from the Files UI creates the batch -->

- GIVEN an auditfile in the administrator's Files
- WHEN they start an import with it
- THEN a draft `ImportBatch` references that file and no copy is stored

### Requirement: REQ-AIM-002 — Import SHALL progress through a declarative, fail-closed lifecycle with dry-run as a mandatory state before posting

`ImportBatch.status` MUST follow the declared lifecycle `draft` →
`parsing` → `staged` → `mapping` → `validated` (or `validation_failed`) →
`dry_run_complete` → `posting` → `posted` (or `posting_failed`) →
`reversed`. `post` MUST only leave `dry_run_complete`, so no batch is
posted without a dry run; `parse` and `reverse` MUST be guarded by
`ImportBatchGuard::canParse` and `::canReverse`.

#### Scenario: Posting without a dry run
@e2e exclude covered by tests/Unit/Service/AdministrationImportFragmentTest.php::testNoDirectValidatedToPostingEdge (phpunit): no transition leads from validated to posting, and post starts only from dry_run_complete, so the lifecycle refuses posting a validated batch. The refusal itself is OpenRegister's lifecycle engine

- GIVEN a batch in `validated`
- WHEN posting is requested
- THEN the transition is refused

### Requirement: REQ-AIM-003 — The system SHALL parse standard XML Auditfile Financieel (XAF 3.2) and the four package dialects through import profiles

`AuditfileParser` MUST parse XAF 3.2 regardless of namespace prefix, and
an import profile per source (`XafGenericProfile`, `SnelstartProfile`,
`ExactOnlineProfile`, `MoneybirdProfile`, `EBoekhoudenProfile`) MUST
normalise that package's dialect and supply column maps for what its XAF
leaves out.

#### Scenario: An Exact Online export

@e2e exclude covered in part by tests/Unit/Service/Import/ImportProfileDialectsTest.php::testExactDialectPassNormalisesTheLedgerInPlace and ::testRelationColumnsFollowEachExport (phpunit): the Exact Online profile strips the zero-padding of the ledger codes it stages and maps the relation columns of an Exact export (Name, ChamberOfCommerce, VATNumber). Not asserted: one XAF parsed with the Exact Online profile, end to end, into staged accounts, opening balance and relations

- GIVEN an XAF exported from Exact Online
- WHEN it is parsed with the Exact Online profile
- THEN its accounts, opening balance and relations are staged

### Requirement: REQ-AIM-004 — Source accounts SHALL be mapped to the Shillinq chart via ImportMapping rows with RGS-based auto-suggestion, and unmapped accounts MUST block posting

Each source account MUST get an `ImportMapping` (batch, source code,
name, source RGS code, target account, `mappingSource`, `confirmed`). A
source account whose RGS code matches a target account's MUST be mapped
and confirmed automatically (`rgs-auto`), then a hit in the saved mapping
profile (`profile-default`, confirmed), then a code/name similarity
suggestion (`manual`, unconfirmed); otherwise the row stays unmapped. Any
unmapped or unconfirmed row the batch uses MUST block the `mapping` →
`validated` step.

#### Scenario: An unmapped account blocks the batch

- GIVEN a staged batch with one account that has no RGS code and no match
- WHEN it is validated
- THEN the batch reports the unmapped account and does not reach validated

@e2e exclude covered by tests/Unit/Service/Import/ImportPipelineServiceTest.php::testUnmappedAccountBlocksValidation (phpunit)

### Requirement: REQ-AIM-005 — Posting SHALL create exactly one balanced opening journal per batch through the existing journal-entry surface

Posting MUST write the batch's opening balance as one `JournalEntry`,
saved as a draft and posted through the journal-entry lifecycle, and
record its id in `postingRefs.openingJournalId`. When the opening balance
is in scope but the auditfile has none, posting MUST warn
`no-opening-balance`.

#### Scenario: One opening entry

- GIVEN a dry-run-complete batch with an opening balance
- WHEN it is posted
- THEN exactly one posted opening `JournalEntry` exists and the batch references it

@e2e exclude covered by tests/Unit/Service/Import/ImportBatchStepsTest.php::testPostingPostsTheOpeningEntryAndWritesTheCustomer (phpunit)

### Requirement: REQ-AIM-010 — Import progress SHALL be notified via the x-openregister-notifications dialect, the wizard SHALL ship as ADR-037 manifest pages, and all strings SHALL use ENGLISH source keys

`ImportBatch` MUST declare the notifications `validationFailed`,
`dryRunComplete`, `posted`, `postingFailed` and `reversed`. The fragment
`src/manifest.d/administration-import-migration.json` MUST declare the
menu entry "Import & migration" and the pages `ImportWizard`
(`/import/wizard`), `ImportBatches`, `ImportBatchDetail`,
`ImportMappings` and `ImportMappingDetail`.

#### Scenario: The owner hears the dry run is ready
@e2e exclude covered by tests/Unit/Service/AdministrationImportFragmentTest.php::testFiveCanonicalNotificationRules (phpunit): the dryRunComplete rule fires when the status becomes dry_run_complete and names the batch owner as a recipient. Delivery is the OpenRegister notification engine

- GIVEN a validated batch
- WHEN its dry run completes
- THEN its owner gets a notification

### Requirement: REQ-AIM-011 — An import batch SHALL take its staged structure from an integriq accounting source

An ImportBatch with `sourceKind: accounting-source` MUST read ledger accounts, relations and journals through the named integriq connection, in the same normalised structure the auditfile parser produces, and MUST then run the unchanged mapping, dry-run and posting steps. shillinq MUST NOT call the accounting package directly.

#### Scenario: A live pull runs through the normal lifecycle
@e2e exclude a server-side pipeline step; covered by PHPUnit with a fake accounting source
- **GIVEN** an ImportBatch with `sourceKind: accounting-source`, connection `eboekhouden` and period 2026-11
- **WHEN** the batch is staged and dry-run
- **THEN** the staged structure equals the fake source's output, and the dry-run report has the same shape as for a file import

### Requirement: REQ-AIM-012 — Re-pulls SHALL be idempotent on the source reference

Posting MUST skip a record whose `sourceRef` is already booked with the same content hash, and MUST report, not overwrite, one whose hash changed.

#### Scenario: A re-run books nothing new
@e2e exclude covered by PHPUnit
- **GIVEN** a posted batch for 2026-11
- **WHEN** the same period is pulled and posted again with unchanged source data
- **THEN** no journal entry or customer is written and the report says every record was already booked

#### Scenario: An edited source mutation is reported
@e2e exclude covered by PHPUnit
- **GIVEN** a booked mutation whose amount changed in the source
- **WHEN** its period is pulled again
- **THEN** the report lists it as changed at the source and nothing is overwritten

### Requirement: REQ-AIM-013 — A reconciliation report SHALL compare trial balances per period

For every period of a parallel run shillinq MUST show, per ledger code, the source balance, the shillinq balance and the difference, list codes found on one side only, and mark the period reconciled only when every difference is 0.00.

#### Scenario: A reconciled period
- **GIVEN** source and shillinq balances that agree for every code in 2026-11
- **WHEN** the report runs
- **THEN** 2026-11 reads reconciled

#### Scenario: A drift is shown
- **GIVEN** source and shillinq balances for 2026-11 where code 8000 differs by 10.00 and code 9999 is in the source only
- **WHEN** the report runs
- **THEN** 2026-11 does not read reconciled, two accounts are counted as differing, and both codes are listed

### Requirement: REQ-AIM-014 — An accounting-source batch SHALL start at its cursor and MAY be bounded to one page

An ImportBatch MUST be able to store `sourceCursor` (the highest source mutation id it already holds) and `pageLimit`. The pull MUST start after `sourceCursor`. A batch with a `pageLimit` MUST read one page of at most that many mutations, pass the limit to integriq's pull, and report the batch as incomplete when the source holds more. A batch without one reads the whole source, page by page. Only the first page of a read asks for the ledgers and relations; later pages keep the ones already read.

#### Scenario: A bounded first read
@e2e exclude covered by PHPUnit
- **GIVEN** an accounting-source batch with `sourceCursor` 500 and `pageLimit` 25
- **WHEN** it is staged
- **THEN** one pull is sent, after cursor 500 with page limit 25, its mutations are staged and an incomplete finding names the cursor reached

#### Scenario: A bounded read that reaches the end
@e2e exclude covered by PHPUnit
- **GIVEN** an accounting-source batch with a `pageLimit` whose one page completes the source
- **WHEN** it is staged
- **THEN** it has no incomplete finding

### Requirement: REQ-AIM-015 — A staged batch SHALL keep its outcome, and an accounting-source batch's idempotency key SHALL include its cursor range

Staging MUST store the findings it produced on the ImportBatch (`findings`), and for an accounting-source batch the cursor its read reached (`sourceCursorReached`), so a run's outcome lives on the batch and not only in a log. The idempotency key of an accounting-source batch MUST hash its cursor range (from `sourceCursor` to `sourceCursorReached`) besides administration, files and scope, so two pages of one administration never share a key; the same page staged twice keeps the same key. A file batch's key is unchanged.

#### Scenario: A staged accounting-source page keeps its findings and the cursor it reached
@e2e exclude covered by PHPUnit
- **GIVEN** an accounting-source batch with `sourceCursor` 500 and `pageLimit` 25 whose page ends at mutation 525
- **WHEN** it is staged
- **THEN** the batch stores the incomplete finding in `findings` and 525 in `sourceCursorReached`

#### Scenario: Two pages get different keys
@e2e exclude covered by PHPUnit
- **GIVEN** two accounting-source batches of one administration, one covering cursors 0 to 25 and one 25 to 50
- **WHEN** their idempotency keys are computed
- **THEN** the keys differ, and the first batch's key computed again is the same
