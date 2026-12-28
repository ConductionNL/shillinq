# Tasks: hours-to-humaniq

## 1. Decide the split

- [x] 1.1 Write `design.md` choosing between the derived-cost-line shape and
      the opaque-allocation shape described in `proposal.md`. Record why.
- [x] 1.2 Confirm ADR-107 is promoted from Proposed to Accepted, or record
      that this change proceeds on a Proposed ADR and why that is safe.

## 2. Prove there is nothing to migrate

- [x] 2.1 Add an `occ` command that counts `UrenRegistratie` rows with a
      non-null `subjectApp`. Report per administration.
- [ ] 2.2 Run it on the dev instance and on every reachable install. Record
      the counts in `design.md`. A non-zero count reopens task 1.
  - Run on a cloud sandbox (25 Nov 2026): 3 entries, 0 with `subjectApp`,
    0 with `subjectId` ("Nothing to migrate."); recorded in `design.md`. The
    shared dev instance and the customer installs are not reachable from the
    cloud lanes, so 2.2 stays open for whoever can reach them.
  - 7 Dec 2026, laptop demo host (localhost-1; NC 34.0.0 + PostgreSQL 16, OpenRegister main 9b45fde8, zuiddrecht example set): `occ shillinq:hours:compare-period --from=2026-01-01 --until=2026-12-31` (shillinq development 20519370): adm-1 consultant-1 UrenRegistratie 2 entries 3.50 h vs humaniq 0, consultant-2 1 entry 3.00 h vs humaniq 0, DIFFERENT (exit 1); `compare-urencriterium --year=2026` every count equal. Not every count is zero, so 2.3 does not proceed: the period guards keep reading UrenRegistratie. The shared dev instance (:8080) is not run from the laptop lane.
  - 7 Dec 2026, laptop demo host (localhost-1, zuiddrecht example set): `occ shillinq:hours:subject-audit` reports adm-1: 3 entries, 0 with subjectApp, 0 with subjectId, 'Nothing to migrate' (recorded in design.md). Open only for the shared dev instance (:8080), which the laptop lane does not touch.
- [ ] 2.3 Only when every count is zero: proceed. Otherwise write a data
      migration first.
  - 8 Dec 2026, laptop demo host rerun (localhost-1; shillinq development e9a5bed, humaniq development 7a8e230,
    same zuiddrecht example set): unchanged. `compare-period --from=2026-01-01 --until=2026-12-31` exit 1, adm-1
    consultant-1 UrenRegistratie 2 entries 3.50 h vs humaniq 0, consultant-2 1 entry 3.00 h vs humaniq 0;
    `compare-urencriterium --year=2026` exit 0, every count equal. The subject-audit counts are zero here, so
    2.3 waits only on the shared dev instance. 4.4 and 4.5 stay closed: the three example-set hours exist only in
    `UrenRegistratie`, and no command copies them into humaniq `TimeEntry` yet.
  - 27 Dec 2026 (decided by Ruben on the story: seed, then prove): `occ shillinq:hours:seed-humaniq [--apply]` now copies each
    `UrenRegistratie` row into a humaniq `TimeEntry` (origin `shillinq-seed`, `sourceRef` names the row, so a rerun writes
    nothing). Next: run it with `--apply` on the laptop demo host, then `compare-period` and `compare-urencriterium`; when both
    exit 0, cut 4.4 and 4.5 over.

## 3. Move the hour

- [x] 3.1 Humaniq writes case-scoped hours: `TimeEntry.domainObjectRef` +
      `domainObjectType` are stamped on create from the logging app.
  - Already on humaniq development (checked 25 Nov 2026 at aea494a6): the
    hours leaf's `HoursBookingDialog` and `RunningTimerService::start()` write
    both fields from the host page, `ObjectWeekHours` and
    `TimeEstimateService` read them; nothing left to build here.
- [x] 3.2 Correct humaniq's `x-notes` example from `procest:case` to
      `dossiq:case`. The app id moved and nothing writes the field yet, so
      this costs nothing now and is unrecoverable once hours exist.
  - Already on humaniq development: `register.d/hr-cost-rate.json` names
    `dossiq:case`; no `procest:case` literal is left in humaniq's lib/ or src/.
