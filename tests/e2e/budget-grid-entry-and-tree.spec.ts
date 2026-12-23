/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Budget grid with its own fixtures: the scenarios of the `budget-grid-view`
 * spec that `budget-grid-view.spec.ts` can only reach when the install
 * happens to carry LedgerGroup / BudgetLine data (it skips otherwise).
 *
 * This file seeds exactly what each scenario's GIVEN names, through the
 * OpenRegister objects API, in the ACTIVE administration (the grid and the
 * budget editor read that one only), and removes it again in afterAll:
 *   - a root ledger group "Personeel" with two child groups,
 *   - a leaf ledger group with an account range and one excluded number,
 *     plus three accounts inside that range,
 *   - a draft annual budget (editing, spreading, the projected line),
 *   - a draft annual budget with a typed Personeel line (Start next year),
 *   - a default annual budget with Q1 month amounts (quarter granularity).
 * Fiscal years are computed from today so the budgets stay inside the
 * multi-year window (this year up to four ahead) the editor lists.
 *
 * Gate-19 @e2e traceability:
 *   @e2e budget-grid-view::a-controller-budgets-personnel-for-january
 *   @e2e budget-grid-view::a-projected-line-cannot-be-typed-over
 *   @e2e budget-grid-view::spreading-a-year
 *   @e2e budget-grid-view::starting-2027-at-three-percent-more
 *   @e2e budget-grid-view::expanding-a-verzamelpost-with-child-groups-reveals-them-not-accounts
 *   @e2e budget-grid-view::expanding-a-leaf-verzamelpost-reveals-its-resolved-grootboek-accounts
 *   @e2e budget-grid-view::a-row-expands-via-enter-or-space-without-a-pointer-click
 *   @e2e budget-grid-view::clicking-a-grootboek-row-opens-its-chart-of-accounts-detail-page
 *   @e2e budget-grid-view::quarter-granularity-aggregates-three-monthly-budgetline-amounts-per-column
 *   @e2e budget-grid-view::an-open-or-closing-period-still-shows-budget-only
 *
 * @spec openspec/specs/budget-grid-view/spec.md
 */

import type { APIRequestContext, Locator, Page } from '@playwright/test'

import { expect, request as pwRequest, test } from '@playwright/test'
import { randomInt } from 'node:crypto'
import { OrFixtures, UNIQUE_PREFIX } from './workflows/_fixtures.ts'

const APP = '/apps/shillinq'
const ROUTE = '/begroting/grid'
const OCS = { 'OCS-APIRequest': 'true' }

const THIS_YEAR = new Date().getFullYear()
/** Draft budget for typing, spreading and the projected line. */
const ENTRY_YEAR = THIS_YEAR + 1
/** Draft budget Start next year copies from; ITS next year is created by the app. */
const SOURCE_YEAR = THIS_YEAR + 3
const NEXT_YEAR = SOURCE_YEAR + 1
/** Default budget whose Q1 the quarter column sums. */
const QUARTER_YEAR = THIS_YEAR + 2

const P = UNIQUE_PREFIX
const PERSONEEL = { code: `${P}-PERS`, name: `${P} Personeel` }
const CHILDREN = [
	{ code: `${P}-LONE`, name: `${P} Lonen` },
	{ code: `${P}-SOCL`, name: `${P} Sociale lasten` },
]
const PROJECTED = { code: `${P}-PROJ`, name: `${P} Geprojecteerd` }

// Five-digit account numbers keep clear of the seeded four-digit chart.
const RANGE_BASE = 97000 + randomInt(90) * 10
const ACCOUNTS = [1, 2, 3].map((n) => ({
	accountNumber: String(RANGE_BASE + n),
	name: `${P} grootboek ${n}`,
}))
const EXCLUDED = ACCOUNTS[1].accountNumber
const LEAF = { code: `${P}-HUIS`, name: `${P} Huisvesting` }

const ENTRY_BUDGET = `${P} entry`
const SOURCE_BUDGET = `${P} source`
const QUARTER_BUDGET = `${P} quarter`

