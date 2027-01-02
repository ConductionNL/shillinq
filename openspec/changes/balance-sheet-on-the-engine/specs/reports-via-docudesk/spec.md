## MODIFIED Requirements

### Requirement: REQ-RVD-006: Template content authoring is declared, not fabricated by the leaf

This change SHALL declare the block vocabulary each of the four docudesk
templates must render, and MUST NOT fabricate the docudesk-side Twig/HTML
`content` itself — that is out of scope, handed back explicitly.

`lib/Settings/docudesk-templates.json` holds four entries
(`shillinq-winst-verlies`, `shillinq-jaarrekening`,
`shillinq-management-letter`, `shillinq-bbv-jaarstukken`) documenting the
`ReportSection` block vocabulary (`heading`/`text`/`textBreak`/`note`/
`amountTable`/`detailsTable`/`table`) each corresponding docudesk
`namespace: "shillinq"` Template object must be able to render. The balance
sheet has no entry: its document is written by OpenRegister's report engine
from the template `statement-balance-sheet` (csv, xlsx, ods, html and pdf),
so `shillinq-balans` and the `balance-sheet` catalogue row are gone. This
change does NOT create those four docudesk Template objects (Twig/HTML
`content`) — per hrmq's own `hrmq-docudesk-documents` precedent ("seeding
starter templates into docudesk" is an explicit Non-Goal, "follow-up —
cross-app write"), template content authoring is handed back as follow-up
work.

#### Scenario: Four declarations exist and document the block vocabulary
@e2e exclude covered by tests/Unit/Reporting/DocudeskReportDeclarationsTest.php::testEachDocumentReportDeclaresItsBlockVocabulary (phpunit: the four templateIds exist in docudesk-templates.json, each bound to its report catalogue id with a block vocabulary, and shillinq-balans is absent)
@e2e exclude a static declaration file with no screen; covered by phpunit tests/Unit/Reporting/DocudeskTemplateDeclarationsTest.php::testEveryReportTemplateIsDeclaredWithItsBlockVocabulary, which fails when a template or its blockVocabulary is missing.

- **GIVEN** `lib/Settings/docudesk-templates.json`
- **WHEN** parsed as JSON
- **THEN** it contains one entry per `templateId` in
  `['shillinq-winst-verlies', 'shillinq-jaarrekening',
  'shillinq-management-letter', 'shillinq-bbv-jaarstukken']`, each describing
  which `ReportSection` block types the corresponding report emits
- **AND** it contains no entry `shillinq-balans`

#### Scenario: No fabricated docudesk Template objects are claimed to exist
@e2e exclude a rule about the change's task list, not behaviour; its observable form is that every declaration says its template object is not created yet, covered by phpunit tests/Unit/Reporting/DocudeskTemplateDeclarationsTest.php::testNoDeclarationClaimsTheTemplateObjectExists.

- **GIVEN** this change's task list
- **WHEN** inspected for a task claiming to create docudesk `template`-schema
  OpenRegister objects
- **THEN** no such task exists — REQ-RVD-004's zero-match fail-closed path is
  the honest, current behaviour until a docudesk-side follow-up seeds the
  four templates
