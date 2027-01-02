# The 13-week cash flow forecast is a report template

The bank-meeting export of the 13-week cash flow forecast (REQ-CF-016) is built by shillinq's own code today: `CashflowExportService` reads the horizon, its weeks, the receivables projections and the recurring costs, `CashflowReport` holds them, and `CashflowPdfRenderer` writes a text report and a PDF of 625 lines. `CashflowExportController` serves it on `POST /api/cashflow/export-pdf`.

This change moves the report onto OpenRegister's report engine. Shillinq ships one template, `cash-flow-forecast`, in its register configuration, and the screen's export action renders it through the engine. The engine then computes, exports (csv, xlsx, ods, html, pdf, json) and schedules it, and counts only what the reader may read. The four classes, their route and their tests are removed.

## What the template holds

- Parameters `horizonId` and `administrationId` (both required strings). The screen passes the horizon it shows, so the template does not need to pick "the latest horizon" itself.
- `weeks`: a `rows` section over `CashflowWeek` filtered on `horizonId`, columns week number, inflows, outflows, net movement, closing balance and buffer status, sorted by week number, at most 13 rows.
- `topCustomers`: a `grouped` section over `CashflowARProjection` filtered on `horizonId`: the outstanding amount summed per customer, largest first, the top 5 and no rest row.
- `recurringCosts`: a `rows` section over `CashflowRecurring` filtered on `administrationId`, columns label, category, direction, frequency, standard amount and the validity dates.

## Deliberate differences from the old export

- The customer's average payment deviation and reliability score are not columns of the grouped section: the engine's grouped section carries one figure per group. They stay on the receivables screen.
- The PDF's closing-balance bar chart (REQ-CF-016 §2) is drawn by the engine's own PDF writer only if it draws charts for a section; otherwise the export shows the closing balance as a column, and the chart stays on the dashboard screen.
- The fixed methodology paragraph at the end of the text report becomes the template's `description`.

## Depends on

The `rows` section type, with columns, sort and a row limit, from ConductionNL/openregister#17163. Until it is on openregister main, the template cannot be stored (the report-templates schema refuses an unknown section type).

Story: ConductionNL/shillinq#4304
