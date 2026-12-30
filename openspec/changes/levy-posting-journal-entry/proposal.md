## Why

A water board bookkeeper posts a purification levy assessment and expects the levy in the ledger without a second manual entry. The schema declared that posting, but its lifecycle named an action no handler answered to, and the schema still carried the Dutch name `WaterschapHeffingPosting`.

## What changes

- The schema is `WaterBoardLevyPosting`; `RenameCommitmentSchemas` renames the stored schema in place, so its objects move with it.
- The page fields `levyType` replace `heffingType` in the manifest, so the index and detail pages read a field the schema has.
- Posting an assessment books one balanced two-line manual journal entry through `MaterialiseGlTransactionAction`, declared on the `post` transition. `LevyPosting` maps the debit and credit account and the assessment amount.
