# bookkeeping-iv3-reporting Specification (delta)

## ADDED Requirements

### Requirement: The Iv3 statement is a report template on the engine

Shillinq SHALL ship the report template `statement-iv3-statement` in its register configuration, owned by shillinq. The Iv3 statement, its exports and its schedules SHALL read the engine's render of that template, counted with the rights of whoever renders it. No IV3 class in shillinq SHALL render XML itself.

#### Scenario: The template gives the same figures

- GIVEN a fixture of `GLLine` and `Account` objects and the figures `Iv3ReportGenerator` produced for it
- WHEN the template `statement-iv3-statement` renders through the engine for the same administration and period
- THEN every figure equals the old output, or this change names each deliberate difference

#### Scenario: The screen and the route read the engine

- GIVEN the Iv3 statement in shillinq
- WHEN a user opens it or a caller asks for its figures or an export
- THEN the figures come from the engine (json output, or the engine's csv, xlsx, ods, html and pdf writers), exports and schedules use the engine's, and the user's read rights limit what is counted

#### Scenario: No IV3 class renders XML itself

- GIVEN shillinq main after this change
- WHEN the IV3 code is scanned for `XMLWriter`, `DOMDocument` or `simplexml_load`
- THEN `lib/Reporting/Generator/Iv3ReportGenerator.php` is gone and no IV3 class renders XML itself
