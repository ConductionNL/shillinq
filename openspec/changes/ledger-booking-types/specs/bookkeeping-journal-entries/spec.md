## ADDED Requirements

### Requirement: A booking has a type that fixes the side of every line (REQ-LBT-001)

A booking SHALL have one of seven booking types. The type SHALL fix the side of the main ledger and of the lines as in design D1, and a negative line amount SHALL flip the side of that line.

#### Scenario: An invoice sent debits receivables gross
- GIVEN a booking of type "invoice sent" on the receivables ledger with one line of 10,000.00 excluding VAT at the high rate
- WHEN it is turned into journal lines
- THEN the receivables ledger is debited 12,100.00, the revenue ledger credited 10,000.00 and the output-VAT ledger credited 2,100.00

#### Scenario: A credit note flips the sides
- GIVEN a booking of type "invoice sent" with one line of -1,000.00 excluding VAT at the high rate
- WHEN it is turned into journal lines
- THEN the revenue and output-VAT ledgers are debited and the receivables ledger is credited 1,210.00

### Requirement: The VAT line is generated from the VAT code (REQ-LBT-002)

A line SHALL carry a VAT code, and the booking SHALL say whether its amounts include or exclude VAT. The VAT line SHALL be generated on the VAT code's own ledger. Booking types that settle an open item SHALL carry no VAT line.

#### Scenario: An including amount is split into net and VAT
- GIVEN a booking of type "money spent" with one line of 121.00 including VAT at the high rate
- WHEN it is turned into journal lines
- THEN the cost ledger is debited 100.00, the input-VAT ledger debited 21.00 and the bank ledger credited 121.00

#### Scenario: Reverse charge nets to zero
- GIVEN a booking of type "invoice received" with a line under a reverse-charge VAT code
- WHEN it is turned into journal lines
- THEN the VAT is booked both as owed and as deductible and the supplier is credited the net amount

### Requirement: An entry that does not balance is refused (REQ-LBT-003)

The debit total of a journal entry SHALL equal its credit total, counted in cents. An entry that does not balance SHALL be refused and nothing SHALL be stored for it.

#### Scenario: An unbalanced memorial is refused
- GIVEN a memorial booking whose debit lines total 100.00 and credit lines total 99.99
- WHEN it is turned into journal lines
- THEN it is refused with both totals named

### Requirement: VAT codes are configuration and book only on linked ledgers (REQ-LBT-004)

A VAT code SHALL be a configured object with a code, a rate, a direction (output, input or none), the statutory tariff it applies, the ledger its VAT line posts to and, for reverse charge, the ledger the owed VAT posts to. The Dutch default codes SHALL ship as seed configuration. A code that carries VAT SHALL book only once its ledgers are linked by identity; until then it SHALL be reported as unlinked and refused on a line. A journal entry line SHALL name its ledger by identity.

#### Scenario: A seeded code that carries VAT waits for its ledger
- GIVEN the seeded default VAT codes and no linked VAT ledgers
- WHEN the VAT code table is built
- THEN "high-sales" and "eu-purchase" are reported as unlinked and "exempt" and "zero-sales" can book

#### Scenario: A reverse-charge code needs both ledgers
- GIVEN a reverse-charge VAT code with its input-VAT ledger linked and no owed-VAT ledger
- WHEN the VAT code table is built
- THEN the code is reported as unlinked until the owed-VAT ledger is linked too

#### Scenario: A linked seeded code generates its VAT line
- GIVEN the seeded "high-sales" code linked to an output-VAT ledger
- WHEN an invoice sent of 10,000.00 excluding VAT on that code is turned into journal lines
- THEN the output-VAT ledger is credited 2,100.00 and the receivables ledger debited 12,100.00

#### Scenario: Setup links the seeded sales codes to the administration's VAT ledger
- GIVEN an administration whose only VAT control account with account number 2110 is its output-VAT ledger, and the seeded "high-sales" and "low-sales" codes
- WHEN setup runs, twice
- THEN the administration has its own copy of each, linked to that ledger by identity, created once

#### Scenario: Setup links the seeded purchase codes to the administration's input-VAT ledger
- GIVEN an administration whose only VAT control account with account number 1230 is its input-VAT ledger, and the seeded "high-purchase", "low-purchase" and "eu-purchase" codes
- WHEN setup runs, twice
- THEN the administration has its own copy of "high-purchase" and "low-purchase", linked to that ledger by identity, created once
- AND "eu-purchase" stays unlinked and is listed with the reason that a reverse-charge code also needs its owed-VAT ledger, which a bookkeeper links

#### Scenario: Setup never overwrites a link and never guesses
- GIVEN an administration that already has its own "high-sales" code, and an administration with no VAT control account numbered 2110
- WHEN setup runs
- THEN the own code is left as it is, and the second administration's sales codes stay unlinked and are listed with the reason

### Requirement: A ledger code shared by two ledgers is a finding (REQ-LBT-005)

Ledgers SHALL be told apart by their identity. When more than one ledger read from a source carries the same code, every ledger SHALL be kept and the read SHALL report one `ledger-code-not-unique` warning per shared code, naming the ledgers.

