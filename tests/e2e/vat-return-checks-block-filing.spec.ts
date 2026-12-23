/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Playwright e2e: a controller sees why a return cannot be filed yet. A
 * posted line carrying input VAT without a return box is booked in Q1 2026
 * (one posted transaction, removed again afterwards), the quarter is
 * prepared, and the Checks tab of the return shows "Every VAT line has a
 * box" as Failed, naming the transaction. Pressing Submit is refused with
 * that check's name.
 *
 * @spec openspec/specs/bookkeeping-vat-btw-filing/spec.md
 *
 * @e2e bookkeeping-vat-btw-filing::a-controller-sees-why-the-return-cannot-be-filed-yet
 */

import { expect, test } from '@playwright/test'

const API = '/index.php/apps/shillinq/api'
const OBJECTS = '/index.php/apps/openregister/api/objects/shillinq'
const HEADERS = { 'OCS-APIRequest': 'true' }
const TAG = Date.now().toString(36)
const TRANSACTION = `E2E-NOBOX-${TAG}`

test.use({ viewport: { width: 1700, height: 1000 } })

test.describe('a return with a VAT line without a box', () => {
	const created: Array<{ schema: string; id: string }> = []
	let token = ''
	let returnId = ''

	test.beforeAll(async ({ request }) => {
		const html = await (await request.get('/index.php/apps/shillinq/')).text()
		token = html.match(/data-requesttoken="([^"]+)"/)?.[1] ?? ''
		const headers = { ...HEADERS, requesttoken: token }
		const context = await request.get(`${API}/administrations/context`, {
			headers,
		})
		const administrationId = String(
			((await context.json()) as { activeAdministrationId?: string })
				.activeAdministrationId ?? '',
		)
		expect(administrationId).not.toBe('')

		const write = async (schema: string, data: Record<string, unknown>) => {
			const res = await request.post(`${OBJECTS}/${schema}`, { headers, data })
			expect(res.ok(), await res.text()).toBe(true)
			const body = await res.json()
			const id = String(body.id ?? body['@self']?.id ?? '')
			created.push({ schema, id })
			return id
		}
		const transactionId = await write('GLTransaction', {
			administrationId,
			postingDate: '2026-02-12',
			state: 'posted',
			transactionNumber: TRANSACTION,
			periodId: `e2e-${TAG}`,
			description: 'purchase without a tariff',
		})
		await write('GLLine', {
			lineNumber: 1,
			transactionId,
			administrationId,
			accountNumber: '1230',
			side: 'debit',
			amount: 210,
			vatAmountKind: 'vat',
		})
		const prepared = await request.post(`${API}/vat-returns`, {
			headers,
			data: {
				administrationId,
				period: 'quarter',
				periodYear: 2026,
				periodNumber: 1,
				regime: 'standard',
			},
		})
		expect(prepared.status(), await prepared.text()).toBeLessThan(300)
		const body = await prepared.json()
		returnId = String((body.data ?? body).id ?? '')
	})

	test.afterAll(async ({ request }) => {
		const headers = { ...HEADERS, requesttoken: token }
		if (returnId !== '') {
			await request.delete(`${OBJECTS}/BtwAangifte/${returnId}`, { headers })
		}
		for (const { schema, id } of created.reverse()) {
			await request.delete(`${OBJECTS}/${schema}/${id}`, { headers })
		}
	})

	// @e2e bookkeeping-vat-btw-filing::a-controller-sees-why-the-return-cannot-be-filed-yet
	test('the failed check names the transaction and Submit is refused with its name', async ({
		page,
	}) => {
		await page.goto('/index.php/apps/shillinq/vat-returns')
		const row = page
			.locator('tr[data-testid="cn-object-row"]')
			.filter({ hasText: 'NL-2026-Q1' })
		await expect(row).toHaveCount(1, { timeout: 30_000 })
		await row.locator('a[data-testid="cn-row-link"]').first().click()
		await expect(page.getByTestId('cn-detail-page')).toBeVisible({
			timeout: 15_000,
		})

		await page.getByRole('button', { name: 'More' }).click()
		await page.getByRole('menuitem', { name: 'Open sidebar' }).click()
		const panel = page.getByTestId('vat-return-checks')
		await expect(panel).toBeVisible({ timeout: 30_000 })
		const check = panel
			.locator('[data-testid^="vat-return-check-"]')
			.filter({ hasText: 'Every VAT line has a box' })
		await expect(check).toContainText('Failed')
		await expect(check).toContainText(TRANSACTION)

		// Pressing Submit is refused, naming the check and the transaction.
		const refused = page.waitForResponse(
			(r) =>
				r.url().includes('/transition') && r.request().method() === 'POST',
		)
		await page
			.getByRole('button', { name: /^More$/ })
			.first()
			.click()
		await page
			.getByRole('menuitem', { name: /Submit/ })
			.first()
			.click()
		const response = await refused
		expect(response.status(), await response.text()).toBe(422)
		// The refusal names the check by what it states, and the transaction behind it.
		expect(await response.text()).toContain(
			`has a VAT return box: ${TRANSACTION}`,
		)
		await expect(
			page
				.getByText(/The return cannot be submitted until these checks pass/)
				.first(),
		).toBeVisible({ timeout: 10_000 })
	})
})
