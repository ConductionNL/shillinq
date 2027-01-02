# bookkeeping-bbv-compliance Specification (delta)

## ADDED Requirements

### Requirement: The BBV compliance dashboard is a report template on the engine

Shillinq SHALL ship the report template `bbv-compliance-dashboard` in its register configuration, owned by shillinq. The BBV compliance dashboard, its exports and its schedules SHALL read the engine's render of that template, counted with the rights of whoever renders it. Shillinq SHALL carry no report code of its own for this dashboard.

#### Scenario: The template gives the same figures

- GIVEN a fixture of `BBVProgramme` objects and the figures the old dashboard code produced for it
- WHEN the template `bbv-compliance-dashboard` renders through the engine for the same administration and fiscal year
- THEN every figure equals the old output, or this change names each deliberate difference

#### Scenario: The screen and the route read the engine

- GIVEN the BBV compliance dashboard in shillinq
- WHEN a user opens it or a caller asks for its figures or an export
- THEN the figures come from the engine (json output, or the engine's csv, xlsx, ods, html and pdf writers), exports and schedules use the engine's, and the user's read rights limit what is counted

#### Scenario: The app's own report code is gone

- GIVEN shillinq main after this change
- WHEN the tree is searched for `BBVDashboardController`, `BBVComplianceWidget`, `ComplianceService` and `GLTransactionComplianceCacheListener`
- THEN they no longer exist and `/api/bbv-dashboard` is removed
