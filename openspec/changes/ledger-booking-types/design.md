# Design: ledger-booking-types

## D1. A booking type fixes the sides

| Type | Main ledger | Lines (net) | Generated VAT line | Main ledger side |
|---|---|---|---|---|
| 1 Invoice received | Accounts payable | Debit | Debit, input-VAT ledger of the VAT code | Credit, gross |
| 2 Invoice sent | Accounts receivable | Credit | Credit, output-VAT ledger of the VAT code | Debit, gross |
| 3 Invoice payment received | Bank/cash | Credit (receivables) | none | Debit |
| 4 Invoice payment sent | Bank/cash | Debit (payables) | none | Credit |
| 5 Money received | Bank/cash | Credit | Credit, output-VAT ledger | Debit |
| 6 Money spent | Bank/cash | Debit | Debit, input-VAT ledger | Credit |
| 7 Memorial | none | each line its own side | as booked | none |

The lines take the side opposite the main ledger; the VAT line takes the side of its line. A negative amount (a credit note) flips the side of that line. Types 3 and 4 settle an open item and carry no VAT.

## D2. Amounts in cents

All arithmetic is in integer cents. VAT on an excluding amount is `round(net * rate / 100)`; on an including amount it is `gross - round(gross * 100 / (100 + rate))`. Rounding half away from zero, per line, as the source does.

## D3. The balance refusal

`JournalBalance` sums debit and credit cents per entry. Unequal totals raise `UnbalancedJournalException` carrying both totals. Nothing is written for a refused entry. Lines that net to zero on the same ledger are kept; the balance is a sum, not a set.

## D4. Ledgers by identity