let api: APIRequestContext | undefined
let fx: OrFixtures | undefined
let administrationId = ''
let entryBudgetId = ''
const accountIds: Record<string, string> = {}
/** LedgerGroup object ids by code: a BudgetLine points at the id, a child at the code. */
const groupIds: Record<string, string> = {}
/** Budgets the app created (Start next year), removed in afterAll. */
const appBudgets: string[] = []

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
		'an active administration exists (ci-seed.sh creates one)',
	).not.toEqual('')

	groupIds[PERSONEEL.code] = (
		await fx.create('LedgerGroup', {
			administrationId,
			...PERSONEEL,
			order: 9001,
		})
	).id
	for (const [index, child] of CHILDREN.entries()) {
		await fx.create('LedgerGroup', {
			administrationId,
			...child,
			order: 9002 + index,
			parentLedgerGroupId: PERSONEEL.code,
		})
	}
	groupIds[PROJECTED.code] = (
		await fx.create('LedgerGroup', {
			administrationId,
			...PROJECTED,
			order: 9005,
		})
	).id
	groupIds[LEAF.code] = (
		await fx.create('LedgerGroup', {
			administrationId,
			...LEAF,
			order: 9006,
			accountRanges: [
				{ from: String(RANGE_BASE), to: String(RANGE_BASE + 9) },
			],
			excludedAccountNumbers: [EXCLUDED],
		})
	).id
	for (const account of ACCOUNTS) {
		const { id } = await fx.create('Account', {
			administrationId,
			...account,
			accountType: 'expenses',
			currency: 'EUR',
			lifecycleState: 'active',
		})
		accountIds[account.accountNumber] = id
	}

	const entry = await fx.create('AnnualBudget', {
		administrationId,
		fiscalYear: ENTRY_YEAR,
		name: ENTRY_BUDGET,
		isDefault: false,
		state: 'draft',
	})
	entryBudgetId = entry.id
	await fx.create('BudgetLine', {
		administrationId,
		annualBudgetId: entry.id,
		ledgerGroupId: groupIds[PROJECTED.code],
		source: 'projected',
		month01Amount: 5_000_00,
	})

	const source = await fx.create('AnnualBudget', {
		administrationId,
		fiscalYear: SOURCE_YEAR,
		name: SOURCE_BUDGET,
		isDefault: false,
		state: 'draft',
	})
	const twoHundredThousand: Record<string, number> = {}
	for (let month = 1; month <= 12; month++) {
		twoHundredThousand[`month${String(month).padStart(2, '0')}Amount`] =
			200_000_00
	}
	await fx.create('BudgetLine', {
		administrationId,
		annualBudgetId: source.id,
		ledgerGroupId: groupIds[PERSONEEL.code],
		source: 'manual',
		...twoHundredThousand,
	})

	const quarter = await fx.create('AnnualBudget', {
		administrationId,
		fiscalYear: QUARTER_YEAR,
		name: QUARTER_BUDGET,
		isDefault: true,
		state: 'draft',
	})
	await fx.create('BudgetLine', {
		administrationId,
		annualBudgetId: quarter.id,
		ledgerGroupId: groupIds[LEAF.code],
		source: 'manual',
		month01Amount: 1_000_00,
		month02Amount: 2_000_00,
		month03Amount: 3_000_00,
		month04Amount: 40_000_00,
	})
})

test.afterAll(async () => {
	// The budget Start next year created, and the lines the editor wrote, are not
	// in the fixture list: find them by administration and remove them too.
	if (api && fx) {
		for (const id of appBudgets) {
			await fx.remove('AnnualBudget', id).catch(() => {})
		}
		for (const schema of ['BudgetLine', 'AnnualBudget']) {
			for (const item of await objects(schema)) {
				const self = (item['@self'] ?? item) as Record<string, unknown>
				const name = String(item.name ?? '')
				const mine =
					schema === 'AnnualBudget'
						? name.startsWith(P)
						: Object.values(groupIds).includes(
								String(item.ledgerGroupId ?? ''),
							)
				if (mine) {
					await fx
						.remove(schema, String(self.id ?? item.id))
						.catch(() => {})
				}
			}
		}
	}
	await fx?.cleanup().catch(() => {})
	await api?.dispose()
})

/**
 * The objects of one schema in the active administration.
 *
 * @param schema The schema slug.
 */
