## ADDED Requirements

### Requirement: REQ-PPP-001 A publication notice is its own register, separate from the tender

A publication on an EU, national or other platform SHALL be a `PublicationNotice` record rather than a field on `Tender`. One tender produces several notices over its life (a prior information notice, the contract notice, a corrigendum, an award notice, a contract-award notice), each with its own publication state. The app SHALL NOT add a hand-written database table or mapper for notices.

#### Scenario: One tender carries several notices

- **GIVEN** a tender that goes through publication, rectification and award
- **WHEN** its `PublicationNotice` records are queried
- **THEN** three records exist (contract notice, corrigendum, award notice), all referencing the same tender

#### Scenario: A notice has no hand-written storage

- **GIVEN** the Shillinq codebase
- **WHEN** `lib/Db/` is scanned for mapper classes whose name says publication or notice
- **THEN** none exists, and all notice data goes through the OpenRegister object API
- @e2e exclude specified ahead of its build: the architecture test belongs to the story that moves the publication code

### Requirement: REQ-PPP-002 Standard-form codes are a register, not hardcoded enums

The standard form codes of the publication platform (the TED eForms codes and the legacy F01 to F25 codes), each with its field schema, mandatory-field rules, allowed classification scope and allowed procedure types, SHALL be seeded in a `PublicationTemplate` register. The payload of a notice SHALL validate against its matched template.

#### Scenario: A payload that does not match its template is rejected

- **GIVEN** a notice for the TED platform, type contract notice, that claims the form code F02 but lacks the mandatory `procurement-object` block
- **WHEN** it moves from `draft` to `submitted`
- **THEN** OpenRegister's schema validation rejects the payload and names the missing block

### Requirement: REQ-PPP-003 The notice lifecycle is declarative

The `PublicationNotice` schema SHALL declare an `x-openregister-lifecycle` block. The app SHALL NOT write notice transition methods.

#### Scenario: A confirmation event sets the external reference

- **GIVEN** a notice in the state `submitted`
- **WHEN** the integration source delivers a `publication.confirmed` event that carries the platform's notice number
- **THEN** the notice moves to `confirmed`, and `externalRef` and `publishedAt` are set from the event payload

### Requirement: REQ-PPP-004 A material change to a published tender is a declarative calculation that recommends republication

When a contract notice or a corrigendum becomes `confirmed`, the notice SHALL keep the tender's values of the fields that the `MaterialChangeRule` register names, as published (`publishedValues`). Declarative `x-openregister-calculations` on the notice, `isMaterialChange` and `materialChangeSummary`, SHALL compare those values with the tender's live values and be recomputed when the tender changes. The flag sits on the confirmed notice, not on the generic record schema. While a confirmed notice of the tender carries `isMaterialChange: true`, the tender's detail page SHALL recommend publishing a corrigendum (or a contract modification notice after award) and offer to create a draft. What counts as material SHALL be data in the `MaterialChangeRule` register. The app SHALL NOT write a material-change detector service. The legal background is the Dutch Aanbestedingswet 2012 article 2.163 and the CJEU judgment in C-454/06 (pressetext).

#### Scenario: A classification code change after publication recommends a corrigendum

- **GIVEN** a tender with the classification code `72200000` whose contract notice is confirmed
- **WHEN** an operator changes the codes to `72200000, 72300000`
- **THEN** the notice's `isMaterialChange` resolves to `true` and `materialChangeSummary` names the field with both values
- **AND** the detail page recommends creating a corrigendum, and the operator MAY override it with a justification captured in the audit trail

#### Scenario: A whitespace edit to the description is not material

- **GIVEN** the same published tender
- **WHEN** an operator fixes a typo in the description
- **THEN** `isMaterialChange` resolves to `false` and no recommendation is shown

#### Scenario: What counts is the register's

- **GIVEN** the `MaterialChangeRule` row for the procedure type is inactive when the notice is confirmed
- **WHEN** the tender's procedure type changes afterwards
- **THEN** that notice's `isMaterialChange` stays `false`

### Requirement: REQ-PPP-005 Publication goes through the resolved integration slot, never a hand-written client

The move from `draft` to `submitted` SHALL send the payload through the integration source resolved from `targetPlatformSlot`. The app SHALL NOT write a submission client for a publication platform or any class that carries HTTP for publication.

#### Scenario: Publication has no hand-written transport

- **GIVEN** the Shillinq codebase after the build
- **WHEN** `lib/` is scanned in publication code for `curl_init`, `GuzzleHttp\Client` and the host names of the publication platforms (for example `ted.europa.eu`, `simap.europa.eu`, `tenderned.nl`)
- **THEN** no match exists, and the integration source is the only path
- @e2e exclude specified ahead of its build: the architecture test belongs to the story that moves the publication code

#### Scenario: A submission reaches the right slot

- **GIVEN** a notice in `draft` whose `targetPlatformSlot` is `tenderned-tenders`
- **WHEN** the operator submits it
- **THEN** an OpenRegister scheduled workflow is dispatched to the `tenderned-tenders` source with the payload, and no code of the app calls an HTTP client

### Requirement: REQ-PPP-006 Publication pages are reachable through the manifest navigation

The manifest SHALL declare, under Procurement: a Publications page (`type: index`) over `PublicationNotice` with a platform filter, a detail page per notice that shows the payload in readable form (rendered by the document app from `payloadDocumentRef`), the lifecycle state and the external reference, a Publication templates page over `PublicationTemplate` for administrators only, and a side panel on the tender detail page that lists the tender's notices with quick actions to draft the next applicable notice type. Every page SHALL use the generic page renderers of `@conduction/nextcloud-vue`.

#### Scenario: The publications page filters by platform

- **GIVEN** the manifest declares the Publications page with a platform facet
- **WHEN** a buyer opens it filtered to the TED platform
- **THEN** only notices for that platform are listed, and no filter controller of the app answered the request
