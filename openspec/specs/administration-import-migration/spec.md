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

- GIVEN a validated batch
- WHEN its dry run completes
- THEN its owner gets a notification