async function objects(schema: string): Promise<Array<Record<string, unknown>>> {
	const res = await api!.get(
		`/index.php/apps/openregister/api/objects/shillinq/${schema}?administrationId=${encodeURIComponent(administrationId)}&_limit=500`,
		{ headers: OCS },
	)
	if (!res.ok()) {
		return []
	}
	const body = await res.json()
	return (body.results ?? body ?? []) as Array<Record<string, unknown>>
}

function budgetId(budget: Record<string, unknown>): string {
	const self = (budget['@self'] ?? budget) as Record<string, unknown>
	return String(self.id ?? budget.id ?? '')
}

async function openGrid(page: Page): Promise<void> {
	await page.setViewportSize({ width: 1600, height: 1200 })
	await page.goto(`${APP}${ROUTE}`, { waitUntil: 'domcontentloaded' })
	const wizard = page.locator('#firstrunwizard')
	if (await wizard.isVisible().catch(() => false)) {
		await page.keyboard.press('Escape').catch(() => {})
	}
	await expect(page.getByRole('heading', { name: 'Budget grid' })).toBeVisible({
		timeout: 30_000,
	})
}

function gridRow(page: Page, name: string): Locator {
	return page.getByTestId('budget-grid-row').filter({ hasText: name })
}

function entryRow(page: Page, name: string): Locator {
	return page.getByTestId('budget-entry-row').filter({ hasText: name })
}

async function chooseEntryBudget(page: Page): Promise<void> {
	const select = page.getByTestId('budget-entry-budget')
	await expect(select.locator('option', { hasText: ENTRY_BUDGET })).toHaveCount(
		1,
		{ timeout: 20_000 },
	)
	await select.selectOption({ label: `${ENTRY_YEAR}: ${ENTRY_BUDGET}` })
	await expect(entryRow(page, PERSONEEL.name)).toBeVisible({ timeout: 20_000 })
}

