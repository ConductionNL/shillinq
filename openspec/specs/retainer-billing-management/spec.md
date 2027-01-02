---
status: done
---

# Spec: Retainer Billing Management

**Status:** proposed  
**Scope:** shillinq  
**Tier:** T2 (billing + operations)  
**Depends on:** rate-card-engine

## Purpose

The retainer-billing-management capability enables monthly retainer pools
per client/project with automatic drawdown tracking from time entries,
rollover of unused balances, and period-end true-up reconciliation.

Per ADR-022 (declarative aggregations), drawdown queries are aggregation-based,
not PHP services. Per ADR-031 (schema-driven logic), retainer state mutations
(drawdown materialization, true-up generation) are lifecycle actions, not
bespoke code.

## Requirements



### Requirement: REQ-RETN-001: Pool Lifecycle and Effective Dates

A `RetainerPool` MUST define a monthly retainer allocation with effective-date
windows. A pool MUST specify:
- `poolId` (unique identifier)
- `clientId` / `projectId` (entity reference)
- `period` (start-date and end-date)
- `poolAmount` (currency and amount in base unit, e.g., cents)
- `currency` (ISO 4217 code, default EUR)
- `retainerRate` (hourly or daily rate for drawdown calculation)
- `rolloverPolicy` (carryover-max, reset-balance, carryover-cap-unit)
- `administrationId` (OU isolation)
- `status` (active, inactive, archived)

Pools with non-overlapping `period` windows allow historical retainer
tracking. Overlapping periods for the same (client, project) pair MUST be
rejected at validation time.

#### Scenario: Create a monthly retainer pool for a client

GIVEN: Gemeente Amsterdam has a 2026-01 consulting engagement  
WHEN: operator creates RetainerPool(period="2026-01-01..2026-01-31", poolAmount=3000 EUR, retainerRate=75 EUR/hour)  
THEN: pool is created with status=active; no overlapping pool exists for this client in 2026-01  

@e2e exclude covered by tests/Unit/Lifecycle/RetainerGuardTest.php::testPoolWithoutOverlapCanActivate (phpunit)

### Requirement: REQ-RETN-002: Drawdown Materialization on Time Entry