- [x] 3.3 Shillinq reads hours from humaniq for the ledger, in the shape
      task 1.1 chose.
  - `HumaniqHoursReader::entriesInPeriod()`: one read per run over an
    administration and a period, keyed by `TimeEntry` uuid (the reference a
    booking keeps), null when humaniq does not answer and [] when it holds no
    hours (REQ-H2H-002). PHPUnit `HumaniqHoursReaderTest`. The register slug
    comes from `HrmqCostRateAdapter`, the one seam.

## 4. Repoint each consumer, statutory ones last

- [x] 4.1 `SubjectCostAggregator` (1 reference). Smallest, and it proves the
      read path.
  - The aggregator's hour rows already came from humaniq `TimeEntry` through
    `SubjectCostService` (`SubjectCostServiceTest`); the one reference was its
    docblock, which now names `TimeEntry`.
- [x] 4.2 `FinancialDashboardService` (3 references). Reporting only, no tax
      position.
  - The series and summary endpoints read humaniq `TimeEntry` through
    `HumaniqHoursReader::entriesBetween()`, one read per request over the
    month window (the summary's covers both windows). Billable is humaniq's
    own flag; rejected entries and entries without hours do not count. When
    humaniq does not answer, every hour figure is null and `hoursSource` is
    `unavailable` (REQ-H2H-002), so the tiles show a dash, never a zero.
    The golden fixture keeps the same hour figures. PHPUnit
    `FinancialDashboardServiceTest`, `FinancialDashboardGoldenTest`.
- [x] 4.3 `InvoiceGenerationService` (2 references) and
      `TimeIntakeService` (10). Invoicing.
  - `InvoiceGenerationService` half built (28 Nov 2026): the generate page
    ticks humaniq `TimeEntry` uuids, which `POST /api/v1/invoices/generate`
    refused as foreign lines (only `UrenRegistratie` ids counted) and the
    draft could not load. `BillableLinesService::tickedHumaniqHours()` now
    reads humaniq once per request, only for a project that is one of the
    customer's engagements in the administration, and keeps the ticked,
    approved, billable entries with hours; the controller passes them to
    `draftInvoice()`, which prices them by the person's assignment rate. While
    humaniq does not answer the uuids stay foreign. PHPUnit
    `BillableLinesServiceTest`, `InvoiceGenerationHumaniqHoursTest`,
    `InvoiceApiControllerTest::testGenerateBillsTheTickedHumaniqHoursOfTheCustomersProject`.
    Left: `TimeIntakeService`, which materialises the pipelinq batch as
    `UrenRegistratie` rows. Repointing it means shillinq writes humaniq
    `TimeEntry` rows (or refuses the batch without humaniq), and the proposal
    puts the humaniq write path with the dossiq case work, so it waits for
    that decision.
  - Decided 30 Nov 2026 (coordinator, delegated; FINISH-ORDER DECISIONS
    02:45Z, option (a)): the pipelinq intake stays on `UrenRegistratie` until
    the 4.4/4.5 cutover and moves to humaniq in that same step, because both
    statutory guards still read `UrenRegistratie` and an intake hour must be
    counted where they count. 4.3 is closed on its invoicing half; the
    `TimeIntakeService` move is part of 4.4/4.5.
- [ ] 4.4 `WBSOExportValidationGuard` (5 references). Subsidy. Run old and
      new side by side over the same period and assert identical output
      before cutting over.
      `TimeIntakeService` (10 references) moves to humaniq in this same
      cutover (decision 30 Nov 2026, see 4.3).
  - Proof instrument built (28 Nov 2026): `occ shillinq:hours:compare-period
    --from=YYYY-MM-DD --until=YYYY-MM-DD` lists each person's hour entries of
    the period per administration twice, from `UrenRegistratie` (read with the
    guard's own `date` filter) and from humaniq `TimeEntry`
    (`PeriodHoursCutoverComparison`: the number of entries and the hours; a
    rejected entry or one without hours does not count). It exits 0 when
    every side is equal, 1 when one differs, 2 when humaniq did not answer
    (nothing proven, never a zero). PHPUnit `PeriodHoursCutoverComparisonTest`,
    `HoursPeriodCompareCommandTest`. Left: run it on the dev instance and
    every reachable install over the export periods, record the result in
    `design.md`, and decide where the WBSO tags of a humaniq hour are kept
    (the booking that references the `TimeEntry` uuid has no field for that
    reference yet) before the guard reads humaniq.
  - Booking schema built (8 Dec 2026, decision 07:53Z option (b)): new
    schema `HourBooking` {timeEntryId, administrationId, wbsoTagId,
    activityCodeId, tagSource, wbsoTaggedAt, recognisedRate, glTransactionId}
    in `register.d/hours-to-humaniq-hour-booking.json`; `timeEntryId` is a
    weak reference to the humaniq `TimeEntry` uuid. PHPUnit
    `HourBookingSchemaTest`. Left: the side-by-side runs on the dev instance
    and the installs, then the guard and `TimeIntakeService` cutover;
    `UrenRegistratie` retires after 4.5.
- [ ] 4.5 `UrencriteriumGuard` (2 references). A wrong 1225-hour count costs
      a real person a real deduction. Same side-by-side proof as 4.4.
  - Proof instrument built (28 Nov 2026): `occ shillinq:hours:compare-urencriterium
    --year=YYYY` counts each person's year per administration twice through
    the same `UrencriteriumGuard::currentYtdHours()`: from `UrenRegistratie`
    and from humaniq `TimeEntry` (`UrencriteriumCutoverComparison`; a
    rejected entry or one without hours is `excluded`). It exits 0 when every
    count is equal, 1 when one differs, 2 when humaniq did not answer (nothing
    proven, never a zero). PHPUnit `UrencriteriumCutoverComparisonTest`,
    `HoursUrencriteriumCompareCommandTest`. Left: run it on the dev instance
    and every reachable install over a full year, record the result in
    `design.md`, and only then point the guard's aggregation at humaniq.

## 5. Retire the dead fields

- [x] 5.1 Write the schema-prune runbook step that deletes
      `lib/Settings/register.d/uren-domain-subject-link.json`, in `design.md`
      section 4.
  - Decided 30 Nov 2026 (coordinator, delegated; FINISH-ORDER DECISIONS
    02:45Z): dropping `subjectApp`/`subjectId` from `UrenRegistratie` is a
    schema prune, so it is a runbook step run by an operator once task 2.3
    holds on every install, not a code change a lane builds and merges.
- [x] 5.2 The same runbook step deletes
      `tests/Unit/Settings/UrenDomainSubjectLinkTest.php` together with the
      fragment (`design.md` section 4), so the suite never asserts a field the
      register no longer has.
- [x] 5.3 Update the four affected specs: `invoice-from-time-and-expense`,
      `time-expense-invoice-intake`, `wbso-uren-tagging-and-export`,
      `zzp-urencriterium-tracker`.
  - Delta specs added (5 Dec 2026): invoicing of ticked humaniq hours as
    built in 4.3 (REQ-H2H-IFT-001), the pipelinq intake staying on
    `UrenRegistratie` until the 4.4/4.5 cutover (REQ-H2H-TII-001), and the
    side-by-side proof that gates each statutory cutover (REQ-H2H-WBSO-001,
    REQ-H2H-URC-001). When 4.4/4.5 cut over, those two requirements are
    amended to name humaniq as the source.

## 6. Degrade honestly without humaniq

- [x] 6.1 Every hours surface shows a named empty state when humaniq is
      absent. Never a zero. The dossiq KPI reporting 0 hours on every case
      is the bug this change exists to stop repeating.
- [x] 6.2 Add a test that asserts the empty state, not the zero.
  - Built (25 Nov 2026): `GET /api/subject-cost` (`SubjectCostService::costFor`)
    answered 0 hours when humaniq did not answer; it now answers `hours` null,
    `costCents` null and `missingApp: Humaniq` (MODIFIED delta on
    `subject-cost-aggregation`). PHPUnit
    `SubjectCostServiceTest::testAbsentHumaniqIsNamedNotZero` and
    `testPresentHumaniqWithoutHoursIsZero`. The other humaniq-backed hours
    surfaces already name the absence: the case-costs report
    (`ClassifiedSubjectCostSource`, `missingApp: Humaniq`), the contract
    roll-up (a null cost marks the total incomplete) and dossiq's
    `case-kpis-hours`, now a placement of humaniq's `humaniq-hours` leaf
    that is not registered without humaniq.
