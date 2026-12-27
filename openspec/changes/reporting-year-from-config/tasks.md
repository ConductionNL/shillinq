# Tasks: reporting-year-from-config

- [x] 1.1 Provide the `config` initial state with `fiscalYear` (app setting, else the current calendar year)
- [x] 1.2 Provide it as `cnAppConfig` from the app root in `src/main.js`
- [x] 1.3 Add the reporting-year field to the admin settings
- [x] 1.4 Replace the five `@currentFiscalYear` filters in `src/manifest.json` with `@config.fiscalYear`
- [x] 1.5 Tests: `ReportingYearStateListenerTest`, `SettingsServiceTest`, `iv3AanleveringLayout.spec.js`
