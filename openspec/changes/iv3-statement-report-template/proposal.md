# Iv3 statement on the report engine

## Why

The Iv3 statement is computed by shillinq's own `Iv3ReportGenerator`: it reads the `GLLine` objects of one administration and period, leaves out elimination lines, assigns each line to a task field (the line's own `taskField`, else its account's, else `0.0`) and sums the debit amounts as expenses and the credit amounts as revenue, then writes CSV or XML itself with `XMLWriter`. OpenRegister's report engine already counts, exports (csv, xlsx, ods, html, pdf, json) and schedules report templates with the reader's rights. Story: ConductionNL/shillinq#4289, part of epic ConductionNL/.github#1208 through ConductionNL/shillinq#4281, following the trial balance (ConductionNL/shillinq#4285).

## What changes

- Shillinq ships the template `statement-iv3-statement` as a seed object of OpenRegister's `report-templates` schema (`lib/Settings/register.d/reporting-statement-iv3-statement.json`): `GLLine.amount` summed per `taskField` and `side` (debit is expenses, credit is revenue), for one administration and one period, without elimination lines.
- A parity test proves the template's figures equal the generator's for a fixture.
- The catalogue entry for the Iv3 statement names the template, so the reporting screen, exports and schedules render through the engine, as the trial balance does.
- `Iv3ReportGenerator` and its own XML writing are removed; a scan test scoped to the IV3 code proves no class renders XML itself.

## Deliberate differences from the old output

To be completed with the parity test. Known so far:

1. **The task field fallback.** The old code takes the line's `taskField`, else the account's, else `0.0`, in one column. The engine groups by one field path at a time, so the draft template has a section per line task field and one per account task field (`accountRef.taskField`). Whether one section can take the first non-empty of the two is the open point of this change: the engine's grouped section groups on one field path (`AggregationQuery::grouped` with `groupBy: {field}`, OpenRegister `lib/Search/Service/Reporting/ReportGroupedSection.php`) and has no first-non-empty grouping. The way out without an engine change is two sections with complementary filters, lines with a `taskField` grouped on it and lines without one grouped on `accountRef.taskField`, if the engine's filters can select an empty field; otherwise the fallback becomes an openregister story.
2. **No own XML.** The Iv3 XML delivery format comes from the engine's writers or OpenRegister's mapping engine, not from shillinq.

## Out of scope

The subject costs per task field (`subjectCostsPerTaskField`), which read a separate service and are not part of the statement's figures.
