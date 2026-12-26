## ADDED Requirements

### Requirement: A public catalogue product is served to the portal as a plan or an option (REQ-PCP-001)

Shillinq SHALL answer the portal's public index with one item of type `plans` for every catalogue product that is public and valid today. The item SHALL carry the product's id, its name as label and title, its kind (`plan` or `option`), its unit and its prices in cents per month and per year.

#### Scenario: A package and an option are served as plans
- GIVEN a public catalogue product "Gemeente" of kind plan at 300 cents per user per month and 3240 cents per user per year, and a product "Extra opslag" of kind option at 8000 cents per month
- WHEN the portal asks shillinq for its public index
- THEN it answers two items of type `plans`, one of kind plan labelled Gemeente with cents 300 and yearlyCents 3240, one of kind option labelled Extra opslag with cents 8000

@e2e exclude a provider answer to portaliq with no screen of its own, covered by tests/Unit/Portal/PublicPlansTest.php::testPackageAndOptionAreServedAsPlans (phpunit)

#### Scenario: A product that is not public stays out
- GIVEN a product without the public catalogue flag, or one whose validity has ended
- WHEN the portal asks for the public index
- THEN that product is not in the answer

@e2e exclude a provider answer to portaliq with no screen of its own, covered by tests/Unit/Portal/PublicPlansTest.php::testProductThatIsNotPublicOrNotValidStaysOut (phpunit)

### Requirement: The plans kind is declared (REQ-PCP-002)

Shillinq SHALL declare the public index kind `plans` with a label and the columns label, price per month and price per year.

#### Scenario: The kind is declared
- GIVEN shillinq is installed
- WHEN the portal asks for the public index kinds
- THEN `plans` is declared with its label and its columns

@e2e exclude a provider answer to portaliq with no screen of its own, covered by tests/Unit/Portal/PublicPlansTest.php::testKindIsDeclared (phpunit)

### Requirement: An unreadable catalogue answers nothing (REQ-PCP-003)

When the catalogue products cannot be read, shillinq SHALL answer an empty public index and log the reason, and SHALL NOT answer a made-up price.

#### Scenario: The catalogue cannot be read
- GIVEN the product register cannot be read
- WHEN the portal asks for the public index
- THEN shillinq answers an empty list and logs why

@e2e exclude a provider answer to portaliq with no screen of its own, covered by tests/Unit/Portal/CatalogueProductsTest.php::testUnreadableCatalogueAnswersNothingAndLogsWhy (phpunit)
