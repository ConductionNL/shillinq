## ADDED Requirements

### Requirement: REQ-PG-006 Supplier qualification data has no hand-written storage

`SupplierQualification` records SHALL be created, read and changed through OpenRegister's generic API only. The app SHALL NOT ship a mapper class or a table of its own for suppliers or their qualifications.

#### Scenario: A qualification is created through OpenRegister's generic API
- **GIVEN** Shillinq is installed and the `SupplierQualification` schema is loaded
- **WHEN** an authenticated user with the procurement role posts a new qualification to OpenRegister's generic endpoint
- **THEN** the save SHALL succeed with no Shillinq controller in between
- @e2e exclude specified ahead of its build: the test belongs to the story that builds this requirement in Shillinq

#### Scenario: No supplier storage exists outside OpenRegister
- **GIVEN** the Shillinq codebase
- **WHEN** it is scanned for `lib/Db/` mapper classes or tables naming `supplier_`
- **THEN** no such class or table SHALL exist; all supplier data flows through OpenRegister
- @e2e exclude specified ahead of its build: the test belongs to the story that builds this requirement in Shillinq

### Requirement: REQ-PG-007 A qualified status is reachable only through the qualify transition

The lifecycle of `SupplierQualification` is declared (`x-openregister-lifecycle`). A write that sets `statusCode` to `qualified` without the `qualify` transition SHALL be refused, whoever writes it.

#### Scenario: A direct write to the qualified status is rejected
- **GIVEN** a `draft` qualification and any actor (operator, integration or API client)
- **WHEN** they save it with `statusCode: "qualified"` without triggering `qualify`
- **THEN** the save SHALL fail with a "lifecycle transition required" error
- **AND** the qualification SHALL stay `draft`
- @e2e exclude specified ahead of its build: the test belongs to the story that builds this requirement in Shillinq

### Requirement: REQ-PG-008 An expiring required document reminds its owner three times

A required document of a qualification that carries an expiry date SHALL send a reminder to the user who qualified the supplier 90, 30 and 7 days before it expires. The reminders SHALL be declared with `x-openregister-notifications` on the schema, not sent by a job written for it.

#### Scenario: An expiring certificate sends three reminders
- **GIVEN** a qualification with an ISO certificate that expires on `2026-08-01`
- **WHEN** OpenRegister's notification engine runs on each day
- **THEN** one reminder SHALL go to the user named in `qualifiedBy` on `2026-05-03`, one on `2026-07-02` and one on `2026-07-25`
- **AND** no other reminder SHALL go for that certificate
- @e2e exclude specified ahead of its build: the test belongs to the story that builds this requirement in Shillinq

### Requirement: REQ-PG-009 Supplier performance is derived, not coded

A supplier's on-time delivery rate and order count SHALL be aggregations over its purchase orders, declared with `x-openregister-aggregations`. The app SHALL NOT ship a service or a scheduled job that computes supplier scores.

#### Scenario: A scorecard recomputes on the next delivery
- **GIVEN** a supplier whose purchase orders show an on-time delivery rate of 0.95
- **WHEN** a late delivery is recorded on one of them
- **THEN** the next read of the supplier's figures SHALL show the recomputed rate
- @e2e exclude specified ahead of its build: the test belongs to the story that builds this requirement in Shillinq

#### Scenario: No performance service exists
- **GIVEN** the Shillinq codebase
- **WHEN** it is scanned for `class *SupplierPerformanceService*` or a job that writes supplier scores
- **THEN** no such class or job SHALL exist
- @e2e exclude specified ahead of its build: the test belongs to the story that builds this requirement in Shillinq

### Requirement: REQ-PG-010 A company register number fills in the supplier from the source

Registering a supplier with only a company register number SHALL fill in its official name and address from the `company-register` slot of REQ-CLM-015, as a declared source enrichment. No Shillinq code SHALL perform the lookup.

#### Scenario: Entering a company number fills in the supplier
- **GIVEN** an operator registers a supplier with only its company register number
- **WHEN** the save runs
- **THEN** the record SHALL carry the official name and address returned by the source
- **AND** no Shillinq PHP code SHALL have made the call
- @e2e exclude specified ahead of its build: the test belongs to the story that builds this requirement in Shillinq

