## MODIFIED Requirements

### Requirement: REQ-URC-003 Drempel-alerts op kritieke momenten

#### Scenario: Q3-alert bij prognose-tekort

- **GIVEN** on 30 September the running hours are 916 and the forecast 1180 against the 1225 norm
- **WHEN** the Q3 quarter-end batch runs
- **THEN** an alert of type `FORECAST_RISK_DROP` is generated next to the `QUARTER_END` alert
- **AND** its action perspective holds at least three concrete actions
