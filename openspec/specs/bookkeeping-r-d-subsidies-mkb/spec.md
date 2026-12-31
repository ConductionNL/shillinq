---
status: done
---

# Spec: bookkeeping-r-d-subsidies-mkb

**Status:** proposed
**Scope:** shillinq
**Tier:** T4-specialized (MKB / innovation)
**Depends on:** bookkeeping-subsidie-verantwoording

## Purpose

This specification defines the requirements for bookkeeping r d subsidies mkb in the Shillinq Nextcloud accounting application, establishing the data model, behaviour and acceptance scenarios for this capability.


## Requirements

### REQ-RDS-001: The system SHALL declare a `subsidieRegeling` enum on the existing Subsidie register for the R&D regelingen

The system SHALL satisfy this requirement: The system SHALL declare a `subsidieRegeling` enum on the existing Subsidie register for the R&D regelingen.

The T3 `Subsidie` register (from
`bookkeeping-subsidie-verantwoording`) MUST gain a
`subsidieRegeling` enum field with values `mit | sbir |
eu-horizon | efro | react-eu | other`. The `Subsidie` register
SHOULD carry a schema.org type of `schema:Grant` (a
`SubsidieProject` materialisation is exposed as
`schema:ResearchProject` where the subsidie funds R&D work).
Per ADR-031 + ADR-022 this is a schema overlay — no parallel
`RDSubsidie` register. When `subsidieRegeling ≠ 'other'`, the
regeling-specific kostencategorieën constraint (REQ-RDS-002)
MUST apply.

#### Scenario: An EU-Horizon subsidie gets the regeling label
@e2e exclude partly covered by tests/Unit/Settings/KostenpostCategoryEnumTest.php::testSubsidieAndKostenpostCarryTheRegelingSet (phpunit: `Subsidie.subsidyScheme` has the values mit, sbir, eu-horizon, efro, react-eu and other). Not asserted: that a save with `eu-horizon` succeeds, which needs OpenRegister. The field is named `subsidyScheme`, not `subsidieRegeling` as the spec says.

- **GIVEN** a new `Subsidie` record
- **WHEN** it is stored with `subsidieRegeling: 'eu-horizon'`
- **THEN** the save MUST succeed; **AND** further
  kostendossier inputs MUST exclusively accept the EU-Horizon
  kostencategorieën (REQ-RDS-002).

### REQ-RDS-002: Per-regeling kostencategorieën SHALL be constrained declaratively

Each `subsidieRegeling` value MUST have a specific set of
allowed `kostencategorie` values (declaratively via JSON Schema
`oneOf` or `if/then` construct):

| Regeling | Allowed kostencategorieën |
|---|---|
| `mit` | `personnel`, `materials`, `external-services`, `equipment-depreciation`, `other-direct` |
| `sbir` | `personnel`, `materials`, `equipment-depreciation`, `other-direct` |
| `eu-horizon` | `personnel`, `subcontracting`, `other-direct`, `indirect-25-percent` |
| `efro` | `personnel`, `external-services`, `materials`, `equipment`, `other`, `indirect-flat-rate` |
| `react-eu` | (same as EFRO + REACT-specific `green-recovery`) |

Per ADR-031, no PHP category validator.

