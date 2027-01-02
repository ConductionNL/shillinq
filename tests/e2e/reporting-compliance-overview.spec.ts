/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Playwright coverage for the ReportingComplianceOverview cluster landing page.
 *
 * The page is a declared `links` page (`src/manifest.d/reporting-compliance.json`,
 * declarative-pages-g12, shillinq#5506) drawn by the shared CnLinkCardsPage.
 * Its cards carry `data-testid="cn-link-card"` and the manifest card id in
 * `data-card-id`; its categories are `cn-link-cards-group` sections with the
 * category key in `data-group`. Locators use those ids, never labels: the
 * catalogue has a card literally labelled "Scenarios", and a label-shaped
 * locator has already matched another page's nav leaf and reported a false PASS.
 *
 * Covered:
 *  - the route resolves and renders several category groups with cards;
 *  - the page is reachable through the `ReportingCompliance` navigation entry;
 *  - a report-view card opens that report's own page;
 *  - the "View generated reports" card reaches GeneratedReportsIndex;
 *  - a generate card opens GeneratedReportsIndex with `?generate=<id>`.
 *
 * Generating a report is NOT driven here: it POSTs `/api/reporting/generate`
 * and writes a persisted `GeneratedReport` into the shared administration on
 * every run, which belongs to the reporting backend suite.
 *
 * @e2e reporting-report-library::the-overview-shows-the-catalogue-grouped-by-category
 * @e2e reporting-report-library::the-overview-opens-from-the-cluster-entry
 * @e2e reporting-report-library::a-report-card-opens-its-report
 * @e2e reporting-report-library::the-generated-reports-link-opens-the-generated-reports-list
 */

import type { Page } from '@playwright/test'

import { expect, test } from '@playwright/test'

const APP = '/apps/shillinq'
const OVERVIEW_ROUTE = '/reporting-compliance'
const GENERATED_ROUTE = '/reporting-compliance/generated'

/**
 * A `kind: "view"` catalogue entry (a `links` card with a `route`)
 * whose target page is a plain manifest index — so clicking its card link is a
 * pure navigation, with no generation side effect.
 */
const SAMPLE_VIEW_CARD = {
	id: 'TrialBalance',
	/** `TrialBalance`'s manifest route. */
	route: '/financial-statements/trial-balance',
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
 * Deep-link to a manifest route and prove the SPA resolved it rather than
 * falling through to the `/:pathMatch(.*)*` catch-all redirect to Dashboard
 * (`src/main.js`) — the `budget-core-schema.spec.ts` `gotoRoute()` precedent.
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

/** Wait for the declared page to draw its cards. */
async function awaitOverview(page: Page): Promise<void> {
	await expect(page.getByTestId('cn-link-cards-page')).toBeVisible({
		timeout: 15_000,
	})
	await expect(page.getByTestId('cn-link-card').first()).toBeVisible({
		timeout: 15_000,
	})
}

function card(page: Page, id: string) {
	return page.locator(`[data-testid="cn-link-card"][data-card-id="${id}"]`)
}

test.describe('reporting-compliance-consolidation — the ReportingComplianceOverview landing page', () => {
	test.beforeEach(async ({ page }) => {
		page.setViewportSize({ width: 1600, height: 1200 })
		test.setTimeout(120_000)
	})

	/**
	 * @e2e reporting-report-library::the-overview-shows-the-catalogue-grouped-by-category
	 */
	test('the route resolves and the page renders its category-grouped report cards', async ({
		page,
	}) => {
		await gotoRoute(page, OVERVIEW_ROUTE)
		await awaitOverview(page)

		const groups = page.getByTestId('cn-link-cards-group')
		expect(
			await groups.count(),
			'the catalogue groups reports across several categories',
		).toBeGreaterThan(1)
		expect(
			await page.getByTestId('cn-link-card').count(),
			'report cards render',
		).toBeGreaterThan(1)
	})

	/**
	 * @e2e reporting-report-library::the-overview-opens-from-the-cluster-entry
	 *
	 * The entry is addressed by its manifest id, not by its label:
	 * `menu-layout.json` relocates leaves INTO this cluster, so a label-shaped
	 * locator can match a descendant.
	 */
	test('the landing page is reachable by clicking the Reporting & Compliance cluster entry', async ({
		page,
	}) => {
		await page.goto(`${APP}/`, {
			waitUntil: 'domcontentloaded',
			timeout: 25_000,
		})
		await page.waitForSelector('#content-vue', { timeout: 15_000 })
		await dismissOverlays(page)

		const entry = page.getByTestId('cn-nav-entry-ReportingCompliance')
		await expect(
			entry,
			'ReportingCompliance is a top-level nav entry',
		).toBeVisible({ timeout: 15_000 })
		await entry.locator('a.app-navigation-entry-link').first().click()

		await expect(page).toHaveURL(
			(url) => url.pathname.endsWith(OVERVIEW_ROUTE),
			{ timeout: 15_000 },
		)
		await awaitOverview(page)
	})

	/**
	 * @e2e reporting-report-library::a-report-card-opens-its-report
	 */
	test('a report card link navigates to that report’s own page', async ({
		page,
	}) => {
		await gotoRoute(page, OVERVIEW_ROUTE)
		await awaitOverview(page)

		const sample = card(page, SAMPLE_VIEW_CARD.id)
		await expect(
			sample,
			`the page offers the ${SAMPLE_VIEW_CARD.id} view card`,
		).toBeVisible({ timeout: 15_000 })
		await sample.click()

		await expect(page).toHaveURL(
			(url) => url.pathname.endsWith(SAMPLE_VIEW_CARD.route),
			{ timeout: 15_000 },
		)
		await expect(page.getByTestId('cn-index-page')).toBeVisible({
			timeout: 15_000,
		})
	})

	/**
	 * @e2e reporting-report-library::the-generated-reports-link-opens-the-generated-reports-list
	 *
	 * The overview is the only entry point to `GeneratedReportsIndex`: the
	 * former "Generated reports" menu leaf was deleted.
	 */
	test('the “View generated reports” card reaches GeneratedReportsIndex', async ({
		page,
	}) => {
		await gotoRoute(page, OVERVIEW_ROUTE)
		await awaitOverview(page)

		const link = card(page, 'GeneratedReports')
		await expect(link).toBeVisible({ timeout: 15_000 })
		await link.click()

		await expect(page).toHaveURL(
			(url) => url.pathname.endsWith(GENERATED_ROUTE),
			{ timeout: 15_000 },
		)
		await expect(page.getByTestId('generated-reports')).toBeVisible({
			timeout: 15_000,
		})
		await expect(page.getByTestId('generated-reports-table')).toBeVisible({
			timeout: 15_000,
		})
	})

	/**
	 * A generate card opens the generated reports page with the report chosen,
	 * where GenerateReportDialog offers its formats. Only the navigation is
	 * asserted: confirming the dialog would write a GeneratedReport.
	 */
	test('a generate card opens the generated reports page for that report', async ({
		page,
	}) => {
		await gotoRoute(page, OVERVIEW_ROUTE)
		await awaitOverview(page)

		const generate = card(page, 'vat-return')
		await expect(generate).toBeVisible({ timeout: 15_000 })
		await generate.click()

		await expect(page).toHaveURL(
			(url) =>
				url.pathname.endsWith(GENERATED_ROUTE)
				&& url.searchParams.get('generate') === 'vat-return',
			{ timeout: 15_000 },
		)
	})
})
