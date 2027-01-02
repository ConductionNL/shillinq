# The EMU balance report is a template on OpenRegister's report engine

## Why

The EMU balance report (REQ-EMU-003: the ten CBS intermediate rows from the BBV result to the EMU balance) is computed in shillinq's own `EmuReportingService::renderCbsTussenregels()`, with exports left to the caller. OpenRegister's report engine now has the two features this report needs: roll-ups with sign rules (openregister#17174) and arithmetic between metrics (openregister#17178). Moving the report onto the engine gives it the engine's exports, schedules and read-rights filtering, and removes report code from the app (story shillinq#4299, epic .github#1208 through shillinq#4281).

## What changes

- A template `emu-balance-report` in shillinq's register configuration (`lib/Settings/register.d/emu-balance-report-template.json`), in the `report-templates` register and owned by shillinq. Its data source is `EMUAdjustment` filtered on one `reportId`; each of the ten rows is a sum of `amount` over one adjustment `type`, signed by `direction` (balance-decreasing counts negative, balance-neutral counts zero), exactly as `sumByType()` does today. Row 1 is the report's BBV result and row 10 its calculated EMU balance, both read from the `EMUReport` object.
- A parity test renders the template on a fixture and compares every row with `renderCbsTussenregels()` on the same fixture, before that method is removed.
- The EMU reporting screen and its export read the engine render.
- `renderCbsTussenregels()` and `sumByType()` are removed with their tests. The classification, reconciliation, trend and alert methods of `EmuReportingService` are not report rendering and stay: they classify and check data, which the engine does not do.

## Deliberate differences

None intended. Rows 4 and 8 are always 0.00 in the current code; the template keeps them as fixed zero rows so the CBS layout keeps ten rows.