#### Scenario: An invalid category for EU-Horizon is refused
@e2e exclude partly covered by tests/Unit/Settings/KostenpostCategoryEnumTest.php (phpunit: the `Kostenpost.expenseCategory` enum is exactly the union of the five regelingen's categories). Not covered, spec drift: the per-regeling narrowing is not enforced (the `Kostenpost` description says why: an allOf/if-then block aborts the import, openregister#2419), so `equipment` is accepted for EU-Horizon.

- **GIVEN** a `Subsidie` with `subsidieRegeling: 'eu-horizon'`
- **WHEN** a kostenpost with `kostencategorie: 'equipment'` is
  booked (Horizon does not allow that as a direct category)
- **THEN** the save MUST fail with a schema validation error.

### REQ-RDS-003: Per-regeling voortgangsrapportage SHALL be generated via a declarative aggregation

The voortgangsrapportage per R&D subsidie MUST be an
`x-openregister-aggregations` block that groups `kostenpost`
records per `kostencategorie` + `periodId`, filtered on the
parent subsidie. A docudesk template per regeling MUST render
the report in the format required by the subsidie provider
(e.g. EU Horizon Periodic Report layout, MIT voortgangsrapport).
No PHP report renderer.

#### Scenario: Horizon voortgangsrapportage groups costs per Horizon category
@e2e exclude not covered: no test renders the docudesk template or checks the Horizon layout, and no aggregation by `kostencategorie` and `periodId` is declared on the `Subsidie` schema.

- **GIVEN** a Horizon subsidie with kostenpost records in every
  Horizon category
- **WHEN** the voortgangsrapportage is rendered
- **THEN** the docudesk document MUST follow the Horizon
  canonical layout, with cumulative + periodic totals per
  Horizon category.

### REQ-RDS-004: Per-regeling audit-pack SHALL be assembled per regeling requirements via docudesk templates

The system SHALL satisfy this requirement: Per-regeling audit-pack SHALL be assembled per regeling requirements via docudesk templates.

Each R&D regeling has its own audit-trail requirements — EU
Horizon requires an `Audit Certificate` with explicit timesheet
evidence; MIT requires a declaration from the WBSO / S&O
administration; EFRO requires a procurement dossier per
purchase over a drempel. Per regeling, a docudesk template MUST
assemble an audit-pack from the OR audit-trail-immutable + the
subsidie's kostendossier + relevant external attachments (by
URI per ADR-022). No PHP audit-pack builder.

#### Scenario: EU-Horizon audit-pack includes timesheet references
@e2e exclude not covered: the audit-pack template is declared in lib/Settings/docudesk-templates.json, but no test renders it, and there is no S&O-uren-staat schema to reference.

- **GIVEN** a Horizon subsidie with personnel costs + related
  S&O-uren-staten
- **WHEN** the audit-pack is rendered
- **THEN** the docudesk document MUST contain, per personnel
  kostenpost, a URI reference to the related S&O-uren-staat.

### REQ-RDS-005: Budget monitoring per regeling SHALL surface warnings when a kostencategorie max is at risk of being exceeded

The system SHALL satisfy this requirement: Budget monitoring per regeling SHALL surface warnings when a kostencategorie max is at risk of being exceeded.

Each R&D regeling has per-kostencategorie sub-maxima (e.g.
Horizon indirect-25% is bound to 25% of direct costs). An
`x-openregister-calculations` block per regeling MUST verify
this and surface a warning when ≥90% of the max is reached. Per
ADR-031, declarative — no PHP budget watcher.

#### Scenario: Horizon indirect-25% warning at 90% usage
@e2e exclude not covered, spec drift: no `x-openregister-calculations` block or code compares indirect-25-percent costs with 25% of direct costs; the `Subsidie` schema declares no calculation.

- **GIVEN** a Horizon subsidie with €100 000 direct costs and
  €22 500 indirect-25% costs (projected over the remaining
  budget)
- **WHEN** the budget monitoring calculation runs
- **THEN** a warning MUST appear ("indirect-25% limit of
  €25 000 approaching; current usage 90%").

### REQ-RDS-006: R&D subsidies administration SHALL be reachable through a feature-flag-controlled manifest navigation entry

`src/manifest.json` MUST declare a feature-flag-controlled menu
entry (`featureFlags.mkb-r-d-subsidies`) under
`Bookkeeping > R&D Subsidies` with `type: index` per regeling +
`type: detail` per subsidie (budget, kostendossier,
voortgangsrapportage, audit-pack). Per ADR-024 Tier-4, no
bespoke Vue files.

#### Scenario: R&D subsidies menu toggles with the feature flag
@e2e exclude covered in part by tests/Unit/Scenario/RdSubsidiesMenuScenariosTest.php::testTheRdGrantsMenuEntryIsDeclaredAndRoutesToItsPage (phpunit): the manifest declares no `featureFlags.mkb-r-d-subsidies` flag, so the OFF half (menu not rendered) is spec drift and has no behaviour to assert

- **GIVEN** the manifest declares `featureFlags.mkb-r-d-subsidies`
- **WHEN** the flag is ON
- **THEN** the menu MUST appear.
- **WHEN** the flag is OFF
- **THEN** the menu MUST NOT render.
