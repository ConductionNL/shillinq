/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Gate-19 Playwright UI coverage — budget-core-schema.
 *
 * Covers the three browser-visible scenarios `design.md` §9 names for this
 * change's minimal index/detail pages (`AnnualBudgets`/`LedgerGroups`/
 * `BudgetLines`, all declared with NO custom `component` — see
 * `src/manifest.d/budget-core-schema.json` — so they render through the
 * GENERIC manifest renderer: `cn-index-page`/`cn-detail-page` testids, never
 * an app-invented one, per the `provincies-bbv-variant.spec.ts` precedent
 * this file follows):
 *
 *  - The `Budgets` top-level nav group is reachable and its three index
 *    pages resolve.
 *  - The seeded, P&L-shaped `LedgerGroup` rows (design.md §3c) are visible
 *    on the `LedgerGroups` index after a fresh import.
 *  - A `BudgetLine` detail page renders the 12 monthly amount fields and an
 *    operator-entered value persists (schema-shape smoke test only — the
 *    real grid UX is `budget-grid-view`'s scope).
 *
 * Everything else this change ships (the `Budget` schema-split rename, the
 * migrator, the `AnnualBudgetDefaultGuard` one-default invariant, the
 * `BudgetVsActualsReader`/`Calculator` roll-up, the §6a positive-control
 * findings) is `@e2e exclude`d — backend-only or platform-diagnostic, per
 * `specs/budget-core-schema/spec.md` and `design.md` §9 — and covered
 * instead by `BudgetSchemaSplitMigratorTest`, `AnnualBudgetDefaultGuardTest`,
 * `BudgetVsActualsReaderTest`/`CalculatorTest` (PHPUnit).
 *
 * Spec scenarios covered:
 *   - The Budgets navigation group and its pages are reachable
 *   - A fresh import ships day-one, P&L-shaped LedgerGroup data
 *   - A nested `LedgerGroup` is reachable from its parent
 *   - A manually entered budget line persists its 12 monthly amounts
 *
 * @e2e budget-core-schema::the-budgets-navigation-group-and-its-pages-are-reachable
 * @e2e budget-core-schema::a-fresh-import-ships-day-one-pl-shaped-ledgergroup-data
 * @e2e budget-core-schema::a-nested-ledgergroup-is-reachable-from-its-parent
 * @e2e budget-core-schema::a-manually-entered-budget-line-persists-its-12-monthly-amounts
 *
 * Fixtures (30 Nov 2026 live pass): every index here is scoped to the
 * active administration (`AdministrationScopedIndex.vue`, REQ-LMA-002), and
 * REQ-BCS-004 makes `LedgerGroup` per-administration. The seeded P&L rows of
 * REQ-BCS-005 ship in the `template` administration, which no install makes
 * active, so they never show on the index. The seed is therefore asserted
 * through the objects API, and the UI scenarios run on an `AnnualBudget`, a
 * parent `LedgerGroup` and two children this file creates in the active
 * administration (removed again in `afterAll`), the same approach as
 * `purchase-requisitions.spec.ts`. Buttons are looked up inside the index
 * page: a page-wide `/create|add|new/i` also matches the navigation's
 * "New Booking", which opens the journal-entry dialog.
 *
 * @spec openspec/specs/budget-core-schema/spec.md
 */

import type { APIRequestContext, Page } from '@playwright/test'

import { expect, request as pwRequest, test } from '@playwright/test'
import { OrFixtures, UNIQUE_PREFIX } from './workflows/_fixtures.ts'

const APP = '/apps/shillinq'
const ANNUAL_BUDGETS_ROUTE = '/begroting/annual-budgets'
const LEDGER_GROUPS_ROUTE = '/begroting/ledger-groups'
const BUDGET_LINES_ROUTE = '/begroting/budget-lines'
const OCS = { 'OCS-APIRequest': 'true' }

/** The administration the seeded P&L rows ship in (register.d/budget-core-schema.json). */
const SEED_ADMINISTRATION = 'template'

const FIXTURE_BUDGET_NAME = `${UNIQUE_PREFIX} begroting`
const FIXTURE_PARENT = {
	code: `${UNIQUE_PREFIX}-PERS`,
	name: `${UNIQUE_PREFIX} Personeel`,
}
const FIXTURE_CHILDREN = [
	{ code: `${UNIQUE_PREFIX}-LONE`, name: `${UNIQUE_PREFIX} Lonen en salarissen` },
	{
		code: `${UNIQUE_PREFIX}-SOCL`,
		name: `${UNIQUE_PREFIX} Sociale lasten en pensioenlasten`,
	},
]

let api: APIRequestContext | undefined
let fx: OrFixtures | undefined
let administrationId = ''
/** BudgetLines the create test made through the form, removed in afterAll. */
const createdLines: string[] = []

test.beforeAll(async ({ baseURL }) => {
	api = await pwRequest.newContext({
		baseURL,
		storageState: 'tests/e2e/.auth/admin.json',
	})
	fx = new OrFixtures(api)
	const context = await api.get(`/index.php${APP}/api/administrations/context`, {
		headers: OCS,
	})
	expect(
		context.ok(),
		`administration context: HTTP ${context.status()}`,
	).toBeTruthy()
	administrationId = String((await context.json())?.activeAdministrationId ?? '')
	expect(
		administrationId,
		'an active administration exists (the setup wizard or ci-seed.sh creates one)',
	).not.toEqual('')

	await fx.create('AnnualBudget', {
		administrationId,
		fiscalYear: 2099,
		name: FIXTURE_BUDGET_NAME,
		isDefault: false,
		state: 'draft',
	})
	await fx.create('LedgerGroup', { administrationId, ...FIXTURE_PARENT, order: 1 })
	for (const [index, child] of FIXTURE_CHILDREN.entries()) {
		await fx.create('LedgerGroup', {
			administrationId,
			...child,
			order: index + 2,
			parentLedgerGroupId: FIXTURE_PARENT.code,
		})
	}
})

test.afterAll(async () => {
	for (const id of createdLines) {
		await fx?.remove('BudgetLine', id)
	}
	await fx?.cleanup()
	await api?.dispose()
})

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
 * falling through to `src/main.js`'s `/:pathMatch(.*)*` catch-all redirect
 * to Dashboard) — the `provincies-bbv-variant.spec.ts` `gotoRoute()`
 * precedent.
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
 * The names of one administration's LedgerGroups, read through the objects API.
 *
 * @param administration The administration to read.
 */
