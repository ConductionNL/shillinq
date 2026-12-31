## ADDED Requirements

### Requirement: The Iv3 dashboard counts the configured reporting year

The Iv3 dashboard's "this year" figures SHALL filter `reportingYear` on the year Shillinq is set to
report on: the `fiscalYear` app setting when it holds a four-digit year, else the current calendar
year. The filters SHALL name it as `@config.fiscalYear`, not as the deprecated `@currentFiscalYear`.

#### Scenario: The tiles count the configured reporting year

- **GIVEN** the app setting `fiscalYear` is `2026`
- **WHEN** the Iv3 dashboard opens in January 2027
- **THEN** the tiles "Exports this year", the accepted and rejected counts and the recent-exports list filter `reportingYear` on 2026

#### Scenario: No setting falls back to the calendar year

- **GIVEN** no `fiscalYear` app setting
- **WHEN** the Iv3 dashboard opens
- **THEN** the same widgets filter on the current calendar year

#### Scenario: The deprecated token is gone

- **GIVEN** shillinq main after this change
- **WHEN** `src/` is searched for `@currentFiscalYear`
- **THEN** there is no match, and the five filters use `@config.fiscalYear`
