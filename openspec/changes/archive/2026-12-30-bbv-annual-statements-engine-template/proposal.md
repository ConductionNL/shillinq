# The BBV annual statements are a report template on OpenRegister's engine

## Why

Shillinq renders the BBV annual statements (jaarstukken, programmaverantwoording) with its own generator, `Reporting/Generator/BbvJaarstukkenReportGenerator` (597 lines), reached through `ReportGenerationService`, `ReportCatalogue` and `ReportingController`. OpenRegister's report engine now computes, exports and schedules reports from a template, so the app should carry no report code of its own (epic ConductionNL/.github#1208, SH-1, story #4288).

## What the generator produces today

For one fiscal year it reads one `BbvStatement` object (chosen by id, else by administration and period) and renders, in order:

1. Kerngegevens: the statement's key facts.
2. Programmaplan (art. 8): the programmes and their general items.
3. Verplichte paragrafen (art. 9 BBV).
4. Overzicht taakvelden: code, name, estimated revenue and estimated expense per task field, with a total row.
5. Jaarrekening (art. 24): the composition of the annual accounts.
6. Vaste activa (arts. 59/62): the capitalised fixed assets.

## What changes

- A template `statement-bbv-annual-statements` ships in shillinq's register configuration (`lib/Settings/register.d/`), owned by shillinq, with the parameters administration and period and one section per part above; the programme plan's general items have a section of their own (`general-items`).
- A parity test renders the template on a fixture and compares every figure with the old generator's output; deliberate differences are named in the spec delta.
- The reporting screen, the route, exports and schedules read the engine's render.
- The generator, its catalogue entry, its route and its tests are removed.

## Out of scope

The shared generator base classes and the reporting screen as a whole (story #4292), and the other statements (#4283 to #4291).