async function ledgerGroupNames(administration: string): Promise<string[]> {
	const res = await api!.get(
		`/index.php/apps/openregister/api/objects/shillinq/LedgerGroup?administrationId=${encodeURIComponent(administration)}&_limit=200`,
		{ headers: OCS },
	)
	expect(res.ok(), `LedgerGroup list: HTTP ${res.status()}`).toBeTruthy()
	const body = await res.json()
	const rows: Array<Record<string, unknown>> = body.results ?? body ?? []
	return rows.map((row) => String(row.name ?? ''))
}

test.describe('budget-core-schema — Budgets nav group + index pages (REQ-BCS-009)', () => {
	test.beforeEach(async ({ page }) => {
		page.setViewportSize({ width: 1600, height: 1200 })
	})

	/**
	 * @e2e budget-core-schema::the-budgets-navigation-group-and-its-pages-are-reachable
	 *
	 * The `Budgets` top-level group (`src/manifest.d/budget-core-schema.json`)
	 * is relocated into the Cluster-4 `Banking & Cashflow` group via
	 * `src/menu-layout.json#relocations` (design.md §7b — done directly in
	 * this change rather than deferred, since `nav-six-clusters`/PR #923 had
	 * already merged by implementation time). The menu assertion opens
	 * Banking & Cashflow first, then Budgets, before checking each leaf link.
	 */
	test('Budgets nav group opens under Banking & Cashflow with its three leaves', async ({
		page,
	}) => {
		await page.goto(APP + '/')
		await page.waitForLoadState('domcontentloaded')
		await dismissOverlays(page)

		const bankingCashflow = page.getByRole('link', {
			name: /Banking.*Cashflow/i,
		})
		await expect(bankingCashflow.first()).toBeVisible({ timeout: 15_000 })

		// `src/menu-layout.json` relocations documents its own semantics:
		// "groups dissolve into the target, leaves move under it" — the
		// `Budgets` source group has no surviving group label to assert on
		// after `"Budgets": "BankingCashflow"` relocates it; only its three
		// leaves are expected to remain reachable, flattened alongside
		// BankingCashflow's own children. Also: the top-level LINK navigates
		// to the overview page rather than expanding children — the
		// dedicated toggle (`CnAppNav` stamps `cn-nav-entry-<id>`, per
		// chart-of-accounts.spec.ts's own precedent) is what reveals them.
		await page
			.locator('[data-testid="cn-nav-entry-BankingCashflow"]')
			.getByRole('button', { name: /menu/i })
			.click()

		for (const label of ['Annual Budgets', 'Ledger Groups', 'Budget Lines']) {
			await expect(
				page.getByRole('link', { name: label }).first(),
				`nav leaf "${label}" must be reachable under Banking & Cashflow`,
			).toBeVisible({ timeout: 10_000 })
		}
	})

	/**
	 * @e2e budget-core-schema::the-budgets-navigation-group-and-its-pages-are-reachable
	 */
	test('AnnualBudgets index resolves and its row navigates to a working detail page', async ({
		page,
	}) => {
		await gotoRoute(page, ANNUAL_BUDGETS_ROUTE)
		const index = page.getByTestId('cn-index-page')
		await expect(index).toBeVisible({ timeout: 15_000 })

		const row = index
			.locator('table tbody tr')
			.filter({ hasText: FIXTURE_BUDGET_NAME })
		await expect(
			row,
			'the fixture AnnualBudget of the active administration is listed',
		).toBeVisible({
			timeout: 15_000,
		})

		await row.getByRole('link').first().click()
		await expect(page.getByTestId('cn-detail-page')).toBeVisible({
			timeout: 15_000,
		})
	})

	/**
	 * @e2e budget-core-schema::the-budgets-navigation-group-and-its-pages-are-reachable
	 */
	test('LedgerGroups index resolves and its row navigates to a working detail page', async ({
		page,
	}) => {
		await gotoRoute(page, LEDGER_GROUPS_ROUTE)
		const index = page.getByTestId('cn-index-page')
		await expect(index).toBeVisible({ timeout: 15_000 })

		const row = index
			.locator('table tbody tr')
			.filter({ hasText: FIXTURE_PARENT.name })
		await expect(
			row,
			'the fixture LedgerGroup of the active administration is listed',
		).toBeVisible({
			timeout: 15_000,
		})

		await row.getByRole('link').first().click()
		await expect(page.getByTestId('cn-detail-page')).toBeVisible({
			timeout: 15_000,
		})
	})

	/**
	 * @e2e budget-core-schema::the-budgets-navigation-group-and-its-pages-are-reachable
	 */
	test('BudgetLines index resolves', async ({ page }) => {
		await gotoRoute(page, BUDGET_LINES_ROUTE)
		await expect(page.getByTestId('cn-index-page')).toBeVisible({
			timeout: 15_000,
		})
	})
})

