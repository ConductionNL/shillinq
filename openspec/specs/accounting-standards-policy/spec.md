# accounting-standards-policy Specification

## Purpose
TBD - created by archiving change add-accounting-standards-policy. Update Purpose after archive.
## Requirements
### Requirement: REQ-ASP-001 — StandardsPolicy schema

The system SHALL provide a `StandardsPolicy` schema (OpenRegister register
fragment per ADR-037) holding an ordered list of frameworks, each with a `key`,
an `enabled` boolean and an integer `precedence`. The `key` enum SHALL cover the
EU + US bases of accounting: `ifrs`, `ifrs-eu`, `dutch-gaap`, `de-hgb`, `fr-pcg`,
`it-oic`, `es-pgc`, `dutch-tax`, `us-gaap`, `us-tax-basis`, `us-cash-basis`,
`us-modified-cash`, `us-frf-smes`, `ipsas`, `bbv`, `us-gasb`, `us-fasab`, `esrs`,
`ifrs-sustainability`.

#### Scenario: extended enum is accepted
@e2e exclude covered by tests/Unit/Standards/AccountingStandardsPolicyScenariosTest.php::testExtendedEnumIsAccepted (phpunit)

- **WHEN** a policy enables `de-hgb` and `us-gasb`
- **THEN** the schema accepts both keys and the resolver ranks them like any other

#### Scenario: digital-compliance keys are NOT bases of accounting
@e2e exclude covered by tests/Unit/Standards/AccountingStandardsPolicyScenariosTest.php::testDigitalComplianceKeysAreNotBasesOfAccounting (phpunit)

- **WHEN** an author tries to add `saf-t` or `vida` as a StandardsPolicy framework key
- **THEN** it is rejected — those are ComplianceCatalogue obligations (additive facts), not ranked bases

### Requirement: REQ-ASP-002 — Administrator can declare and order frameworks

An administrator SHALL be able to, from a **Settings → Accounting standards**
section, enable the frameworks that apply to the administration and order them by
precedence, persisted as a single `StandardsPolicy` object.

#### Scenario: enable and rank
@e2e exclude covered by tests/Unit/Standards/AccountingStandardsPolicyScenariosTest.php::testEnableRankAndReorderArePersisted (phpunit)

- **WHEN** the administrator enables IFRS and Dutch GAAP and ranks IFRS above Dutch GAAP
- **THEN** a `StandardsPolicy` object is saved with both frameworks `enabled: true` and IFRS at a lower (higher-priority) `precedence` than Dutch GAAP

#### Scenario: reorder updates precedence
@e2e exclude covered by tests/Unit/Standards/AccountingStandardsPolicyScenariosTest.php::testEnableRankAndReorderArePersisted (phpunit)

- **WHEN** the administrator drags Dutch GAAP above IFRS
- **THEN** the persisted `precedence` values reflect the new order

### Requirement: REQ-ASP-003 — Policy resolver

The system SHALL expose `StandardsPolicyService.resolve(topic)` returning the
**highest-precedence enabled framework key** for a conflict topic, or `null` when
no framework is enabled. The ranking logic SHALL be pure and unit-tested via
`resolveFromPolicy(frameworks, topic)`. The resolver SHALL NOT yet be applied to
real posting/valuation paths (the `topic` argument is reserved for future
per-topic applicability).

#### Scenario: highest enabled wins
@e2e exclude covered by tests/Unit/Service/StandardsPolicyServiceTest.php::testHighestPrecedenceEnabledWins (phpunit)

- **WHEN** the policy is `[IFRS enabled precedence 1, Dutch GAAP enabled precedence 2]`
- **THEN** `resolve("leases")` returns `"ifrs"`

#### Scenario: reordering changes the winner
@e2e exclude covered by tests/Unit/Service/StandardsPolicyServiceTest.php::testReorderingChangesWinner (phpunit)

- **WHEN** the policy is `[Dutch GAAP enabled precedence 1, IFRS enabled precedence 2]`
- **THEN** `resolve("leases")` returns `"dutch-gaap"`

#### Scenario: disabled frameworks are ignored
@e2e exclude covered by tests/Unit/Service/StandardsPolicyServiceTest.php::testDisabledFrameworksAreIgnored (phpunit)

- **WHEN** the highest-precedence framework is `enabled: false`
- **THEN** `resolve()` returns the next enabled framework by precedence

#### Scenario: empty policy
@e2e exclude covered by tests/Unit/Service/StandardsPolicyServiceTest.php::testEmptyPolicyResolvesToNull (phpunit)

- **WHEN** no framework is enabled
- **THEN** `resolve()` returns `null`

