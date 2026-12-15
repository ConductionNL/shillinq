/*
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Playwright e2e: the bookkeeper compares periods on the BTW returns list and
 * opens one return from it.
 *
 * Two returns (Q1 and Q2 of a past year) are saved with their totals, one as a
 * draft and one as submitted. The list shows, per row, the period, the
 * regime, the collected and paid VAT, the balance and the status; the row of
 * Q1 opens the return's own page, which shows the same totals as figures.
 * Both returns are deleted afterwards, and any left behind by an earlier run
 * with the same numbers are deleted first.
 *
 * @spec openspec/specs/bookkeeping-vat-btw-filing/spec.md
 *
 * @e2e bookkeeping-vat-btw-filing::the-bookkeeper-compares-periods
 * @e2e bookkeeping-vat-btw-filing::from-list-to-detail
 */

import type { APIRequestContext } from '@playwright/test'

import { expect, test } from '@playwright/test'

const PAGE = '/index.php/apps/shillinq/vat-returns'
const OBJECTS = '/index.php/apps/openregister/api/objects/shillinq/BtwAangifte'
const HEADERS = { 'OCS-APIRequest': 'true' }
const STAMP = Date.now()
const YEAR = 2030 + (Math.floor(STAMP / 1000) % 40)
const Q1 = `E2E-CMP-${YEAR}-Q1`
const Q2 = `E2E-CMP-${YEAR}-Q2`

/**
 * Delete every return carrying the number.
 *
 * @param request The request context.
 * @param number The return number.
 */
async function removeByNumber(request: APIRequestContext, number: string): Promise<void> {
	const found = await request.get(`${OBJECTS}?returnNumber=${number}&_limit=50`, {
		headers: HEADERS,
	})
	const body = await found.json().catch(() => ({ results: [] }))
	for (const row of body.results ?? []) {
		const id = row.id ?? row['@self']?.id
		if (id && row.returnNumber === number) {
			await request.delete(`${OBJECTS}/${id}`, { headers: HEADERS })
		}
	}
}

/**
 * Save one quarterly return with its rolled-up totals.
 *
 * @param request The request context.
 * @param number The return number.
 * @param quarter The quarter, 1 to 4.
 * @param collected The VAT collected.
 * @param paid The VAT paid.
 * @param statusCode The lifecycle state.
 * @return The saved object's id.
 */
async function saveReturn(
	request: APIRequestContext,
	number: string,
	quarter: number,
	collected: number,
	paid: number,
	statusCode: string,
): Promise<string> {
	const context = await request.get('/index.php/apps/shillinq/api/administrations/context', {
		headers: HEADERS,
	})
	const administrationId = String(
		((await context.json()) as { activeAdministrationId?: string }).activeAdministrationId ?? '',
	)
	expect(administrationId, 'the caller has an active administration').not.toBe('')
	const first = String((quarter - 1) * 3 + 1).padStart(2, '0')
	const lastMonth = String(quarter * 3).padStart(2, '0')
	const lastDay = quarter === 1 || quarter === 4 ? '31' : '30'
	const created = await request.post(OBJECTS, {
		headers: HEADERS,
		data: {
			administrationId,
			returnNumber: number,
			period: 'quarter',
			periodYear: YEAR,
			periodNumber: quarter,
			startDate: `${YEAR}-${first}-01`,
			endDate: `${YEAR}-${lastMonth}-${lastDay}`,
			regime: 'standard',
			totalVATCollected: collected,
			totalVATPaid: paid,
			vatBalance: Math.round((collected - paid) * 100) / 100,
			statusCode,
		},
	})
	expect(created.ok(), await created.text()).toBe(true)
	const body = await created.json()
	return String(body.id ?? body['@self']?.id ?? '')
}

test.describe('comparing BTW returns across periods', () => {
	let q1Id = ''

	test.beforeAll(async ({ request }) => {
		await removeByNumber(request, Q1)
		await removeByNumber(request, Q2)
		q1Id = await saveReturn(request, Q1, 1, 2100, 600, 'draft')
		await saveReturn(request, Q2, 2, 450, 900, 'submitted')
	})

	test.afterAll(async ({ request }) => {
		await removeByNumber(request, Q1)
		await removeByNumber(request, Q2)
	})

	// @e2e bookkeeping-vat-btw-filing::the-bookkeeper-compares-periods
	test('each row shows its period, regime, collected and paid VAT, balance and status', async ({
		page,
	}) => {
		await page.goto(PAGE)
		const q1 = page
			.locator('tr[data-testid="cn-object-row"]')
			.filter({ hasText: Q1 })
		const q2 = page
			.locator('tr[data-testid="cn-object-row"]')
			.filter({ hasText: Q2 })
		await expect(q1).toHaveCount(1, { timeout: 30_000 })
		await expect(q2).toHaveCount(1)

		// Collected 2,100.00 against paid 600.00: a balance of 1,500.00 to pay.
		const q1Cells = (await q1.locator('td').allInnerTexts()).map((t) => t.trim())
		expect(q1Cells).toContain('quarter')
		expect(q1Cells).toContain('1')
		expect(q1Cells).toContain('standard')
		expect(q1Cells).toContain('draft')
				expect(q1Cells).toEqual(expect.arrayContaining(['2100', '600', '1500']))

		// The second quarter paid more than it collected: a refund of 450.00.
		const q2Cells = (await q2.locator('td').allInnerTexts()).map((t) => t.trim())
		expect(q2Cells).toContain('2')
		expect(q2Cells).toContain('submitted')
		expect(q2Cells).toEqual(expect.arrayContaining(['450', '900', '-450']))
	})

	// @e2e bookkeeping-vat-btw-filing::from-list-to-detail
	test('a row opens the return page with its figures', async ({ page }) => {
		await page.goto(PAGE)
		const row = page
			.locator('tr[data-testid="cn-object-row"]')
			.filter({ hasText: Q1 })
		await expect(row).toHaveCount(1, { timeout: 30_000 })
		await row.locator('a[data-testid="cn-row-link"]').first().click()
		await expect(page).toHaveURL(new RegExp(`/vat-returns/${q1Id}`))
		await expect(page.getByText(Q1).first()).toBeVisible()
		// The headline figures of the return page.
		await expect(page.getByText(/2[.,]?100/).first()).toBeVisible()
		await expect(page.getByText(/1[.,]?500/).first()).toBeVisible()
	})
})
