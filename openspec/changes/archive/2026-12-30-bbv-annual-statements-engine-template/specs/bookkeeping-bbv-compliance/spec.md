## ADDED Requirements

### Requirement: The BBV annual statements are rendered by OpenRegister's report engine

Shillinq SHALL ship the BBV annual statements as the report template `statement-bbv-annual-statements` in its register configuration, and SHALL render, export and schedule them through OpenRegister's report engine only.

#### Scenario: The template gives the same figures
- GIVEN a fixture of objects and the figures the current BBV annual statements code produces for it
- WHEN the template `statement-bbv-annual-statements` renders through the engine for the same period and filters
- THEN every figure equals the old output, or this change names each deliberate difference

#### Scenario: The screen and the route read the engine
- GIVEN the BBV annual statements in shillinq
- WHEN a user opens it or a caller asks for its figures or an export
- THEN the figures come from the engine (json output, or the engine's csv, xlsx, ods, html and pdf writers), exports and schedules use the engine's, and the user's read rights limit what is counted

#### Scenario: The app's own report code is gone
- GIVEN shillinq main after this change
- WHEN the tree is searched for `BbvJaarstukkenReportGenerator`
- THEN it no longer exists, its route is removed or answers from the engine render, and gate-119's count for the app is not higher

#### Scenario: Statements are chosen by fiscal year
- GIVEN BbvStatement objects for several fiscal years
- WHEN the template renders with the parameter fiscalYear
- THEN only the statements of that year are read; this is a deliberate difference: the old generator also filtered on `administrationId`, which BbvStatement does not declare, so that filter matched nothing and it fell back to every statement

#### Scenario: The annual-accounts part shows the stored values
- GIVEN a BbvStatement whose annualAccounts parts are stored as true, false or absent
- WHEN the template renders
- THEN the four parts appear in the old order and with the old titles, each with its stored value; this is a deliberate difference: the old generator wrote "Ja" or "Nee" and left an absent part empty

#### Scenario: The key facts keep the old titles and add the parts
- GIVEN a BbvStatement with documentType, entityType, jurisdiction, fiscalYear, currency and parts
- WHEN the template renders
- THEN the key facts appear with the old titles ("Soort lichaam" for the entity type) and an "Onderdelen" row lists the parts, comma-separated as the old line did; this is a deliberate difference: the engine shows the stored documentType and entityType, where the old generator wrote their labels ("Jaarstukken", "Gemeente")

#### Scenario: The mandatory paragraphs list what the statement holds
- GIVEN a BbvStatement whose paragraphs are stored as plain strings
- WHEN the template renders
- THEN the paragraphs section lists the stored paragraphs; this is a deliberate difference: the old generator showed a checklist of the seven required paragraphs, each "Aanwezig" or "Ontbreekt", and the engine's rows section cannot label a list of plain strings against a fixed set, so a missing paragraph is no longer shown as missing