### Requirement: REQ-ASP-004 — versioned static ComplianceCatalogue (additive, not OR)

The system SHALL model digital-compliance / tax-data obligations as a **versioned
static catalogue in code** (`ComplianceCatalogue`, stamped with a `VERSION`/`asOf`),
NOT as OpenRegister config — because they are regulatory **facts** (identical for
every tenant, changing only with regulation). The catalogue SHALL be read-only and
**additive** (every applicable obligation is met — no ranking, no precedence
resolver) and SHALL expose query helpers for business logic (`applicableTo(country)`,
`byType()`). The only per-tenant input — which jurisdictions an administration
operates in — SHALL be derived from existing data, introducing no per-tenant schema.

#### Scenario: catalogue is versioned and well-formed
@e2e exclude covered by tests/Unit/Standards/ComplianceCatalogueTest.php::testCatalogueIsVersionedAndWellFormed (phpunit)

- **WHEN** business logic reads the catalogue
- **THEN** it returns a version string and entries each carrying `id`, `jurisdiction`, `type`, `standard`, `status` and `effectiveDate`, with unique ids

#### Scenario: applicability is derived per jurisdiction, additively
@e2e exclude covered in part by tests/Unit/Standards/AccountingStandardsPolicyScenariosTest.php::testApplicabilityAddsEuWideToACountrysOwn and tests/Unit/Standards/ComplianceCatalogueTest.php::testApplicableToEuMemberIncludesEuWide (phpunit): a member state gets its own entries plus the EU-wide ones and nobody else's. Shown for DE, because NL has no own entries in the catalogue yet

- **WHEN** `applicableTo("NL")` is called
- **THEN** it returns NL's own obligations plus EU-wide obligations (NL is an EU member), excluding other countries' mandates and US-only entries — all applying simultaneously with no "winner"

#### Scenario: non-EU jurisdiction excludes EU-wide obligations

- **WHEN** `applicableTo("US")` is called
- **THEN** only US entries are returned (EU-wide obligations do not leak in)

@e2e exclude covered by tests/Unit/Standards/ComplianceCatalogueTest.php::testApplicableToNonEuExcludesEuWide (phpunit)

### Requirement: REQ-ASP-005 — Operative rule corpus (RuleCatalogue, static code)

The system SHALL provide a versioned static **rule corpus** — the operative
bookkeeping rules derived from standards and laws (invoicing/EN 16931, VAT,
retention, ledger integrity, chart of accounts, reporting, and the
recognition/measurement/presentation requirements of the frameworks). Rules SHALL
be stored as per-domain JSON files under `lib/Standards/rules/` (one obligation
per rule, each carrying `id`, `domain`, `jurisdiction`, `framework`, `source`,
`statement`, `severity`, `machineCheckable`, `effectiveDate`, `sourceUrl`) and
loaded/merged by `RuleCatalogue`, with globally-unique ids. The corpus is the
machine-readable source for turning rules into specs/validations.

#### Scenario: corpus loads and is queryable

- **WHEN** business logic calls `RuleCatalogue::byJurisdiction("NL")`
- **THEN** it returns NL + EU-wide + global rules, with `machineCheckable()` a subset, all ids unique

@e2e exclude covered by tests/Unit/Standards/RuleCatalogueTest.php::testJurisdictionResolution, ::testMachineCheckableSubset, ::testEveryRuleWellFormedAndIdsUnique (phpunit)

### Requirement: REQ-ASP-006 — Standards machinery defines behaviour, not navigation

The rule corpus, the compliance catalogue and policy resolution SHALL be consumed
by business logic / validation / spec-generation as **reference data and
behaviour** — they SHALL NOT add menu entries or pages. The only standards UI is
the existing apply/order settings screen (`StandardsPolicyEditor`, a per-tenant
*choice*). Any surfacing of rule or compliance *status* SHALL be **report-only**
and is out of scope unless a report is explicitly required.

#### Scenario: no navigation is added for reference data
@e2e exclude covered by tests/Unit/Scenario/StandardsPolicySchemaScenariosTest.php::testNoNavigationIsAddedForReferenceData (phpunit)

- **WHEN** the rule corpus or compliance catalogue is added or extended
- **THEN** no new menu item or page is introduced — only static data + accessors consumed by behaviour

#### Scenario: choice keeps its one screen
@e2e exclude covered by tests/Unit/Standards/AccountingStandardsPolicyScenariosTest.php::testTheStandardsPolicyHasOneScreenInTheManifest (phpunit): the manifest declares exactly one StandardsPolicyEditor page

- **WHEN** an administrator needs to set which frameworks apply and in what order
- **THEN** they use the single existing `StandardsPolicyEditor` settings screen — the only standards-related UI