#### Scenario: Payables and input VAT share code 1600
- GIVEN a source whose ledgers "Crediteuren" and "Voorbelasting" both carry code 1600
- WHEN the source is read
- THEN both ledgers are kept and one `ledger-code-not-unique` warning names both

### Requirement: A read-only reconciliation per ledger and per year (REQ-LBT-006)

The reconciliation SHALL compare, per ledger identity and per year, the movement derived from the journal lines (debit positive) with the source's own balance, and SHALL write nothing. Each row SHALL show the derived balance, the source balance and the difference. A difference SHALL count as explained only by a finding that names the row's ledger, and the booking rules SHALL count as proven only when every difference is zero or explained.

#### Scenario: Matching balances are proven
- GIVEN journal lines of invoices sent in 2025 and 2026 and source balances equal to their movements
- WHEN the table is built
- THEN every difference is zero and the rules count as proven

#### Scenario: A difference needs a finding
- GIVEN a source balance of 0.50 on a ledger with no journal lines
- WHEN the table is built without findings
- THEN that row shows a difference of -0.50 and the rules do not count as proven, until a finding naming that ledger explains it

#### Scenario: The reconciliation of a posted import
- GIVEN a posted import batch whose booking entries fall in 2025, and the batch's own ledgers with their codes
- WHEN `occ shillinq:ledger:reconcile-source <batchId>` runs
- THEN the source's 2025 balances are read through the read-only source connection, keyed by ledger identity, and compared with the lines of the entries the batch posted
- AND the batch's findings and the balance-code findings explain the rows of the ledgers they name
- AND the command writes nothing and exits 0 when proven, 1 when not, and 2 for an unknown batch

### Requirement: A staged booking posts as a journal entry, once per source reference (REQ-LBT-007)

When a batch is posted with transactions in scope, every staged transaction that carries a `booking` block SHALL be posted as one journal entry whose lines are the booking's balanced lines (REQ-LBT-001 to 003), each line naming its ledger by identity and carrying the account number that ledger's code is mapped onto. The VAT codes SHALL be the shared defaults followed by the administration's own codes. A booking that does not balance SHALL be reported as an `unbalanced-mutation` warning; a booking on a ledger without an account, or with a VAT code that cannot book, SHALL be reported as a `booking-not-bookable` warning. Neither SHALL be written. An entry SHALL carry its transaction's source reference, and a source reference that is already booked SHALL NOT be written again. Reversing the batch SHALL post one reversing entry for every booking entry it posted. A transaction without a `booking` block is not changed by this requirement.

#### Scenario: An invoice sent posts with its VAT line
- GIVEN a staged invoice sent of 100.00 excluding a 21% sales VAT code linked to its ledger
- WHEN the batch is posted
- THEN one entry is posted with revenue 100.00 credit, VAT 21.00 credit and receivables 121.00 debit, stamped with the transaction's source reference

#### Scenario: A second post of the same mutation books nothing
- GIVEN a staged booking that was already posted from the same source reference
- WHEN a later batch with that transaction is posted
- THEN no entry is written and the booking is listed as already booked

#### Scenario: An unbalanced memorial stays a finding
- GIVEN a staged memorial whose debit and credit totals differ
- WHEN the batch is posted
- THEN no entry is written for it and an `unbalanced-mutation` warning names its source reference

#### Scenario: Reversing a batch reverses its booking entries
- GIVEN a posted batch that booked one invoice sent
- WHEN the batch is reversed
- THEN a reversing entry with every side flipped is posted for that booking entry

### Requirement: Payments booked by hand are listed before a match's payment posts (REQ-LBT-008)

Before the confirm declaration of a bank match is switched to `booking: journal` (design D8d), a read-only check SHALL list, per administration, every posted journal entry that was booked by hand (journal type manual, no source ledger) and moves one of the administration's bank ledger accounts against a receivables or payables control account, dated in a period that is open or closing. A control account is an account marked `receivables` or `payables`, or the configured receivables or payables account a match posts against. An account that is also a bank ledger account counts as the bank. The check SHALL write nothing, and SHALL exit 0 when it lists nothing and 1 when it lists a memorial.

#### Scenario: A receipt booked by hand in an open period is listed
- GIVEN an open September period and a posted manual entry of 15 September debiting the bank's ledger 1100 and crediting receivables 1310
- WHEN `occ shillinq:ledger:payment-memorials <administration>` runs
- THEN the entry is listed with bank account 1100, control account 1310 and its amount, and the command exits 1

#### Scenario: Entries the payment posting would not double are left out
- GIVEN a posted manual payment in a closed period, an entry posted by the bank, a draft entry and a recurring entry
- WHEN the check runs
- THEN none of them is listed and the command exits 0

### Requirement: Lines the journal would refuse are listed before journal entries switch (REQ-LBT-009)