test.describe('budget-grid-view — seeded grid, budget entry and multi-year', () => {
	test.describe.configure({ mode: 'serial' })

	test('a-controller-budgets-personnel-for-january: a typed January amount is saved and survives a reload', async ({
		page,
	}) => {
		// @e2e budget-grid-view::a-controller-budgets-personnel-for-january
		await openGrid(page)
		await chooseEntryBudget(page)

		const january = entryRow(page, PERSONEEL.name)
			.getByTestId('budget-entry-cell')
			.first()
		await january.fill('206000')
		await january.press('Enter')
		await expect(
			entryRow(page, PERSONEEL.name).locator('.budget-entry__total'),
		).toHaveText('206000')

		await page.reload({ waitUntil: 'domcontentloaded' })
		await expect(page.getByRole('heading', { name: 'Budget grid' })).toBeVisible(
			{ timeout: 30_000 },
		)
		await chooseEntryBudget(page)
		await expect(
			entryRow(page, PERSONEEL.name).getByTestId('budget-entry-cell').first(),
		).toHaveValue('206000')

		const lines = (await objects('BudgetLine')).filter(
			(line) =>
				line.ledgerGroupId === groupIds[PERSONEEL.code]
				&& line.annualBudgetId === entryBudgetId,
		)
		expect(lines.map((line) => Number(line.month01Amount))).toEqual([206_000_00])
	})

	test('a-projected-line-cannot-be-typed-over: a projected row has no input and names its source', async ({
		page,
	}) => {
		// @e2e budget-grid-view::a-projected-line-cannot-be-typed-over
		await openGrid(page)
		await chooseEntryBudget(page)

		const row = entryRow(page, PROJECTED.name)
		await expect(row.getByTestId('budget-entry-source')).toHaveText('projected')
		await expect(row.getByTestId('budget-entry-cell')).toHaveCount(0)
		await expect(row.getByTestId('budget-entry-spread')).toHaveCount(0)

		const january = row.locator('.budget-entry__readonly').first()
		await january.focus()
		await expect(january).toBeFocused()
		await expect(january).toHaveAttribute(
			'aria-label',
			'5000, projected, read-only',
		)
	})

	test('spreading-a-year: Spread over months writes twelve equal month amounts', async ({
		page,
	}) => {
		// @e2e budget-grid-view::spreading-a-year
		await openGrid(page)
		await chooseEntryBudget(page)

		const row = entryRow(page, PERSONEEL.name)
		await row.getByTestId('budget-entry-spread').click()
		const form = page.getByTestId('budget-entry-spread-form')
		await form.locator('#budget-entry-yearly').fill('2472000')
		await form.getByRole('button', { name: 'Spread' }).click()

		const cells = row.getByTestId('budget-entry-cell')
		await expect(cells).toHaveCount(12)
		for (let month = 0; month < 12; month++) {
			await expect(cells.nth(month)).toHaveValue('206000')
		}
		await expect(row.locator('.budget-entry__total')).toHaveText('2472000')
	})

	test('starting-2027-at-three-percent-more: Start next year creates the next draft budget at +3 percent', async ({
		page,
	}) => {
		// @e2e budget-grid-view::starting-2027-at-three-percent-more
		const before = (await objects('AnnualBudget')).map(budgetId)
		expect(
			(await objects('AnnualBudget')).filter(
				(budget) => Number(budget.fiscalYear) === NEXT_YEAR,
			),
			`no ${NEXT_YEAR} budget exists yet (Start next year refuses a year that has one)`,
		).toEqual([])
		await openGrid(page)

		const multiYear = page.getByTestId('multi-year')
		const source = multiYear.getByTestId('multi-year-source')
		await expect(
			source.locator('option', { hasText: SOURCE_BUDGET }),
		).toHaveCount(1, { timeout: 20_000 })
		await source.selectOption({ label: `${SOURCE_YEAR}: ${SOURCE_BUDGET}` })
		await multiYear.getByTestId('multi-year-percentage').fill('3')
		await multiYear.getByRole('button', { name: 'Start next year' }).click()

		const table = multiYear.getByTestId('multi-year-table')
		await expect(
			table.locator('thead th', { hasText: String(NEXT_YEAR) }),
		).toBeVisible({ timeout: 20_000 })
		// Register the new budget for afterAll before asserting on it, so a red
		// run does not leave a year behind that the next run's Start refuses.
		const created = (await objects('AnnualBudget')).filter(
			(budget) =>
				Number(budget.fiscalYear) === NEXT_YEAR
				&& !before.includes(budgetId(budget)),
		)
		appBudgets.push(...created.map(budgetId))
		expect(created.map((budget) => budget.state)).toEqual(['draft'])

		const headers = await table.locator('thead th').allInnerTexts()
		const nextColumn = headers.findIndex((text) =>
			text.includes(String(NEXT_YEAR)),
		)
		const row = multiYear
			.getByTestId('multi-year-row')
			.filter({ hasText: PERSONEEL.name })
		await expect(row.locator('th, td').nth(nextColumn)).toHaveText(
			/2[.,\u202f\u00a0]?472[.,\u202f\u00a0]?000/,
		)
	})

	test('expanding-a-verzamelpost-with-child-groups-reveals-them-not-accounts', async ({
		page,
	}) => {
		// @e2e budget-grid-view::expanding-a-verzamelpost-with-child-groups-reveals-them-not-accounts
		await openGrid(page)
		const parent = gridRow(page, PERSONEEL.name)
		await expect(parent).toBeVisible({ timeout: 30_000 })
		await expect(gridRow(page, CHILDREN[0].name)).toHaveCount(0)

		await parent.getByTestId('budget-grid-expand-toggle').click()

		for (const child of CHILDREN) {
			await expect(gridRow(page, child.name)).toHaveAttribute(
				'data-row-kind',
				'ledgerGroup',
			)
		}
		// The row right under Personeel is a child group, not an account.
		const rows = page.getByTestId('budget-grid-row')
		const names = await rows.locator('th').allInnerTexts()
		const at = names.findIndex((text) => text.includes(PERSONEEL.name))
		await expect(rows.nth(at + 1)).toHaveAttribute(
			'data-row-kind',
			'ledgerGroup',
		)
		await expect(rows.nth(at + 2)).toHaveAttribute(
			'data-row-kind',
			'ledgerGroup',
		)
	})

	test('expanding-a-leaf-verzamelpost-reveals-its-resolved-grootboek-accounts', async ({
		page,
	}) => {
		// @e2e budget-grid-view::expanding-a-leaf-verzamelpost-reveals-its-resolved-grootboek-accounts
		await openGrid(page)
		const leaf = gridRow(page, LEAF.name)
		await expect(leaf).toBeVisible({ timeout: 30_000 })
		await leaf.getByTestId('budget-grid-expand-toggle').click()

		for (const account of ACCOUNTS) {
			const row = gridRow(page, `(${account.accountNumber})`)
			if (account.accountNumber === EXCLUDED) {
				await expect(row).toHaveCount(0)
			} else {
				await expect(row).toHaveAttribute('data-row-kind', 'account')
			}
		}
	})

	test('a-row-expands-via-enter-or-space-without-a-pointer-click', async ({
		page,
	}) => {
		// @e2e budget-grid-view::a-row-expands-via-enter-or-space-without-a-pointer-click
		await openGrid(page)
		const toggle = gridRow(page, PERSONEEL.name).getByTestId(
			'budget-grid-expand-toggle',
		)
		await expect(toggle).toHaveAttribute('aria-expanded', 'false', {
			timeout: 30_000,
		})
		await toggle.focus()

		await page.keyboard.press('Enter')
		await expect(toggle).toHaveAttribute('aria-expanded', 'true')
		await expect(gridRow(page, CHILDREN[0].name)).toBeVisible()

		await page.keyboard.press('Space')
		await expect(toggle).toHaveAttribute('aria-expanded', 'false')
		await expect(gridRow(page, CHILDREN[0].name)).toHaveCount(0)
	})

	test('clicking-a-grootboek-row-opens-its-chart-of-accounts-detail-page', async ({
		page,
	}) => {
		// @e2e budget-grid-view::clicking-a-grootboek-row-opens-its-chart-of-accounts-detail-page
		await openGrid(page)
		await gridRow(page, LEAF.name)
			.getByTestId('budget-grid-expand-toggle')
			.click()
		const account = ACCOUNTS[0]
		await gridRow(page, `(${account.accountNumber})`)
			.getByTestId('budget-grid-account-link')
			.click()

		await expect(page).toHaveURL(
			new RegExp(`/chart-of-accounts/${accountIds[account.accountNumber]}`),
		)
		await expect(page.getByText(account.name).first()).toBeVisible({
			timeout: 20_000,
		})
	})

	test('quarter-granularity-aggregates-three-monthly-budgetline-amounts-per-column', async ({
		page,
	}) => {
		// @e2e budget-grid-view::quarter-granularity-aggregates-three-monthly-budgetline-amounts-per-column
		// @e2e budget-grid-view::an-open-or-closing-period-still-shows-budget-only
		await openGrid(page)
		await expect(gridRow(page, LEAF.name)).toBeVisible({ timeout: 30_000 })
		// Every control change reloads the grid; wait for each load so an
		// earlier (month) response cannot land after the quarter one.
		const loaded = (): Promise<unknown> =>
			page.waitForResponse((res) => res.url().includes('/api/budget-grid?'))
		let load = loaded()
		await page.getByTestId('budget-grid-start-period').fill(`${QUARTER_YEAR}-01`)
		await load
		load = loaded()
		await page.getByTestId('budget-grid-end-period').fill(`${QUARTER_YEAR}-06`)
		await load
		load = loaded()
		await page.getByTestId('budget-grid-granularity').selectOption('quarter')
		await load

		const headers = page.getByTestId('budget-grid-column-header')
		await expect(headers).toHaveCount(3, { timeout: 20_000 })
		const labels = await headers.allInnerTexts()
		expect(labels[0]).toMatch(/Q1/)

		const firstQuarter = gridRow(page, LEAF.name).locator('td').first()
		// 1,000 + 2,000 + 3,000 = 6,000 (April's 40,000 belongs to Q2).
		await expect(firstQuarter.locator('.budget-grid-cell__budget')).toHaveText(
			/6[.,\u202f\u00a0]?000[.,]00/,
		)
		const secondQuarter = gridRow(page, LEAF.name).locator('td').nth(1)
		await expect(secondQuarter.locator('.budget-grid-cell__budget')).toHaveText(
			/40[.,\u202f\u00a0]?000[.,]00/,
		)

		// A future, open period: budget only, no actual and no deviation.
		await expect(firstQuarter.locator('.budget-grid-cell__actual')).toHaveCount(
			0,
		)
		await expect(
			firstQuarter.locator('.budget-grid-cell__deviation'),
		).toHaveCount(0)
	})
})
