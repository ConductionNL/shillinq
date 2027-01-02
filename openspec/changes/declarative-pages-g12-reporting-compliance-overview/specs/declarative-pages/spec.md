## ADDED Requirements

### Requirement: The Reporting & Compliance overview is manifest config

The page on `/reporting-compliance` SHALL be declared in the manifest as a page of a shared type, with a stats widget for the report count and link cards for the reports, and SHALL NOT be a routed `type: "custom"` page.

#### Scenario: The page is declared, not hand-written
- **GIVEN** the page `ReportingComplianceOverview` on `/reporting-compliance`
- **WHEN** it loads
- **THEN** the manifest declares it as a dashboard or cluster page with stats widgets and link cards, and `ReportingComplianceOverview` is no longer a routed `type: "custom"` page

#### Scenario: Every function of the old page is still reachable
- **GIVEN** any function `ReportingComplianceOverview` offers today: the report count, the link to the generated reports, opening a view report, and generating a report in a chosen format for the active administration
- **WHEN** the new page is live
- **THEN** it is still reachable from the page, with the same rights check

## REMOVED Requirements

### Requirement: A category filter narrows the overview

The hand-written overview had a category filter, a free-text search and a report-count block. The shared links page groups its cards under category captions and has no filter, search or count, so these three are removed with the page. Every report is still one card under its category. A filter for links pages is a follow-up in `@conduction/nextcloud-vue`, and the overview takes it when it ships.

#### Scenario: A category filter narrows the overview
- **WHEN** a user chooses one category in the overview's filter
- **THEN** only that category's group remains on the page
