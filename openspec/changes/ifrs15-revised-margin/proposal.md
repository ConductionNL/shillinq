# The revised margin in the cost-to-cost scenario matches the calculator

## Why
The scenario "Cost-to-cost input method with revised estimate" said the revised gross margin is `1M / 900K - 1 = 11%` against an original 25%. That is a markup on cost. `RevenueRecognitionCalculator::revisedMargin()` computes `(price - cost) / price`, margin on revenue, which is the definition IFRS 15 reporting uses: 10% against an original 20%. The spec and the app reported different figures for the same contract.

## What changes
- The scenario states the calculator's formula and figures: (1M - 900K) / 1M = 10%, against an original (1M - 800K) / 1M = 20%.
- The scenario links `RevenueRecognitionCalculatorTest::testRevisedMargin`, which already asserts 0.1.

No code change: margin is on revenue, so the spec moves, not the code (settled in refinement, 28 Dec 2026).

Story: ConductionNL/shillinq#4901