Before the JournalEntry `post` and `postDirect` declarations are switched to `booking: journal` (task 8.6b), a read-only check SHALL list, per administration, every line of a draft or pending journal entry whose account number no account of that administration carries, or that two of its accounts share, with the refusal the journal would give. Before the ExpenseClaimEntry post declarations switch (task 8.4c2), the same check SHALL do this for every approved expense claim, mapped as the post action maps it, and list a claim that cannot be mapped with the mapper's reason. The check SHALL write nothing, and SHALL exit 0 when it lists nothing and 1 when it lists a line.

#### Scenario: A line on a shared account number is listed
- GIVEN an administration with two accounts numbered 1600 and a draft entry with a line on 1600
- WHEN `occ shillinq:ledger:journal-switch-check <administration>` runs
- THEN the line is listed with the entry, account number 1600 and both account identities, and the command exits 1

#### Scenario: Posted entries and other administrations are left out
- GIVEN a posted entry on an unknown account number, and another administration's draft entry on it
- WHEN the check runs
- THEN neither is listed, and the command exits 0

#### Scenario: An approved expense claim on an account without an account object is listed
- GIVEN an approved expense claim whose meals receipt maps to account 4440, which no account of the administration carries
- WHEN `occ shillinq:ledger:journal-switch-check <administration> --expense-claims` runs
- THEN the claim is listed with account number 4440, and the command exits 1

### Requirement: A payment without a clearing account is refused (REQ-LBT-010)

A captured payment, a paid payment request and a provider payout SHALL book against the clearing account set in `paymentRevenueAccounts`. When none is configured, the booking SHALL be refused with a reason that names the clearing account setting, and no journal entry SHALL be saved. A booking SHALL NOT fall back to a placeholder account number.

#### Scenario: A capture without a clearing account is refused
- GIVEN no clearing account is configured for payments
- WHEN `CaptureBookingService` books a captured payment
- THEN no journal entry is saved, and the refusal names the clearing account setting

#### Scenario: A payment reconciliation without a clearing account is refused
- GIVEN no clearing account is configured for payments
- WHEN `PaymentReconciliationService` books a paid request
- THEN no journal entry is saved, and the request waits as captured but unapplied with a reason naming the clearing account setting

#### Scenario: A payout without a clearing account stays matched
- GIVEN no clearing account is configured for payments
- WHEN `PayoutPostingRule` builds the payout's lines
- THEN it refuses naming the clearing account setting, and `PayoutIntakeService` leaves the payout matched with its warning

#### Scenario: A configured clearing account posts as today
- GIVEN a clearing account 1100 is configured
- WHEN each of the three services books
- THEN its lines name 1100

### Requirement: Every journal entry the app posts itself books through the booking journal (REQ-LBT-011)

@e2e exclude backend-only posting declaration with no UI surface, covered by PHPUnit (JournalEntrySchemaTest, PostDirectDefaultAccountsTest, ChartRoleAccountsTest, JournalPostingsTest)

The JournalEntry `postDirect` declaration SHALL say `booking: journal`, as the approved `post` does, so an entry another service saves and posts (an import, an accrual, a deferral, a reserve or interest posting, a payment match, a capture, a payout, a debtor credit, a refund, a webshop invoice) SHALL book as a type 7 memorial with every line on its own ledger and side. A role account a caller resolves SHALL come from the administration's own chart: every role a shipped chart marks SHALL be carried by exactly one account of that chart, and a role the chart does not mark SHALL be refused naming the role and the administration before anything is posted.

#### Scenario: A system posting books as a memorial
- GIVEN a service that saves a JournalEntry and runs its `postDirect` transition
- WHEN the declaration says `booking: journal`
- THEN the entry books as a type 7 memorial, each line on its own ledger and side

#### Scenario: No caller is refused by the switch
- GIVEN an administration seeded from a shipped chart
- WHEN a caller of `postDirect` resolves a role account the chart marks
- THEN exactly one account of that chart carries the number, so the journal refuses none of its entries

#### Scenario: A caller that names an unknown account is found before the switch
- GIVEN an administration whose chart marks roles but not the role a caller needs
- WHEN the caller resolves that role
- THEN it is refused naming the role and the administration, before the posting, and `occ shillinq:ledger:journal-switch-check` lists any draft line whose account number no account carries

### Requirement: The import mapping screen names the target ledger when a number is shared (REQ-LBT-012)

@e2e exclude the screen's pick needs two ledgers that share an account number, which no shipped chart has, so a browser run cannot reach it; the pick, its storage on the mapping and the refusal are covered by Vitest (importMappingTargetLedger.spec.js) and PHPUnit (AccountLedgersTest)

The import wizard's mapping step SHALL offer a ledger to pick on a mapping whose target account number two or more ledgers of the administration carry, and SHALL store the pick as the mapping's `targetLedgerId`. A mapping line whose `ledgerId` names a ledger that carries another account number, or no ledger, SHALL be refused naming the identity.

#### Scenario: The mapping screen sets the target ledger
- GIVEN a mapping whose target account number two ledgers carry
- WHEN the bookkeeper picks one of them
- THEN the mapping stores its `targetLedgerId`

#### Scenario: A ledger that does not carry the number is refused
- GIVEN a line whose `ledgerId` names a ledger with another account number, or no ledger
- WHEN the opening entry posts
- THEN the post is refused naming the identity
