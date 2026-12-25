# Delta: retainer-billing-management

## ADDED Requirements

### Requirement: REQ-RETN-013: Prepaid Pools

A `RetainerPool` MUST declare `poolKind`: `periodic` (the default, a retainer allocated per period) or `prepaid` (prepaid credit bought up front, a strippenkaart). A prepaid pool MUST carry `purchasedHours`, the sum of the hours of its `bundles`. A prepaid pool MAY leave `periodEnd`, `poolAmount` and `retainerRate` empty; it has no rollover and no period-end true-up, and keeps its hours until they are used. A bundle MUST state its hours (negative for a correction that takes hours back) and MAY state a reference, a price, a purchase date and a `validUntil` date.

#### Scenario: A prepaid pool without a price or end date is valid

- GIVEN a client buys 40 hours with no agreed end date and no price recorded
- WHEN an operator creates a RetainerPool with `poolKind: prepaid`, `purchasedHours: 40` and one bundle of 40 hours
- THEN the pool is saved without `periodEnd`, `poolAmount` or `retainerRate`

@e2e exclude covered by tests/Unit/Service/PrepaidHourBundlesFragmentTest.php::testPrepaidPoolNeedsNoEndDateOrPrice (phpunit)

#### Scenario: A top-up adds a bundle

- GIVEN a prepaid pool with one bundle of 40 hours
- WHEN the client buys 20 more hours
- THEN the pool has two bundles and `purchasedHours` is 60

#### Scenario: Existing pools stay periodic

- GIVEN a pool created before this change
- WHEN it is read
- THEN its `poolKind` is `periodic` and its rollover and true-up behave as before

@e2e exclude covered by tests/Unit/Service/PrepaidHourBundlesFragmentTest.php::testExistingPoolsStayPeriodic (phpunit)

#### Scenario: A prepaid pool activates without an end date

- GIVEN a prepaid pool for a client with no `periodEnd`
- WHEN it is activated
- THEN the activation is allowed without a period-overlap check, because a prepaid pool keeps its hours until they are used
- AND a prepaid pool without a client is refused

@e2e exclude covered by tests/Unit/Lifecycle/RetainerGuardTest.php::testPrepaidPoolActivatesWithoutAnEndDate (phpunit)

#### Scenario: A drawdown on a prepaid pool counts hours

- GIVEN an active prepaid pool with no `retainerRate`
- WHEN a drawdown of 2.5 hours with no `drawdownRate` and no `drawdownAmount` is materialized
- THEN it is allowed; negative hours are refused, and a drawdown that does state a rate and an amount still needs amount = hours x rate
- AND on a periodic pool a drawdown without a rate and an amount is refused as before (REQ-RETN-002)

@e2e exclude covered by tests/Unit/Lifecycle/RetainerGuardTest.php::testPrepaidDrawdownMaterializesInHours (phpunit)

### Requirement: REQ-RETN-014: Prepaid Balance and Low-Balance Signal

The remaining hours of a prepaid pool MUST be `purchasedHours` minus the drawn hours of its materialized drawdowns. When the remaining hours are at or below `lowBalanceThresholdHours`, the pool MUST show a low-balance signal. A negative remaining balance (more booked than bought) MUST be shown, not clipped to zero. `openingBalanceHours` records the remaining hours a migration carried over and does not change the computed balance.

#### Scenario: Low balance is signalled

- GIVEN a prepaid pool with 60 purchased hours and a threshold of 6 hours
- WHEN materialized drawdowns reach 55 hours
- THEN the remaining balance is 5 hours and the pool shows the low-balance signal

@e2e exclude covered by tests/Unit/Service/PrepaidHourBundlesFragmentTest.php::testTheBalanceFollowsTheScenarios (phpunit)

#### Scenario: An overdrawn card is visible

- GIVEN a prepaid pool with 10 purchased hours
- WHEN 12 hours are drawn
- THEN the remaining balance is -2 hours

@e2e exclude covered by tests/Unit/Service/PrepaidHourBundlesFragmentTest.php::testTheBalanceFollowsTheScenarios (phpunit)

### Requirement: REQ-RETN-015: Approved Hours Draw Down a Prepaid Pool

An approved humaniq time entry MUST draw down the prepaid pool it matches, once per entry, in hours. The match order MUST be configuration (`x-shillinq-drawdown-sources` on `RetainerDrawdown` in the register fragment), not code: first the active prepaid pool whose `projectId` equals the entry's `projectId`, then, for an entry on a pipelinq client (`domainObjectType` `pipelinq:client`), the client's single active prepaid pool. More than one candidate or none MUST draw nothing and be logged, never a guess. Un-approving or deleting the entry MUST reverse its drawdown, and the pool MUST be saved again after a draw or a reversal so its materialised balance follows.

#### Scenario: An approved project entry draws down once

- GIVEN an active prepaid pool on project P
- WHEN a time entry of 2.5 hours on project P is approved, and saved again while approved
- THEN one materialized drawdown of 2.5 hours exists for that entry and the pool is saved again

@e2e exclude covered by tests/Unit/Service/Retainer/PrepaidDrawdownTest.php::testAnApprovedEntryDrawsDownOnceAndUnapprovingGivesItBack (phpunit)

#### Scenario: Un-approving gives the hours back

- GIVEN an entry that drew down a prepaid pool
- WHEN the entry is no longer approved, or is deleted
- THEN its drawdown is reversed with the reason

@e2e exclude covered by tests/Unit/Service/Retainer/PrepaidDrawdownTest.php::testAnApprovedEntryDrawsDownOnceAndUnapprovingGivesItBack (phpunit)

#### Scenario: Two candidate pools draw nothing

- GIVEN two active prepaid pools on the same project
- WHEN an entry on that project is approved
- THEN no drawdown is written and the reason names both candidates

@e2e exclude covered by tests/Unit/Service/Retainer/PrepaidDrawdownTest.php::testTwoCandidatesDrawNothing (phpunit)
