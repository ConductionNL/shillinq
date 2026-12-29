# The `postDirect` callers and their accounts (task 8.6c)

On the booking-journal path a JournalEntry line's account number must be carried by exactly one
ledger account of the administration (`AccountLedgers::ledgerIdOf`); the mapped posting does not
check this. This file lists, for every service that saves a JournalEntry and runs `postDirect`,
where its account numbers come from and whether the switch would refuse any of them. The switch
waited until every row marked **blocks** was fixed. `PostDirectDefaultAccountsTest` pins the
default numbers against the shipped charts.

**Done (27 Dec 2026, task 8.6c5).** The blocking rows were fixed by 8.6c2 (clearing account,
shillinq#4398), 8.6c3 (role accounts per administration, shillinq#4399) and 8.6c4 (import lines by
ledger identity, shillinq#4400), and `postDirect` now says `booking: journal`. The tables below
are the audit as it stood before those fixes.

Checked on 26 Dec 2026 against main 7187b05a.

| Caller | Account numbers from | Finding |
| --- | --- | --- |
| `Accrual/AccrualBooking` | the rule's `targetGLAccount` and `contraGLAccount` | User data; an unknown number is refused, which is correct. |
| `Deferral/DeferralService` | the schedule's `resultAccount` and `balanceAccount` | User data, as above. |
| `Asset/DepreciationScheduleService` (through `AssetRecords`) | the figures' `expenseAccount` and `accumulatedAccount`; empty is already refused | User data, as above. |
| `Asset/ReinvestmentReserves` (through `AssetRecords`) | app config, default `0640` | **blocks**: no shipped chart carries 0640. |
| `FixedAssetDisposalService` | app config (gain, loss, clearing), no default | Configured numbers; an unknown one is refused. |
| `PublicSector/ReserveBalances`, `InterestAllocationService` | the reserve's and investment's accounts | User data. |
| `Bank/ManualMatchService` | the bank account's ledger account, the chosen counter account and the chosen VAT account (refused when a VAT amount has none) | User data. |
| `Bank/MatchPaymentPosting` | the bank's ledger account and the receivables or payables control account | Control defaults 1100 / 2000, carried by every shipped chart. |
| `PaymentReconciliationService` | the clearing account from `PaymentRevenueAccountResolver`, the request's `revenueAccount` | **blocks**: falls back to the literal account number `clearing` when none is configured. |
| `DebtorCreditService` | app config credit account, the request's revenue account | Empty config is refused or skipped before posting. |
| `InboundPayableService` | app config expense map and payable account | Configured numbers. |
| `ObjectRequestRefundService` | app config account | Configured number. |
| `Import/ImportPosting` | the mapping's `targetAccount` (opening), the batch's booking entries, their reversals | **blocks** for a source whose ledgers share a code (the 1600 case of REQ-LBT-005): the journal refuses a shared number. The opening balance and reversals must name the ledger by identity first. |
| `Payout/PayoutIntakeService` (through `PayoutPostingRule`) | provider accounts, defaults bank 1020, fees 4720, debtors 1100; clearing from the resolver | **blocks**: falls back to the literal `clearing`; 4720 is not in the ZZP or BBV chart. |
| `Payout/CaptureBookingService` | clearing from the resolver, debtors from config, default 1100 | **blocks**: falls back to the literal `clearing`. |
| `Webshop/WebshopOrderInvoicer` | the channel's `clearingAccount` (empty skips), receivables default 1100 | Carried by every shipped chart. |
| `MaterialiseGlTransactionAction` (the split of a partly deductible line) | input VAT role, default 1230 | See the chart rows. |

## The role defaults against the shipped charts

The role defaults (`MaterialiseGlTransactionAction::DEFAULT_ACCOUNTS`) are taken from the RGS MKB
chart, which carries each of them once. The other charts do not:

| Chart | Missing defaults |
| --- | --- |
| `rgs-3.5-mkb.json` | 0640 (reinvestment reserve) |
| `rgs-3.5-zzp.json` | 0640, 1230 (its input VAT is 1210), 2310, 4720 |
| `rgs-bbv.json` | 0640, 1230, 2310, 4720, 8000 |

The role accounts are app config, so one installation shares them across its administrations.
An installation that keeps an MKB and a ZZP administration cannot configure input VAT for both;
the switch would refuse the ZZP one. Resolving a role per administration, from the administration's
own chart, is the fix, and it is a design change of its own (task 8.6c3).
