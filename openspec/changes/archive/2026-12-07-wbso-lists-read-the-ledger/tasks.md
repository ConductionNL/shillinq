# Tasks: wbso-lists-read-the-ledger

## 1. Read the ledger

- [x] 1.1 `WbsoTransactionService` lists and finds `GLTransaction` rows of the
      administration in the list shape (number, type, date, description,
      amount from debit `GLLine` rows, status), with the status, type and
      date filters (REQ-WBSO-008).
- [x] 1.2 `WbsoDocumentService` lists and finds the financial documents of the
      administration in the list shape through `FinancialDocumentRows`, with
      the type, status and date filters; an unknown type is a 400
      (REQ-WBSO-008).

## 2. Retire what has no caller

- [x] 2.1 Remove the routes, controller actions and service methods for
      create/post/reverse transaction and create/file/archive document;
      `canCreate` answers false.
- [x] 2.2 Remove `DocumentArchiveCron` (and its info.xml entry),
      `WbsoDocumentArchival` and the unused `WbsoDocumentGuard`.
- [x] 2.3 openapi.json and the unit tests follow.
