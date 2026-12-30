# report-delivery Specification

## Purpose

Reports run and arrive on a schedule, and the ledger feeds an outside BI
tool. From shillinq matrix rows `rep-scheduled` and `rep-bi-feed`.

## Requirements

### Requirement: A controller schedules a report (REQ-RDD-001)

Shillinq SHALL let a user create a report schedule with a catalogue report,
format, frequency, run day, period rule, recipients and destination folder,
from a schedules page or from the report dialog, and pause or resume it.

#### Scenario: The monthly budget report is scheduled

- GIVEN a controller on the report dialog with "Budget versus realisatie" as PDF
- WHEN they choose Schedule this report, monthly on day 5, previous period, for group controllers, into /Rapportages/Maand
- THEN the schedule is listed as active with its next run on the 5th of next month
- @e2e tests/e2e/reporting-data-delivery.spec.ts; the next run date is also proved by phpunit tests/Unit/Reporting/Schedule/ReportScheduleCalendarTest.php::testTheMonthlyScheduleRunsOnTheFifthOfNextMonth and the server-set status by tests/Unit/Controller/ReportScheduleControllerTest.php::testANewScheduleGetsItsStatusAndNextRunFromTheServer

### Requirement: A due schedule produces and delivers its report (REQ-RDD-002)

A background job SHALL produce every due scheduled report, file it in the
destination folder shared with the recipients, notify them with a link, and
set the next run. A failed run SHALL record its reason and notify the
schedule's owner.

@e2e exclude backend/job: a background job run has no browser surface; asserted by ScheduledReportRunnerTest and ScheduledReportDeliveryTest via PHPUnit

#### Scenario: The 5th of October
@e2e exclude covered by tests/Unit/Reporting/Schedule/ScheduledReportRunnerTest.php::testTheFifthOfOctober (phpunit): the September report is generated for the schedule's administration, filed under /Rapportages/Maand, the controllers are notified and the next run moves to 2026-11-05

- GIVEN the monthly schedule and the job running on 2026-10-05
- WHEN it completes
- THEN /Rapportages/Maand holds the September report and each controller has a notification linking to it
- @e2e exclude the report is rendered by docudesk, which the unit suite does not run; the September period is proved by phpunit tests/Unit/Reporting/Schedule/ReportScheduleCalendarTest.php::testTheRunOfTheFifthOfOctoberReportsOnSeptember and the notification by tests/Unit/Notification/ScheduledReportNotifierTest.php::testAReadyReportNamesTheReportAndPeriodInTheRecipientsLanguage. That the file lands in the folder is not asserted.

#### Scenario: A run fails
@e2e exclude covered by tests/Unit/Reporting/Schedule/ScheduledReportRunnerTest.php::testARunFails (phpunit): a failed generation keeps its reason on the schedule, tells the owner and moves the next run on; the docudesk-unavailable error is simulated, not a real missing app

- GIVEN docudesk is not installed
- WHEN the schedule runs
- THEN the schedule shows the reason and its owner is notified
- @e2e exclude docudesk cannot be removed in the unit suite; the failure notification carrying its reason is proved by phpunit tests/Unit/Notification/ScheduledReportNotifierTest.php::testAFailedReportCarriesItsReasonAsTheMessage. That the schedule itself shows the reason is not asserted.

### Requirement: The ledger is declared as a read-only feed (REQ-RDD-003)

Shillinq SHALL declare read-only feed datasets for posted ledger lines,
accounts, periods and relations, each bound to one administration, for
integriq to serve with its own credentials. A dataset without an
administration binding MUST be refused by the declaration's validation.


#### Scenario: A BI workspace pulls its own ledger
@e2e exclude covered in part by tests/Unit/Reporting/Feed/FeedDeclarationValidatorTest.php::testTheShippedDeclarationIsValid and ::testAnUnboundDatasetIsRefused (phpunit): the shipped feed declaration is valid and a dataset without an administration binding is refused. Not asserted: integriq serving the feed with a credential bound to one municipality, which is integriq's behaviour

- GIVEN integriq serves the declared feed with a credential bound to Gemeente Voorbeeld
- WHEN the municipality's BI tool pulls ledger-lines
- THEN it receives only Gemeente Voorbeeld's posted lines with account, period, dimensions and signed amount
- @e2e exclude the feed is served and scoped by integriq, which this repository does not contain; shillinq only declares it, and that the shipped declaration is valid is proved by phpunit tests/Unit/Reporting/Feed/FeedDeclarationValidatorTest.php::testTheShippedDeclarationIsValid. The credential scoping is not asserted here.
