# bookkeeping-vendor-performance Specification

## Purpose

Monthly supplier scoring from goods-receipt and invoice-match history, and the auto-review eligibility it unlocks. Synced from the archived change `2026-06-14-bookkeeping-purchase-order-3way-10-vendor-performance`; the umbrella spec `bookkeeping-purchase-order-3way` (REQ-PO3W-008) states the same behaviour at a higher level.

## Requirements

### Requirement: Monthly vendor scoring with auto-review eligibility (REQ-VPS-001)

The system SHALL run a monthly aggregation per supplier computing
on_time_delivery_rate, quantity_accuracy_rate, price_accuracy_rate, and
invoice_accuracy_rate from the goods-receipt and invoice-match history,
and SHALL compute overall_score as the weighted average 40% on-time + 30%
quantity + 20% price + 10% invoice. When overall_score is 96 or above
(after a 90-day bootstrap period) the system SHALL set
automated_review_eligible to TRUE and MAY relax that supplier's
ToleranceProfile (or present the relaxation to the controller),
notifying the controller of the elevated status. The system SHALL record
score_trend (improving, stable, declining) relative to the prior period.

#### Scenario: 98.5 score unlocks auto-review
@e2e exclude covered by tests/Unit/Service/VendorPerformanceAggregationTest.php::testSetAutoReviewEligibleHappyPath (phpunit)

- **GIVEN** a supplier with 96%+ on-time delivery, 99% quantity accuracy, 97% price accuracy, and 100% invoice-accuracy-on-first-try
- **WHEN** the monthly vendor-scoring aggregation runs
- **THEN** it computes overall_score=98.5, sets automated_review_eligible=TRUE and optionally relaxes the supplier's ToleranceProfile (testAutoRelaxToleranceProfileBumpsFields); the controller workflow (slice 08) surfaces the elevated status; subsequent invoices auto-approve unless an exception is fraud_alert or other critical condition

#### Scenario: Below-threshold supplier stays ineligible
@e2e exclude covered by tests/Unit/Service/VendorPerformanceScorecardTest.php::testScorecardAndCallOrder (phpunit)

- **GIVEN** a supplier with overall_score=86.0
- **WHEN** the monthly aggregation runs
- **THEN** automated_review_eligible remains FALSE and the supplier's tolerance profile is unchanged
