/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Playwright e2e: a BTW return moves through its lifecycle from the return's
 * own page. A submitted return is confirmed and finalised with the header
 * buttons, can be reopened as a draft, shows its collected, paid and balance
 * figures, and a final return offers no way to submit it again. A KOR return
 * prepared for a period is listed with zero totals.
 *
 * Every return is created here with a number of its own and removed again
 * afterwards.
 *
 * @spec openspec/specs/bookkeeping-vat-btw-filing/spec.md
 *
 * @e2e bookkeeping-vat-btw-filing::a-submitted-return-is-verified-and-filed
 * @e2e bookkeeping-vat-btw-filing::collected-vat-exceeds-paid-vat
 * @e2e bookkeeping-vat-btw-filing::only-a-draft-can-be-submitted
 * @e2e bookkeeping-vat-btw-filing::a-kor-return-has-zero-totals
 * @e2e bookkeeping-vat-btw-filing::editing-a-submitted-return-needs-a-rebase
 */

import { expect, test } from '@playwright/test'

const OBJECTS = '/index.php/apps/openregister/api/objects/shillinq/BtwAangifte'
const HEADERS = { 'OCS-APIRequest': 'true' }
const STAMP = Date.now()
const created: string[] = []

async function seed(
	request: any,
	suffix: string,
	over: Record<string, unknown>,
): Promise<string> {
	const number = `E2E-LC-${STAMP}-${suffix}`
	const res = await request.post(OBJECTS, {
		headers: HEADERS,
		data: {
			returnNumber: number,
			period: 'quarter',
			periodYear: 2031,
			periodNumber: 1,
			startDate: '2031-01-01',
			endDate: '2031-03-31',
			regime: 'standard',
			administrationId: 'ADM-001',
			statusCode: 'submitted',
			totalVATCollected: 2100,
			totalVATPaid: 600,
			vatBalance: -1500,
			...over,
		},
	})
	expect(res.status(), await res.text()).toBeLessThan(300)
	const body = await res.json()
	const id = String(body.id ?? body['@self']?.id)
	created.push(id)
	return id
}

async function openMenu(page: any): Promise<void> {
	await page
		.getByRole('button', { name: /^More$/ })
		.first()
		.click({ timeout: 30_000 })
}

async function status(request: any, id: string): Promise<string> {
	const res = await request.get(`${OBJECTS}/${id}`, { headers: HEADERS })
	return (await res.json()).statusCode
}

test.describe('a BTW return through its lifecycle', () => {
	test.afterAll(async ({ request }) => {
		for (const id of created) {
			await request.delete(`${OBJECTS}/${id}`, { headers: HEADERS })
		}
	})

	// @e2e bookkeeping-vat-btw-filing::collected-vat-exceeds-paid-vat
	test('the return page shows 2,100 collected, 600 paid and a balance of -1,500', async ({
		page,
		request,
	}) => {
		const id = await seed(request, 'kpi', {})
		await page.goto(`/index.php/apps/shillinq/vat-returns/${id}`)
		const norm = (s: string) => s.replace(/[\s\u00A0]/g, '')
		const body = page.locator('body')
		await expect(body).toContainText('BTW collected', { timeout: 30_000 })
		await expect(body).toContainText('€2,100.00', { timeout: 30_000 })
		const text = norm(await body.innerText())
		expect(text).toMatch(/600[.,]00/)
		expect(text).toContain('-€1,500.00')
	})

	// @e2e bookkeeping-vat-btw-filing::a-submitted-return-is-verified-and-filed
	test('Record confirmation verifies a submitted return and Finalize files it', async ({
		page,
		request,
	}) => {
		const id = await seed(request, 'file', {})
		await page.goto(`/index.php/apps/shillinq/vat-returns/${id}`)

		await openMenu(page)
		await page.getByRole('menuitem', { name: /Record confirmation/ }).click()
		await expect
			.poll(() => status(request, id), { timeout: 30_000 })
			.toBe('verified')

		await page.reload()
		await openMenu(page)
		await page.getByRole('menuitem', { name: /Finalize/ }).click()
		await expect
			.poll(() => status(request, id), { timeout: 30_000 })
			.toBe('filed')
	})

	// @e2e bookkeeping-vat-btw-filing::only-a-draft-can-be-submitted
	test('a final return offers no Submit button and stays filed', async ({
		page,
		request,
	}) => {
		const id = await seed(request, 'final', { statusCode: 'filed' })
		await page.goto(`/index.php/apps/shillinq/vat-returns/${id}`)
		await expect(page.getByText(`E2E-LC-${STAMP}-final`).first()).toBeVisible({
			timeout: 30_000,
		})
		await openMenu(page)
		await expect(page.getByRole('menuitem').first()).toBeVisible()
		await expect(
			page.getByRole('menuitem', { name: /Finalize|Record confirmation/ }),
		).toHaveCount(0)
		await expect(page.getByRole('menuitem', { name: /Submit/ })).toHaveCount(0)
		expect(await status(request, id)).toBe('filed')
	})

	// @e2e bookkeeping-vat-btw-filing::a-kor-return-has-zero-totals
	test('a KOR return prepared for a period is listed with zero totals', async ({
		page,
		request,
	}) => {
		const res = await request.post('/index.php/apps/shillinq/api/vat-returns', {
			headers: HEADERS,
			data: {
				administrationId: 'ADM-001',
				period: 'quarter',
				periodYear: 2021,
				periodNumber: 1 + (STAMP % 4),
				regime: 'kor',
			},
		})
		expect(res.status(), await res.text()).toBeLessThan(300)
		const body = await res.json()
		const saved = body.data ?? body
		const id = String(saved.id ?? saved['@self']?.id)
		created.push(id)
		const number = saved.returnNumber
		expect(number).toBeTruthy()

		await page.goto('/index.php/apps/shillinq/vat-returns')
		const row = page
			.locator('tr[data-testid="cn-object-row"]')
			.filter({ hasText: number })
		await expect(row).toHaveCount(1, { timeout: 30_000 })
		const text = (await row.locator('td').allInnerTexts()).map((t) => t.trim())
		expect(text).toContain('kor')
		expect(
			text.filter((t) => /^(€\s?)?0([.,]00)?$/.test(t)).length,
		).toBeGreaterThanOrEqual(3)
	})

	// @e2e bookkeeping-vat-btw-filing::editing-a-submitted-return-needs-a-rebase
	test('a submitted return refuses an edit with 409 and Reopen makes it a draft again', async ({
		page,
		request,
	}) => {
		const id = await seed(request, 'rebase', {})
		const refused = await request.put(
			`/index.php/apps/shillinq/api/vat-returns/${id}`,
			{
				headers: HEADERS,
				data: { notes: 'changed' },
			},
		)
		expect(refused.status(), await refused.text()).toBe(409)
		expect(await refused.text()).toContain('Only draft returns can be edited')

		await page.goto(`/index.php/apps/shillinq/vat-returns/${id}`)
		await openMenu(page)
		await page.getByRole('menuitem', { name: /Reopen/ }).click()
		await expect
			.poll(() => status(request, id), { timeout: 30_000 })
			.toBe('draft')
		const res = await request.get(`${OBJECTS}/${id}`, { headers: HEADERS })
		expect((await res.json()).submissionDate ?? null).toBeNull()
	})
})
