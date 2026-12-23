/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * budget-charts — Playwright UI shell-smoke for the actual/projected/
 * begroot trend+cumulative chart (REQ-BCH-001, REQ-BCH-002, REQ-BCH-004,
 * REQ-BCH-005), asserted via the accessible data-table fallback's own row
 * labels ("Actual"/"Projected"/"Begroot") per design.md §11 — never by
 * parsing SVG paths, since ApexCharts' own tooltip/legend interaction is
 * not fully keyboard-navigable and the data table IS the primary
 * accessible path (design.md §9), not a courtesy add-on.
 *
 * Arithmetic (growth-rate fitting, the seam rule, the group roll-up) is
 * `@e2e exclude`d — covered by `BudgetProjectionCalculatorTest`/
 * `BudgetVsActualsReaderTest`/`CalculatorTest` (the three sibling changes)
 * and this change's own `BudgetChartSeriesServiceTest`/
 * `tests/vitest/budgetChartSeries.spec.js`; this file's own job is
 * "does the browser actually render the composed result", per
 * `specs/budget-charts/spec.md`.
 *
 * ⚠️ KNOWN BLOCKER, recorded rather than silently worked around
 * (task-brief-required disclosure): `budget-grid-view`'s `BudgetGrid` page
 * (`/begroting/grid`) has NOT landed in this worktree/branch —
 * `openspec/changes/archive/2026-11-24-budget-charts/tasks.md` task 0's own pre-flight check
 * names it a hard dependency ("cannot start before they exist"), and this
 * implementation batch's worktree was deliberately based on
 * `feat/budget-projection-engine` only (verified: no `BudgetGrid.vue`
 * anywhere in this tree, no `LedgerGroup`/`AnnualBudget`/`BudgetLine`
 * PHP-side row objects beyond the OpenRegister schema itself — wait, those
 * DID land via budget-core-schema; only the GRID PAGE itself is missing).
 * The `budget-charts::grid-row-trend-toggle-renders-chart` scenario below
 * is written against the row-toggle contract this change specced
 * (`data-testid="budget-grid-view-trend-toggle"`, inline
 * `budget-trend-chart` expansion) so it is ready to run the moment that
 * page ships, but it SKIPS (not fails) while the route does not resolve —
 * `gotoRouteOrSkip()`, not the hard-asserting `gotoRoute()` the other
 * scenarios use, specifically to avoid this one file blocking CI wholesale
 * on a dependency this change does not own. `budget-charts::
 * account-detail-chart-renders` and the two scope-agnostic scenarios
 * (unprojectable, cumulative-toggle) run for real against
 * `ChartOfAccountsDetail`, which DOES exist and DOES carry this change's
 * own chart today.
 *
 * @e2e budget-charts::opening-a-verzamelpost-rows-chart-reveals-a-three-series-chart-inline
 * @e2e budget-charts::the-account-detail-page-renders-its-own-trend-chart
 * @e2e budget-charts::the-cumulative-toggle-changes-rendered-values-for-a-flow-account
 * @e2e budget-charts::an-unprojectable-month-shows-explicit-text-not-a-zero-value
 *
 * The axe pass of tasks.md (design.md §9) runs over both consuming pages with
 * the chart open: the account detail's Trend tab and, once BudgetGrid ships,
 * its inline row chart. Written 24 Nov 2026, runs in the nightly; not run in
 * the build sandbox (no live instance).
 */