A journal line names its ledger by `ledgerId` (the ledger's uuid or source reference). `accountNumber` stays on the line for display and for existing readers, but is never the join key for a booking built here. A ledger code shared by two ledgers is a finding (`ledger-code-not-unique`), not an error.

## D5. VAT codes as configuration

A VAT code is `{code, rate, direction: output|input|none, ledgerId, reverseCharge: bool}`. Reverse charge books the VAT both ways (owed and deductible), so it nets to zero on the entry. The Dutch defaults (high 21, low 9, zero, exempt, reverse charge for purchases and for sales, EU goods, services and distance sales, non-EU export and import) ship as seed configuration in a register fragment.

## D6. Generic names only

No class, schema or field in shillinq names the source package. Its booking system is the model; its name appears only in the integriq configuration package that maps onto these types.

## D7. VatCode next to VatTariff

shillinq already has `VatTariff`: the statutory rate as the law states it (high, low, zero, exempt, reverse charge, intra-EU, export, import), used by VAT returns and invoice generation. A `VatCode` is how a booking line uses a tariff: it adds the direction (sales or purchases), the return box and the ledgers the VAT line posts to, and points at its tariff with `tariffCode`. The tariff is not changed, so its existing readers keep working.

The seeded codes carry no `ledgerId`: a seed cannot know an administration's ledgers, and a code is never joined to a ledger by its account code (D4). `ledgerHint` names the usual account code to help the bookkeeper link it. `VatCodeTable` builds what `BookingJournal` reads and lists the codes that carry VAT but have no linked ledger, so they are refused on a line ("Unknown VAT code") instead of booking VAT nowhere. A later object with the same code replaces an earlier one: defaults first, then the administration's own codes.

### D7a. Setup links the seeded sales codes, once per administration

Decided 23 Dec 2026 (coordinator, option a). A repair step (`LinkSeededVatCodes`) gives each administration its own copy of every seeded sales code that books VAT, linked to the ledger its `ledgerHint` names. It links only when exactly one of the administration's accounts carries that number and is marked as a VAT control account (`controlAccountFor: vat`), so a chart where the number means something else is left alone, and two ledgers on one number are never chosen between. A code the administration already has its own copy of is never touched, so a bookkeeper's link is never overwritten and the step runs safely on every upgrade. Every code it cannot link is listed in the upgrade output, per administration, with the reason. There is no join by code at booking time: the journal path refuses an invoice whose code is still unlinked.

The seeded hints now name the shipped chart's VAT ledgers: 2110 BTW-schuld for sales and 1230 BTW-vordering for purchases. The earlier hints (1512, 1520) match no VAT ledger in the shipped charts, and 1520 is "Computers en ICT-apparatuur" there. Purchase codes link the same way since task 8.4a0: a seeded purchase code that books VAT links to the one VAT control account numbered 1230. A reverse-charge code is never linked by its hint, because it also needs the ledger its owed VAT posts to and no hint names that one; it is listed for a bookkeeper to link, and the journal path refuses it by name until then.

### D7b. The switch, and an administration created after setup

The ARInvoice `issue` action declares `booking: journal` (task 8.3c3d2). An invoice whose tariff only an unlinked code applies is refused with a message naming that code, the tariff and the direction; a tariff that a linked code also applies books on that code. The table keeps the waiting codes (`pending`, with their tariff and direction) next to the bookable ones, so `codeFor` can name them.

An administration created after the upgrade is linked when its chart is seeded (task 8.3c3d3): `seedRgsTemplate` (shipped and office charts) and `seedLegislationPack` run the same per-administration linker as the repair step (`AdministrationVatCodeLinker`) right after a successful seed, and report the result as `vatCodes` on the seed answer. A failing link is logged and never fails the seed; the repair step links on the next upgrade. An administration whose chart is imported rather than seeded still waits for the upgrade or a bookkeeper.

Per shipped chart: the RGS MKB chart marks 2110 BTW-schuld as the VAT control account and links. The RGS ZZP chart carried 2110 BTW-schuld without `controlAccountFor`, so a ZZP administration seeded after the upgrade could not link; its 2110 now carries `controlAccountFor: vat` like the MKB chart (existing ZZP administrations get it from `BackfillControlAccountRoles`, which runs before the link step). The BBV chart has no output-VAT ledger: its 2110 is "Reserve infrastructuur", so the codes stay unlinked and a BBV invoice with VAT is refused naming the code until a bookkeeper links a VAT ledger. The mapper posted that VAT on the action's default account 2110, which in a BBV chart is that reserve: a finding the refusal now makes visible rather than a posting it changes silently.

## D8. Native bookings go through the same journal, one source schema at a time

shillinq's own documents already post a separate VAT line (`MaterialiseGlTransactionAction`): ARInvoice credits output VAT for `vatAmount`, APInvoice debits input VAT for `taxAmount`, ExpenseClaimEntry goes through `ExpenseClaimPosting`. What they lack is the booking type, the VAT code and the ledger identity. Task 8 moves them onto `BookingJournal` without changing a single posted amount:

| Source | Booking type | Main ledger | Lines |
|---|---|---|---|
| ARInvoice `issue` | 2 Invoice sent | receivables control account | revenue (or advances, for a down payment) per invoice line, charges and allowances as lines |
| APInvoice `post` | 1 Invoice received | payables control account | each line's account |
| ExpenseClaimEntry | 1 Invoice received | expense payable account | each receipt, mileage and per diem line |
| bank match of an open item | 3 / 4 Invoice payment received / sent | bank ledger | the receivables / payables control account |
| bank line without an open item | 5 / 6 Money received / spent | bank ledger | the booked account |
| JournalEntry `post` | 7 Memorial | none | its lines 1:1 |

- **The document's VAT wins.** An invoice states its VAT; that is the legal amount, and per-line rounding (D2) can differ from it by a cent. A booking line therefore may carry the VAT it states (`vatAmount`, in cents); `BookingJournal` uses a stated VAT and only computes VAT for a line without one. Imported e-Boekhouden rows state their VAT too, so this also matches the source more closely.
- **The VAT code comes from the tariff.** A native line names a tariff (`VatTariff`), not a VAT code. The VAT code is the administration's code with that `tariffCode` and the document's direction (sales for type 2 and 5, purchases for 1 and 6), so the VAT ledger is the one the bookkeeper linked (D7). A tariff without a linked code refuses the post, naming the tariff, the same refusal as an unknown VAT code today.
- **Ledgers by identity.** A native line's `ledgerId` is the uuid of its `LedgerAccount`; `accountNumber` stays on the line for the existing readers (D4).
- **Parity before the switch.** For each source schema, a golden test runs the current mapper and the booking path over the same fixtures (including credit notes, reverse charge, down payments, the deductible-share split and FX) and requires the same totals per ledger and side. Not the same lines: the ARInvoice mapper books one VAT line per tariff group, split over the invoice's `vatAmount` and `vatBreakdown` (`VatLineStamper::splitVat`), where `BookingJournal` books one per line, so 8.3 passes the group split down to the lines as their stated VAT (8.1) rather than recomputing it. Only then does that schema's declaration switch to the booking path; the others keep their mapper. The deductible-share split (REQ-TVRD-004) stays a step after `BookingJournal`, applied to its cost and VAT lines.
- **Not in scope.** Pass-through expense claims (they have no mapper today) and stock and cost-of-goods postings (`CogsPosterService`), which book per stock move and are not documents with a booking type.


### D8a. An invoice without lines names its VAT code through its breakdown

An invoice without lines has a VAT amount but no line that names a tariff, so no VAT code follows from it. It books its net as one line and takes the code from the invoice's own VAT breakdown when that has exactly one group. With none or several groups and a VAT amount, the booking is refused naming the invoice. A code is never guessed (for example the high rate), because the code decides the VAT return box and a wrong box misstates the return. An invoice without lines and without VAT needs no code.

### D8c. A receipt's VAT has no code until a receipt names a tariff

A receipt states a VAT amount but no tariff or rate, so no VAT code follows from it, and D8a forbids guessing one. An expense claim on the journal path therefore books a receipt's deductible VAT as a line of its own on the input VAT ledger, exactly as `ExpenseClaimPosting` does today. Finding: that line carries no VAT stamp, so receipt VAT does not reach box 5b of the VAT return from the books. Fixing it needs a tariff on the receipt (captured or picked), which is a change of the expenses capability, not of this one.

### D8b. Foreign currency is converted after the journal

A booking is built and balanced in the invoice's own currency. Converting to the administration's base currency stays the existing step after it (`bookAtRate`: per line at the typed or booking-date rate, with the rate snapshot and the balance check in base). So the booking types do not learn about rates, and FX keeps one home.

### D8d. A bank match of an open item posts its payment

Finding (23 Dec 2026): a confirmed invoice match settles the invoices (`InvoiceSettlementService`) but posts no entry. So the bank ledger and the receivables or payables account do not move when an invoice is paid. Only a bank line booked to a ledger (type 5 or 6) reaches the books. On the ledger principle a payment is a booking, so task 8.5c posts it:

- **One entry per confirmed match.** It is type 3 for money in and type 4 for money out. It books the bank's ledger account against the receivables or payables control account, for the line amount (`BankLineBooking::paymentRows`). A match on several invoices books one counter line per invoice for its share, so the sub-ledger stays per invoice. A part payment books what was paid, not the invoice total.
- **Idempotent per match.** The source reference is `ReconciliationMatch:<id>`, the same way the other posting sources work.
- **Behind a declaration.** A lifecycle action on the match's `confirm` transition posts only with `booking: journal`; without it nothing is posted, as today. Switching it on changes the bank and control balances. An administration that booked its payments by hand as memorials would then count them twice. So the switch comes with a read-only check that lists hand-booked payment memorials in open periods.
- **A posting refusal does not undo the settlement.** A bank account or control account without a ledger refuses the posting by name. The match stays confirmed and the refusal is recorded on the match as a finding, so a settlement never waits on the books.

### D8e. A role account comes from the administration's own chart

Finding (26 Dec 2026, shillinq#4399): the role accounts an automatic posting uses (receivables, revenue, output VAT, input VAT, payables, advances) were app configuration with RGS 3.5 MKB defaults. One installation therefore shared them across all its administrations, and the ZZP chart has no 1230 or 2310 and the BBV chart no 8000, so a ZZP or public-sector administration's posting named an account its own chart lacks and the booking journal refused it.

- **The chart marks its role accounts.** `Account.postingRole` names the role an account plays. Each shipped chart seed sets it (MKB 1230 input VAT, ZZP 1210, and so on), the seed copies it into the administration, and an office template carries it like `controlAccountFor`.
- **Resolved per administration.** `ChartRoleAccounts` reads the posting administration's accounts once per request and takes the account marked with the role; two marks for one role resolve to the lowest number.
- **App configuration overrides.** A configured account, when set, still wins for every administration of the installation, as before.
- **A missing role is refused by name.** An administration whose chart marks roles but has none for the one a posting needs is refused, naming the role and the administration. The BBV chart marks receivables (1100), payables (5100), bank (1020) and input VAT (the BCF claim, 1150); it has no clearly fitting revenue, output VAT, advances, bank fees or reserve account, and the seed's `_meta.unmarkedPostingRoles` says why for each.
- **The same roles serve payouts and the reinvestment reserve.** A provider payout reads `bank`, `bank-fees` and `receivables` (a provider's configured account still wins), and the reinvestment reserve reads `reinvestment-reserve`. No shipped chart carried the old default 0640, so the MKB chart gains 3150 and the ZZP chart 3040, each a Herinvesteringsreserve under its equity group.
- **Older administrations keep the MKB default.** An administration whose accounts carry no mark at all was seeded before this change and keeps the default it used until now. The repair step `BackfillPostingRoles` marks them on upgrade: an existing account gets a role when its number and name match a role account of a shipped seed, so 1210 becomes input VAT only where it is named BTW-vordering (ZZP) and stays unmarked where it is prepaid costs (MKB). An administration whose renamed account is not matched while others are gets that role refused by name, which the bookkeeper fixes by marking the account.