Each `TimeEntry` booked against a retainer pool MUST trigger a `RetainerDrawdown`
record. A drawdown MUST specify:
- `drawdownId` (unique identifier)
- `poolId` (reference to RetainerPool)
- `timeEntryId` (reference to the consuming time entry)
- `drawdownDate` (date of the time entry)
- `hoursOrAmount` (hours or amount unit from the time entry)
- `drawdownRate` (the pool's configured retainerRate, not the timesheet rate)
- `drawdownAmount` (calculated as hoursOrAmount × drawdownRate)
- `status` (pending, materialized, reversed, adjusted)

A drawdown MUST be immutable once materialized; adjustments MUST create a
new record (not overwrite).

#### Scenario: Time entry consumes from retainer pool

GIVEN: RetainerPool RETN-2026-01-001 (€3,000, €75/hour) for Gemeente Amsterdam (Jan 2026)  
WHEN: operator logs TimeEntry(hours=20, date=2026-01-10, clientId=Amsterdam)  
THEN: RetainerDrawdown is created with drawdownAmount=€1,500 (20h × €75/h); pool balance becomes €1,500  

@e2e exclude partly covered: the amount = hours × pool rate check is tests/Unit/Lifecycle/RetainerGuardTest.php::testDrawdownMatchingThePoolRateMayMaterialize and ::testInconsistentDrawdownCannotMaterialize (phpunit); no code creates the drawdown from a time entry for a periodic pool (only prepaid pools draw down automatically, REQ-RETN-015)

### Requirement: REQ-RETN-003: Drawdown-Balance Aggregation

A drawdown-balance query MUST return the available balance for a given pool
as of a given date:

```
available-balance = poolAmount - sum(drawdownAmount for all drawdowns <= date)
                    + sum(rollover-carryover for prior-period rollovers)
```

The query MUST:
- Accept (poolId, as-of-date) as input
- Filter drawdowns by date ≤ as-of-date
- Sum drawdown amounts
- Account for prior-period carryover (if any)
- Return available-balance as a MonetaryAmount
- Return 0 if all pool consumed; allow negative balance (overage) visibility

#### Scenario: Query available balance mid-period

GIVEN: RetainerPool RETN-2026-01-001 (€3,000) with drawdowns totaling €1,800 as of 2026-01-20  
WHEN: operator queries available-balance(RETN-2026-01-001, 2026-01-20)  
THEN: system returns €1,200 available  

@e2e exclude partly covered by tests/Unit/Service/RetainerBillingFragmentTest.php::testTheDeclaredBalanceAggregationGivesTheOverageScenario (phpunit): pool amount minus the declared drawdown sum; the declared aggregation has no as-of-date filter and does not add rollover carryover, so the mid-period date cut is not asserted

### Requirement: REQ-RETN-004: Rollover Policy Enforcement

At period-end, a `RetainerRollover` record MUST be created that captures
the unused-balance carryover (or reset). A rollover MUST specify:
- `rolloverId` (unique identifier)
- `sourcePeriodPoolId` (prior-period pool)
- `targetPeriodPoolId` (next-period pool)
- `carryoverAmount` (amount carried forward)
- `carryoverHours` (hours equivalent, if rate-convertible)
- `carryoverCapApplied` (cap amount from policy)
- `resetBalance` (boolean: true = no carryover)
- `status` (planned, executed, adjusted, archived)

Rollover MUST be immutable after execution; adjustments MUST create a new
record, not overwrite the original.

Rollover-cap enforcement MUST apply per pool's policy:
- If `carryover-max = 50 hours`: carryover ≤ 50 hours
- If `carryover-max = €2,000`: carryover ≤ €2,000 (at pool's rate)
- If `reset-balance = true`: carryover = 0 (no carryover to next month)

#### Scenario: End of January: enforce carryover cap
@e2e exclude partly covered by tests/Unit/Settings/RetainerTrueUpLifecycleFragmentTest.php::testRolloverRecordsTheCapItApplied (phpunit): the RetainerRollover schema declares carryoverHours, carryoverAmount, carryoverCapApplied and capValueApplied. Not built: no code under lib/ creates a RetainerRollover or applies the carryover cap at period close, so the 50 hour result is not asserted

GIVEN: RetainerPool RETN-2026-01-001 (policy: carryover-max=50 hours, rate=€75/h) with remaining balance of 60 hours (€4,500)  
WHEN: period closes on 2026-01-31  
THEN: RetainerRollover is created with carryoverHours=50, carryoverCapApplied=true; carryover-to-Feb = 50h (€3,750)  

### Requirement: REQ-RETN-005: Overage Detection and Rate Lookup

If actual drawdown exceeds pool-amount, the excess MUST be flagged as
"overage" and billed at the standard rate resolved from rate-card-engine
(not the retainer rate).

Overage calculation MUST be:
```
overage-amount = max(0, sum(drawdowns) - poolAmount)
overage-rate = rate-card-engine.lookup(clientId, serviceType, period-end-date)
overage-billing-amount = overage-amount / retainerRate × overage-rate
```

The system MUST support two overage policies:
1. **Auto-bill**: overage is auto-billed at period-end (default)
2. **Manual review**: overage is flagged for approver review before billing

#### Scenario: Time entries exceed pool; overage billed at standard rate

GIVEN: RetainerPool RETN-2026-01-001 (€3,000, €75/hour) with actual drawdown €3,375 (45 hours)  
WHEN: period closes on 2026-01-31; standard rate for Gemeente = €85/hour  
THEN: overage-amount = (3375 - 3000) / 75 × 85 = 5 hours × €85 = €425; flagged for billing  

@e2e exclude partly covered by tests/Unit/Service/RetainerBillingFragmentTest.php::testTheDeclaredBalanceAggregationGivesTheOverageScenario (phpunit): the €3,375 drawn on the €3,000 pool and the negative balance; the standard-rate lookup and the €425 overage billing are not asserted

### Requirement: REQ-RETN-006: Period-End True-Up Trigger and Settlement

On period close (calendar-driven), a `RetainerTrueUp` record MUST be
auto-created for each active pool. True-up MUST:
- Accept (poolId, periodEndDate) as input
- Calculate actual drawdown vs. pool-amount
- Detect overage (if drawdown > pool)
- Resolve overage-rate from rate-card-engine
- Create immutable RetainerTrueUp record with:
  - `trueUpId` (unique identifier)
  - `poolId` (reference to pool)
  - `actualDrawdown` (sum of all drawdowns in period)
  - `poolAmount` (configured pool amount)
  - `overageAmount` (max(0, actualDrawdown - poolAmount))
  - `overageRate` (resolved from rate-card-engine)
  - `overageInvoiceAmount` (overage-amount converted to billing terms)
  - `status` (generated, pending-approval, approved, invoiced, settled, reversed)
  - `generatedAt` (timestamp)
  - `approvedBy` (optional; person who approved true-up)
  - `approvalDate` (optional)
  - `invoiceId` (optional; reference to generated adjustment invoice)

True-up MUST NOT be generated if pool-amount = 0 (free retainer).

#### Scenario: Period-end true-up with overage

GIVEN: RetainerPool RETN-2026-01-001 period ending 2026-01-31 with poolAmount=€3,000 and actualDrawdown=€3,375  
WHEN: period close is triggered on 2026-02-01  
THEN: RetainerTrueUp is created with status=generated; overageAmount=€375; awaiting approval before invoice  

@e2e exclude partly covered by tests/Unit/Service/RetainerBillingFragmentTest.php::testTheOverageTrueUpIsTheDrawdownAbovePoolAmount (phpunit): the overage is the drawdown above the pool amount (3,375 against 3,000 gives 375) and a true-up starts as generated; that closing the period creates it is OpenRegister's lifecycle hook and is not run here

### Requirement: REQ-RETN-007: Manual True-Up Trigger and Override

If period-close automation is delayed or skipped, an authorized user MUST be
able to manually trigger true-up for a given pool + period-date. Manual
trigger MUST:
- Accept (poolId, periodEndDate) as input
- Check if true-up already exists (prevent duplicates)
- Create RetainerTrueUp record with same logic as auto-trigger
- Audit log the manual trigger (who, when, reason)

Operators MUST be able to adjust already-created true-up records (e.g., if
an invoice was issued in error):
- Create a new `RetainerTrueUp` record with status=reversed or adjusted
- Link to the prior true-up record for audit trail
- Do not modify the original record

#### Scenario: Manual true-up for missed period-close

GIVEN: Period 2026-01 ended without auto-trigger; now 2026-02-15  
WHEN: operator manually triggers true-up for RETN-2026-01-001  
THEN: RetainerTrueUp is created; audit log records "manual trigger by Alice on 2026-02-15"  

@e2e exclude partly covered by tests/Unit/Service/RetainerBillingFragmentTest.php::testAManualTrueUpRecordsWhoTriggeredItAndWhy (phpunit): the true-up records who triggered it and a manual reason; the manual trigger action and its audit log line are not asserted

### Requirement: REQ-RETN-008: Adjustment Invoice Generation

The system SHALL satisfy this requirement: Adjustment Invoice Generation.

Once true-up is approved (status=approved), an optional adjustment invoice
MUST be generated if overage > 0 or credit < 0 (under-utilization).

Invoice generation MUST:
- Create a new `Invoice` record with:
  - `invoiceType = adjustment` (or retainer-true-up)
  - `linkedTrueUpId` (reference to RetainerTrueUp)
  - `lineItem`: description="{pool description} true-up {month}", amount=overageInvoiceAmount
  - `dueDate`: config-driven offset from invoice-date (default: net 14)
  - `status = draft` (pending signature/approval)
- Update RetainerTrueUp.status to `invoiced`
- Audit log the invoice generation

If organization policy is `no auto-invoice`, true-up remains at status=approved
and invoice must be manually created (future workflow).

#### Scenario: Auto-generate adjustment invoice for overage true-up

GIVEN: RetainerTrueUp (status=approved, overageInvoiceAmount=€425)  
WHEN: operator approves invoice generation  
THEN: Invoice is created (draft, due 2026-02-14); RetainerTrueUp.status = invoiced; RetainerTrueUp.invoiceId = INV-2026-02-001  

@e2e exclude the approved to invoiced step is covered by tests/Unit/Settings/RetainerTrueUpLifecycleFragmentTest.php::testInvoicingFollowsApprovalAndSettlingFollowsInvoicing (phpunit); the invoice creation itself runs in OpenRegister's lifecycle engine

### Requirement: REQ-RETN-009: Rollover to Next Period

After true-up is settled (status=settled or invoiced), the rollover policy MUST be
applied to create the next-period `RetainerPool`:

- If `resetBalance = true`: next pool = fresh pool-amount (no carryover)
- If `resetBalance = false` and carryover-cap = X: next pool = carryover-cap (max)
- Carryover is expressed in pool's currency and rate; carries forward as a
  credit to the next period's pool-amount.

The next-period pool MUST be auto-created (or template-created for approval)
with status=draft; operator approval required before activation.

#### Scenario: Rollover to February after January settlement
@e2e exclude not built, so no test asserts it: no code under lib/ carries a settled pool's balance into the next period's draft pool; only the RetainerRollover schema that would record it is declared (see tests/Unit/Settings/RetainerTrueUpLifecycleFragmentTest.php::testRolloverRecordsTheCapItApplied)

GIVEN: January pool RETN-2026-01-001 settled with carryover=50 hours (€3,750, cap=€3,750)  
WHEN: February pool template is created based on rollover  
THEN: February pool draft is created with starting balance = €3,750 (carried over) + €3,000 (fresh allocation) = €6,750; awaiting activation  

### Requirement: REQ-RETN-010: Audit Trail and Historical Queryability

All retainer mutations (drawdowns, rollovers, true-ups) MUST be queryable by
period, pool, and entity for audit and dispute resolution.

The system MUST support queries:
- `Drawdowns(pool-id, date-range)`: list all drawdowns in period
- `Rollovers(client-id, date-range)`: list all rollovers (multi-month)
- `TrueUps(pool-id, date-range, status)`: list all true-ups filtered by status
- `PoolBalance(pool-id, as-of-date)`: available balance as of date

Results MUST include:
- Entity IDs and descriptions
- Amount, rate, effective period
- Status and timestamp
- Approver/operator audit trail (who approved, when)

#### Scenario: Audit trail query for disputed invoice

GIVEN: Invoice for Gemeente Amsterdam Jan 2026 (overage €425) is disputed  
WHEN: finance team queries TrueUps(client=Gemeente, period=2026-01)  
THEN: system returns all drawdowns, rollover carryover, true-up calculation, approver, and invoice-date for audit trail  

@e2e exclude partly covered by tests/Unit/Service/RetainerBillingFragmentTest.php::testEveryRecordOfTheAuditAnswerPointsAtItsPool (phpunit): every record the answer lists exists and points at its pool; the query itself runs in OpenRegister and is not asserted

### Requirement: REQ-RETN-011: Role-Based Approvals

True-up generation (especially with overage) MUST respect approval workflows
per ADR-023 (authorization-mandate-management).

Approvals MUST:
- Require `retainer:approve-true-up` permission for status change: pending-approval → approved
- Allow delegation during out-of-office (per Mandate + Delegation registers)
- Record approver identity and timestamp in RetainerTrueUp
- Support batch approval (e.g., all true-ups for a client) per ADR-015

Manual true-up trigger MUST require `retainer:override-period-close` permission.

#### Scenario: Approver reviews and approves true-up

GIVEN: RetainerTrueUp (status=pending-approval, overageAmount=€425)  
WHEN: finance director (role: approver, permission: retainer:approve-true-up) approves  
THEN: RetainerTrueUp.status = approved; RetainerTrueUp.approvedBy = director-id; RetainerTrueUp.approvalDate = 2026-02-01T14:30:00Z  

@e2e exclude the approval transition and its permission are covered by tests/Unit/Settings/RetainerTrueUpLifecycleFragmentTest.php::testApprovingATrueUpNeedsTheApproverPermission, ::testTrueUpCarriesTheApprovalAndOverageFields (phpunit); the lifecycle starts at `generated` and approval needs `submit` first, so the scenario's start state skips a step (open drift, see shillinq#4223)

### Requirement: REQ-RETN-012: Manifest Navigation

The retainer-billing-management capability MUST register 4 manifest entries:
1. **Retainer Pools** (type: index) — list all pools, filter by status/client/period
2. **Drawdowns** (type: index) — list all drawdowns, filter by pool/period/status
3. **Rollovers** (type: index) — list all rollovers, filter by client/period
4. **True-Ups** (type: index/detail) — list all true-ups, detail view with adjustment-invoice link

Each entry MUST:
- Appear in app sidebar under "Billing" section (per T1 manifest pattern)
- Support sorting, filtering, and pagination
- Link to detail views for inspection
- Support bulk actions (export, filter, download PDF) per ADR-015

#### Scenario: Operator navigates to retainer pools

GIVEN: operator is in Shillinq app  
WHEN: operator clicks "Retainer Pools" in sidebar → Billing section  
THEN: index page loads; lists all pools with columns: client, period, poolAmount, status, carryoverPolicy; filterable by client, status, period  

@e2e exclude partly covered by tests/Unit/Service/RetainerBillingFragmentTest.php::testThePoolIndexPageHasTheScenariosColumnsAndFilters (phpunit): the page is an index of the pool schema with the client, period, amount and status columns and the client, status and period filters; the sidebar placement under Billing and the carryover policy column are not asserted (the schema names it rolloverPolicy)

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

@e2e exclude partly covered by tests/Unit/Service/PrepaidHourBundlesFragmentTest.php::testMergedPoolHasPrepaidFields (phpunit): a pool holds a list of bundles each with its hours, next to `purchasedHours`; that a top-up appends a bundle and `purchasedHours` becomes the sum is not asserted, as no code writes either field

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

## Data Model References

The following entities are declared in `lib/Settings/shillinq_register.json`:

- **RetainerPool**: per ADR-000 data-model (new entity for retainer-billing-management)
- **RetainerDrawdown**: per ADR-000 (new entity)
- **RetainerRollover**: per ADR-000 (new entity)
- **RetainerTrueUp**: per ADR-000 (new entity)

These entities participate in:
- `TimeEntry → RetainerDrawdown` (one-to-many, time entry consumes pool)
- `Invoice → RetainerTrueUp` (one-to-one, adjustment invoice from true-up)
- `RetainerPool → Organization` (many-to-one, per-OU isolation)
- `RetainerTrueUp → Person` (many-to-one, approver)

## Conformance

This spec conforms to:
- **ADR-022** (declarative aggregations): drawdown-balance queries are
  aggregation-based, not PHP service.
- **ADR-031** (schema-driven business logic): drawdown materialization and
  true-up generation are lifecycle actions, not custom code.
- **ADR-023** (authorization-mandate-management): true-up approvals require
  explicit role-based permissions.
- **ADR-030** (journeydoc pattern): operator onboarding via guided setup
  workflow for retainer pools and rollover policies.

## Test Scenarios (Company ADR-009)

- Unit: drawdown-balance aggregation (sum + carryover + overflow)
- Unit: rollover-cap enforcement (amount vs. hours, reset vs. carryover)
- Unit: overage-rate lookup from rate-card-engine
- Unit: period-overlap detection (pools for same entity)
- Integration: time-entry → drawdown → balance update → true-up → invoice
- Browser: retainer-pools index, detail, create/edit; drawdowns list; true-ups approval flow
- CI: `composer test` green; spec-only validates with `openspec validate`
