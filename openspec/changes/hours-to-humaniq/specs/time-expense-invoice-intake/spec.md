# Spec: time-expense-invoice-intake (delta)

## ADDED Requirements

### Requirement: REQ-H2H-TII-001 · The pipelinq intake moves with the statutory cutover

The intake SHALL keep materialising each accepted entry as an `UrenRegistratie`
row until the WBSO and urencriterium guards cut over to humaniq (hours-to-humaniq
tasks 4.4 and 4.5). It SHALL move to humaniq in that same cutover, so an intake
hour is always counted where the statutory guards count it (decision 30 Nov 2026).
Before the cutover, no intake hour SHALL be written to humaniq.

#### Scenario: Before the cutover an intake hour is an UrenRegistratie row

- **GIVEN** the guards still read `UrenRegistratie`
- **WHEN** pipelinq sends an approved batch with one 120-minute entry
- **THEN** one `UrenRegistratie` row carries its `externalId`, `sourceApp` and `sourceBatchId`
- **AND** no humaniq `TimeEntry` is written for it
