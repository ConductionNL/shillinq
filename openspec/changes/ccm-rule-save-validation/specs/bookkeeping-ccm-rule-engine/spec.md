## MODIFIED Requirements

### Requirement: Rule DSL is validated on registration

A `CcmRule` whose `ruleLogic` uses an unknown operator, or a malformed compound, is refused when it is saved, and no rule is stored.

#### Scenario: Rule DSL is validated on registration

- **GIVEN** a `ccm-rule` with invalid DSL (e.g., unknown operator)
- **WHEN** the rule is saved
- **THEN** a validation error MUST be raised; the rule MUST NOT be created

### Requirement: Custom rules start disabled

A newly created `CcmRule` that does not set `enabled` is stored with `enabled: false`. The shipped seed rules keep their own value.

#### Scenario: Custom rules can be authored by admin users

- **GIVEN** a tenant admin user
- **WHEN** they create a new `ccm-rule` with `control_family="custom"` and valid DSL
- **THEN** the rule is created and disabled by default; admin must explicitly enable it per rule
