# bookkeeping-financial-statements (delta)

## MODIFIED Requirements

### Requirement: A published balance sheet is kept and protected

A balance sheet SHALL keep the states draft, final, published and archived, and a `final` sheet SHALL be publishable. A `published` sheet SHALL refuse a change of any field, except the move to `archived`, with the message "immutable published statement".

#### Scenario: A balance sheet can be published
- **GIVEN** a `final` BalanceSheet
- **WHEN** the controller runs the `publish` transition
- **THEN** the sheet is stored with status `published`
@e2e exclude covered by tests/Unit/Register/BalanceSheetPublishedStateTest.php::testEveryLifecycleStateIsAStatusTheSchemaAccepts and testAFinalSheetIsPublishedByTheControllerTransition (phpunit): the declaration is the behaviour and the engine is OpenRegister's.

#### Scenario: Published balance sheet is immutable
- **GIVEN** a `published` BalanceSheet
- **WHEN** an operator attempts to modify any field
- **THEN** the save fails with "immutable published statement" (audit metadata excepted)
@e2e exclude covered by tests/Unit/Register/BalanceSheetPublishedStateTest.php::testAPublishedSheetRefusesAnyFieldChange and testThePublishedRefusalIsAnEnforcedUpdateValidation (phpunit): the declaration names every field; the refusal itself is OpenRegister's.
