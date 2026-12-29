# The reserves overview is a report template on OpenRegister's engine

## Why

Shillinq computes the reserves multi-year overview itself: `ReserveOverviewController` calls
`ReserveBalances::overview()`, which walks each reserve year by year and returns one row per reserve
and year. OpenRegister's report engine now counts, groups, rolls up along a parent relation and
renders json, csv, xlsx, ods, html and pdf. The figures, the exports and the schedules should come
from one place, and the app should carry no report code of its own (story 4302, epic 1208).

## What changes

- A report template `reserves-overview` ships in Shillinq's register configuration. It reads the
  `Reserve` and `ReserveMutation` objects of one administration.
- The dashboard widget `reserve-years` reads the engine (`POST /api/reports/generate`, `format=json`,
  section `years`) instead of `/apps/shillinq/api/v1/public-sector/reserves/overview`.
- The route, `ReserveOverviewController`, `ReserveBalancesInterface::overview()` and
  `ReserveBalances::overview()` with its overview-only helpers (`mutationsByReserve`, `yearRow`) are removed together
  with their tests. `ReserveBalances::balanceOnFirstJanuary()`, `realise()` and `journalFor()` stay: the
  interest run and the realise action still use them.
- A parity test runs the old figures and the template on one fixture. Every figure is equal, or a
  deliberate difference is named in `design.md`.

## What the engine must do first

The overview carries a balance from year to year: each year opens on the previous year's closing
balance, a reserve starts from its opening balance in its opening year, and two flags compare the
closing balance with the reserve's floor and ceiling. A grouped section counts one period at a time,
so the carried opening balance, the closing balance and the two flags cannot be written as a template
today. That part waits on an engine story (a cumulative figure across periods and a comparison of two
figures as a flag); see `## Depends on` on story 4302. Until it lands this change stays at the
specification and the template definition for the additions, withdrawals and planned figures.

## Out of scope

The interest allocation run, the realise action and the reserve detail page.