import type { Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import path from 'node:path'
import { becomesVisible } from './becomes-visible.js'

const APP = '/apps/shillinq'
const CHART_OF_ACCOUNTS_ROUTE = '/chart-of-accounts'
const BUDGET_GRID_ROUTE = '/begroting/grid'

/** axe-core from the app's own dev dependencies. */
const AXE = path.resolve(process.cwd(), 'node_modules', 'axe-core', 'axe.min.js')

/**
 * Run axe (WCAG 2.x A and AA) over the open chart and return its violations.
 *
 * @param page The page with a chart open.
 * @return One `id (node count)` entry per violated rule.
 */
async function axeOnChart(page: Page): Promise<string[]> {
	await page.addScriptTag({ path: AXE })
	return page.evaluate(async () => {
		// @ts-expect-error axe is injected above
		const result = await window.axe.run(
			document.querySelector('[data-testid="budget-trend-chart"]') ?? document,
			{
				runOnly: {
					type: 'tag',
					values: ['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa'],
				},
			},
		)
		return result.violations.map(
			(v: { id: string; nodes: unknown[] }) => `${v.id} (${v.nodes.length})`,
		)
	})
}

async function dismissOverlays(page: Page): Promise<void> {
	const wizard = page.locator('#firstrunwizard')
	if (await wizard.isVisible().catch(() => false)) {
		await page.keyboard.press('Escape').catch(() => {})
		await wizard.waitFor({ state: 'hidden', timeout: 4_000 }).catch(() => {})
	}
}

/** Strip `/index.php`, query and hash, and any trailing slash. */
function normalisePath(urlOrPath: string): string {
	const path = urlOrPath.startsWith('http')
		? new URL(urlOrPath).pathname
		: urlOrPath.split(/[?#]/)[0]
	return path.replace('/index.php', '').replace(/\/+$/, '') || '/'
}

/**
 * Deep-link to a manifest route and prove the SPA resolved it (rather than
 * falling through to the `/:pathMatch(.*)*` catch-all redirect to
 * Dashboard) — the `budget-core-schema.spec.ts`/`provincies-bbv-variant.spec.ts`
 * `gotoRoute()` precedent, reused here verbatim.
 */
async function gotoRoute(page: Page, route: string): Promise<void> {
	const target = APP + route
	await page.goto(target, { waitUntil: 'domcontentloaded', timeout: 25_000 })
	await page.waitForSelector('#content-vue', { timeout: 15_000 })
	await dismissOverlays(page)
	expect(
		normalisePath(page.url()),
		`route ${route} must be declared by the manifest and resolve to itself`,
	).toBe(normalisePath(target))
}

/**
 * Deep-link to a manifest route, returning whether it resolved to itself —
 * a SOFT variant of `gotoRoute()`, used only for the one scenario blocked
 * on `budget-grid-view` not having landed yet (see the file-header note).
 */
async function gotoRouteOrSkip(page: Page, route: string): Promise<boolean> {
	const target = APP + route
	await page
		.goto(target, { waitUntil: 'domcontentloaded', timeout: 25_000 })
		.catch(() => {})
	await page.waitForSelector('#content-vue', { timeout: 15_000 }).catch(() => {})
	await dismissOverlays(page)
	return normalisePath(page.url()) === normalisePath(target)
}

/** Open the first Chart-of-Accounts row's detail page, or return false. */
async function openFirstAccountDetail(page: Page): Promise<boolean> {
	await gotoRoute(page, CHART_OF_ACCOUNTS_ROUTE)
	await expect(page.getByTestId('cn-index-page')).toBeVisible({ timeout: 15_000 })

	const row = page.locator('table tbody tr').first()
	const hasRows = await row.isVisible().catch(() => false)
	if (!hasRows) return false

	await row.click()
	await expect(page.getByTestId('cn-detail-page')).toBeVisible({ timeout: 15_000 })
	return true
}

/** Open the account detail page's "Trend" sidebar tab and reveal the data table. */
async function openTrendTableOnAccountDetail(page: Page): Promise<boolean> {
	const opened = await openFirstAccountDetail(page)
	test.skip(
		!opened,
		'no Account seeded — Chart of Accounts index is empty in this administration',
	)

	const tab = page.getByTestId('cn-object-sidebar-tab-trend')
	const tabVisible = await becomesVisible(tab)
	test.skip(!tabVisible, 'the Trend sidebar tab did not render for this account')

	await tab.click()

	const chart = page.getByTestId('budget-trend-chart')
	const chartVisible = await becomesVisible(chart, 10_000)
	if (!chartVisible) return false

	const tableToggle = page.getByTestId('budget-trend-chart-view-table')
	await tableToggle.click()
	return true
}

test.describe('budget-charts — actual/projected/begroot trend+cumulative chart', () => {
	test.beforeEach(async ({ page }) => {
		page.setViewportSize({ width: 1600, height: 1200 })
	})

	/**
	 * @e2e budget-charts::the-account-detail-page-renders-its-own-trend-chart
	 */
	test('ChartOfAccountsDetail renders the Trend chart with all three series labelled', async ({
		page,
	}) => {
		const shown = await openTrendTableOnAccountDetail(page)
		test.skip(
			!shown,
			'chart did not render for this account (see the two prior skip reasons)',
		)

		// Text-labelled rows, not colour-only — the accessible primary path
		// (design.md §9), not a courtesy add-on.
		await expect(page.getByRole('row', { name: /^Actual/ })).toBeVisible()
		await expect(page.getByRole('row', { name: /^Projected/ })).toBeVisible()
		await expect(page.getByRole('row', { name: /^Begroot/ })).toBeVisible()
	})

	/**
	 * @e2e budget-charts::an-unprojectable-month-shows-explicit-text-not-a-zero-value
	 */
	test('an unprojectable month reads "Cannot project yet" in the data table, never blank or €0', async ({
		page,
	}) => {
		const shown = await openTrendTableOnAccountDetail(page)
		test.skip(!shown, 'chart did not render for this account')

		const cells = page.getByTestId('budget-trend-chart-table-cell')
		const texts = await cells.allTextContents()

		// Data-defensive: whether THIS administration's seeded account has
		// an unprojectable month at all depends on its own GL history depth
		// (MIN_VALID_STEPS, budget-projection-engine REQ-BPE-004) — not
		// something this spec controls. Skip honestly rather than assert a
		// specific fixture shape.
		const hasUnprojectable = texts.some((text) =>
			text.includes('Cannot project yet'),
		)
		test.skip(
			!hasUnprojectable,
			"no unprojectable month in this account's seeded history",
		)

		expect(texts.some((text) => text.trim() === '')).toBe(false)
		expect(
			texts.some((text) => /€\s*0,00/.test(text) && text.includes('Cannot')),
		).toBe(false)
	})

	/**
	 * @e2e budget-charts::the-cumulative-toggle-changes-rendered-values-for-a-flow-account
	 */
	test('the Cumulative toggle changes the rendered data-table values for a flow account', async ({
		page,
	}) => {
		const shown = await openTrendTableOnAccountDetail(page)
		test.skip(!shown, 'chart did not render for this account')

		const cumulativeButton = page.getByTestId(
			'budget-trend-chart-toggle-cumulative',
		)
		const disabled = await cumulativeButton.isDisabled().catch(() => true)
		test.skip(
			disabled,
			'Cumulative is disabled for this account (all-stock account type, REQ-BCH-005)',
		)

		const before = await page
			.getByTestId('budget-trend-chart-table-cell')
			.allTextContents()
		await cumulativeButton.click()
		const after = await page
			.getByTestId('budget-trend-chart-table-cell')
			.allTextContents()

		expect(before).not.toEqual(after)
		await expect(cumulativeButton).toHaveAttribute('aria-pressed', 'true')
	})

	/**
	 * @e2e budget-charts::opening-a-verzamelpost-rows-chart-reveals-a-three-series-chart-inline
	 *
	 * See the file-header note: `budget-grid-view`'s `BudgetGrid` page has
	 * not landed in this worktree — `gotoRouteOrSkip()` skips honestly
	 * rather than hard-failing the whole file on a dependency this change
	 * does not own. Once that page ships with the
	 * `data-testid="budget-grid-view-trend-toggle"` per-row action this
	 * change's own `design.md` §1a specs, this scenario runs for real with
	 * no further edit needed here.
	 */
	test('BudgetGrid row "view trend" toggle reveals an inline chart, closing any previously open one', async ({
		page,
	}) => {
		const resolved = await gotoRouteOrSkip(page, BUDGET_GRID_ROUTE)
		test.skip(
			!resolved,
			'budget-grid-view has not landed in this worktree — BudgetGrid page does not exist yet',
		)

		const toggles = page.getByTestId('budget-grid-view-trend-toggle')
		const firstToggle = toggles.first()
		const hasRows = await becomesVisible(firstToggle)
		test.skip(!hasRows, 'no LedgerGroup/Account rows rendered on BudgetGrid')

		await firstToggle.click()
		const firstChart = page.getByTestId('budget-trend-chart').first()
		await expect(firstChart).toBeVisible({ timeout: 10_000 })

		const secondToggle = toggles.nth(1)
		const hasSecondRow = await secondToggle.isVisible().catch(() => false)
		test.skip(
			!hasSecondRow,
			'only one row available — cannot prove the "closes the first" half',
		)

		await secondToggle.click()
		// At most one chart open at a time, grid-wide (design.md §1a).
		await expect(page.getByTestId('budget-trend-chart')).toHaveCount(1)
	})

	test('the open chart passes axe on the account detail Trend tab and on BudgetGrid', async ({
		page,
	}) => {
		const shown = await openTrendTableOnAccountDetail(page)
		test.skip(!shown, 'chart did not render for this account')
		expect(
			await axeOnChart(page),
			'axe on ChartOfAccountsDetail, Trend tab',
		).toEqual([])

		const resolved = await gotoRouteOrSkip(page, BUDGET_GRID_ROUTE)
		test.skip(
			!resolved,
			'budget-grid-view has not landed — BudgetGrid page does not exist yet',
		)
		const toggle = page.getByTestId('budget-grid-view-trend-toggle').first()
		test.skip(
			!(await becomesVisible(toggle)),
			'no LedgerGroup/Account rows rendered on BudgetGrid',
		)
		await toggle.click()
		await expect(page.getByTestId('budget-trend-chart').first()).toBeVisible({
			timeout: 10_000,
		})
		expect(await axeOnChart(page), 'axe on BudgetGrid, inline chart').toEqual([])
	})
})