test.describe('budget-core-schema — LedgerGroup seeded data (REQ-BCS-005)', () => {
	test.beforeEach(async ({ page }) => {
		page.setViewportSize({ width: 1600, height: 1200 })
	})

	/**
	 * @e2e budget-core-schema::a-fresh-import-ships-day-one-pl-shaped-ledgergroup-data
	 *
	 * design.md §3c: the seed is P&L-shaped (sourced from `rj270-pl.json`),
	 * shipped in the `template` administration. Read through the objects API,
	 * because the index shows the active administration only.
	 */
	test('P&L-shaped LedgerGroup rows are seeded, and no balance-sheet row is', async () => {
		const names = await ledgerGroupNames(SEED_ADMINISTRATION)
		for (const label of [
			'Omzet',
			'Personeel',
			'Huisvestingskosten',
			'Lonen en salarissen',
			'Sociale lasten en pensioenlasten',
		]) {
			expect(
				names,
				`seeded LedgerGroup "${label}" ships with the import`,
			).toContain(label)
		}

		// "Liquide middelen" (cash) is deliberately NOT asserted absent:
		// budget-scenarios legitimately seeds a cash LedgerGroup of that name
		// (REQ-BSC-009, `register.d/budget-scenarios.json`) so its
		// LEDGER_AMOUNT_DELTA modifier has an account to target. "Voorraden"
		// (stock) stays asserted: nothing seeds it, so it still witnesses that
		// this capability's own seed is P&L-shaped.
		expect(
			names,
			'balance-sheet row "Voorraden" must NOT be seeded by budget-core-schema (design.md §3c)',
		).not.toContain('Voorraden')
	})

	/**
	 * @e2e budget-core-schema::a-nested-ledgergroup-is-reachable-from-its-parent
	 *
	 * REQ-BCS-004 scenario: a nested LedgerGroup is reachable from its
	 * parent's detail page through the `children` relatedCollection
	 * (`parentLedgerGroupId` holds the parent's code). Run on the fixture
	 * parent and children of the active administration.
	 */
	test("a parent ledger group's detail page lists its two children", async ({
		page,
	}) => {
		await gotoRoute(page, LEDGER_GROUPS_ROUTE)
		const index = page.getByTestId('cn-index-page')
		await expect(index).toBeVisible({ timeout: 15_000 })

		const parentRow = index
			.locator('table tbody tr')
			.filter({ hasText: FIXTURE_PARENT.name })
		await expect(parentRow).toBeVisible({ timeout: 15_000 })
		await parentRow.getByRole('link').first().click()

		const detail = page.getByTestId('cn-detail-page')
		await expect(detail).toBeVisible({ timeout: 15_000 })
		for (const child of FIXTURE_CHILDREN) {
			await expect(
				detail.getByText(child.name, { exact: false }).first(),
				`child LedgerGroup "${child.name}" must be listed on its parent's detail page`,
			).toBeVisible({ timeout: 15_000 })
		}
	})
})

