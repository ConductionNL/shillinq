# bookkeeping-lease-disclosures Delta: lease-audit-pack-export

## ADDED Requirements

### Requirement: The auditor exports the audit pack of a lease

An auditor SHALL be able to export the audit pack of a lease contract from the contract's page. The export SHALL be scoped to an administration the caller is a member of on the server, SHALL answer "not found" for a lease outside it, and SHALL be recorded on the audit trail with the operator and the lease before it is handed over.

#### Scenario: The auditor exports a lease's audit pack
- **GIVEN** a lease contract in the auditor's administration with a payment schedule and reassessment events
- **WHEN** the auditor chooses "Export audit pack" on the lease contract page
- **THEN** they receive the pack's index (the lease, its schedule rows, its events oldest first and the IBR evidence references) as a JSON download
- @e2e exclude {the download is asserted by the unit test LeaseAuditPackControllerTest::testTheAuditorExportsALeasesAuditPack}

#### Scenario: A lease outside the administration is not exported
- **GIVEN** a lease contract in another administration
- **WHEN** the export is requested for it
- **THEN** the answer is "not found" and nothing about the lease is returned
- @e2e exclude {asserted by the unit tests LeaseAuditPackControllerTest::testALeaseOutsideTheAdministrationIsNotFound and testAnAdministrationOfAnotherIsNotFound}

#### Scenario: The export is recorded
- **GIVEN** an export of a lease's audit pack
- **WHEN** it completes
- **THEN** the audit trail names the operator who exported it and the lease
- @e2e exclude {asserted by the unit tests LeaseAuditPackExportRecorderTest and LeaseAuditPackControllerTest::testAnExportThatCannotBeRecordedIsNotHandedOver}
