# IV3 statement on the report engine

## Why

The IV3 statement (Informatie voor derden, for CBS) is computed by shillinq's own `Iv3ReportGenerator`, called through `ReportGenerationService`, `ReportCatalogue` and `ReportingController`, and it writes its XML itself. OpenRegister's report engine already counts, exports (csv, xlsx, ods, html, pdf, json) and schedules report templates with the reader's rights. Story: ConductionNL/shillinq#4289, part of epic ConductionNL/.github#1208 through ConductionNL/shillinq#4281.

## What changes

- Shillinq ships the template `statement-iv3-statement` as a seed object of OpenRegister's `report-templates` schema (`lib/Settings/register.d/reporting-statement-iv3-statement.json`). It sums `GLLine.amount` per the task field of the line's account (`accountRef.taskField`, a relation path) and side, and per side, for one administration and one period, without elimination lines.
- A parity test proves the template's expenses (debit) and revenue (credit) figures equal the generator's for a fixture.
- Next steps of the story, not in this first slice: the catalogue entry `iv3` names the template (`engineTemplate`), the IV3 XML export comes from the engine or OpenRegister's mapping engine, and `Iv3ReportGenerator` is removed.

## Deliberate differences from the old output

1. **No saldo column.** The old CSV writes `revenue - expenses` per task field. The engine's cross table has no per-group difference between two sums yet; the saldo follows from the two columns.
2. **Lines without a task field.** The old code counted a line whose account has no task field under `0.0`. The engine counts it under `unknown`.
3. **The period is a required parameter**, as in the trial balance template (`dateField: none`, a `GLLine` has no date of its own).
4. **Case costs.** The old CSV appends the case costs per task field from the case-type classification (REQ-IV3-010) as a section of its own. That section is not part of this template and moves with the removal step.

## Out of scope

The reporting screen and the shared generator classes (the last story of ConductionNL/shillinq#4281).