test.describe('budget-core-schema — BudgetLine 12 monthly columns (REQ-BCS-007)', () => {
	test.beforeEach(async ({ page }) => {
		page.setViewportSize({ width: 1600, height: 1200 })
	})

	/**
	 * @e2e budget-core-schema::a-manually-entered-budget-line-persists-its-12-monthly-amounts
	 *
	 * REQ-BCS-007 scenario: an operator creates a BudgetLine on the fixture
	 * budget and ledger group, enters a value for each of the 12 monthly
	 * fields, saves, and the line keeps all 12 values on reload, with
	 * `source: "manual"`.
	 */
	test('a manually entered BudgetLine persists its 12 monthly amounts on reload', async ({
		page,
	}) => {
		await gotoRoute(page, BUDGET_LINES_ROUTE)
		const index = page.getByTestId('cn-index-page')
		await expect(index).toBeVisible({ timeout: 15_000 })

		await index.getByRole('button', { name: /add budget line/i }).click()
		const dialog = page.getByRole('dialog', { name: /create budget line/i })
		await expect(dialog).toBeVisible({ timeout: 10_000 })

		await dialog.getByLabel('Administration ID').fill(administrationId)
		await dialog.getByRole('combobox', { name: /annual budget/i }).click()
		await page.getByRole('option', { name: FIXTURE_BUDGET_NAME }).first().click()
		const ledgerGroup = dialog.getByRole('combobox', { name: /ledger group/i })
		await ledgerGroup.click()
		await ledgerGroup.fill(FIXTURE_PARENT.name)
		await page.getByRole('option', { name: FIXTURE_PARENT.name }).first().click()

		const months = [
			'January',
			'February',
			'March',
			'April',
			'May',
			'June',
			'July',
			'August',
			'September',
			'October',
			'November',
			'December',
		]
		const amounts = months.map((_, i) => String((i + 1) * 10000 + 7))
		for (const [i, month] of months.entries()) {
			await dialog.getByLabel(new RegExp(`^${month} Amount`)).fill(amounts[i])
		}

		const created = page.waitForResponse(
			(response) =>
				response.request().method() === 'POST'
				&& /\/api\/(v1\/)?objects\//.test(response.url()),
		)
		await dialog.getByRole('button', { name: /^create$/i }).click()
		const response = await created
		expect(
			response.ok(),
			`BudgetLine create: HTTP ${response.status()}`,
		).toBeTruthy()
		const body = await response.json()
		const id = String(body?.['@self']?.id ?? body?.id ?? '')
		expect(id, 'the create answer names the new BudgetLine').not.toEqual('')
		createdLines.push(id)

		await page.goto(`${APP}${BUDGET_LINES_ROUTE}/${id}`, {
			waitUntil: 'domcontentloaded',
		})
		await page.reload()
		const detail = page.getByTestId('cn-detail-page')
		await expect(detail).toBeVisible({ timeout: 15_000 })
		// The detail page labels the months short, as BudgetLineDetail's
		// overrides declare them (src/manifest.d/budget-core-schema.json).
		for (const [i, month] of months.entries()) {
			const shown = Number(amounts[i]).toLocaleString('en-US')
			await expect(
				detail.getByRole('button', {
					name: `${shown} Edit ${month.slice(0, 3)}`,
					exact: true,
				}),
				`the detail page shows ${month} as ${shown} after a reload`,
			).toBeVisible({ timeout: 10_000 })
		}
		await expect(
			detail.getByRole('button', { name: 'manual Edit Source' }),
		).toBeVisible()

		const stored = await fx!.get('BudgetLine', id)
		expect(stored.source, 'a line typed in by hand is marked manual').toBe(
			'manual',
		)
		for (const [i, month] of months.entries()) {
			const key = `month${String(i + 1).padStart(2, '0')}Amount`
			expect(Number(stored[key]), `${month} keeps ${amounts[i]}`).toBe(
				Number(amounts[i]),
			)
		}
	})
})
