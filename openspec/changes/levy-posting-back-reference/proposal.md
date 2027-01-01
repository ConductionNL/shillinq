# A posted levy assessment points to its journal entry

## Why

Posting a `WaterBoardLevyPosting` books a balanced journal entry through `MaterialiseGlTransactionAction`, but the posting's `journalEntryId` stays empty. The action sets `glTransactionId`, a property the levy schema does not have, and it only writes a declared `backReferenceField` for an expense claim. So the levy's detail page cannot link to the entry it booked.

## What changes

- `MaterialiseGlTransactionAction` honours a declared `backReferenceField` for `WaterBoardLevyPosting` as well as for `ExpenseClaimEntry`. The list of sources that may name one is a constant, `BACK_REFERENCE_SOURCES`.
- The levy's `post` transition declares `backReferenceField: journalEntryId`, so the transaction id lands in the field the schema and the detail page already use.
- Booking twice stays prevented by the `sourceReference` lookup; a levy posted again gets the id of the transaction already booked for it.

## Impact

- `lib/Lifecycle/Action/MaterialiseGlTransactionAction.php`
- `lib/Settings/shillinq_register.json` (the levy's `post` action parameters and description)
- `tests/Unit/Lifecycle/Action/LevyPostingTest.php`

Story: ConductionNL/shillinq#4946.
