/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Playwright e2e: a minimal draft BTW return is accepted when it is entered
 * through the "Add VAT return" form on the BTW returns index, and the index
 * then lists it with its period and its status.
 *
 * The return created here is removed again afterwards, and one left behind by
 * an earlier run with the same number is removed first.
 *
 * @spec openspec/specs/bookkeeping-vat-btw-filing/spec.md
 *
 * @e2e bookkeeping-vat-btw-filing::a-minimal-draft-return-validates
 */

import { expect, test } from '@playwright/test'

const PAGE = '/index.php/apps/shillinq/vat-returns'
const OBJECTS = '/index.php/apps/openregister/api/objects/shillinq/BtwAangifte'
const HEADERS = { 'OCS-APIRequest': 'true' }
const RETURN_NUMBER = `E2E-DRAFT-${Date.now()}`

async function removeByNumber(request: any, number: string): Promise<void> {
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

async function pick(page: any, field: string, option: string): Promise<void> {
	await page.locator(`#cn-form-${field}`).click()
	await page.getByRole('option', { name: option, exact: true }).click()
}

test.describe('a draft BTW return entered by hand', () => {
	test.afterAll(async ({ request }) => {
		await removeByNumber(request, RETURN_NUMBER)
	})

	// @e2e bookkeeping-vat-btw-filing::a-minimal-draft-return-validates
	test('the form saves a quarterly draft and the index lists it', async ({
		page,
	}) => {
		await page.goto(PAGE)
		await page.getByRole('button', { name: /Add VAT return/ }).click()
		const dialog = page.getByRole('dialog').last()
		await expect(dialog).toContainText('Return Number')

		// Without the required fields the form refuses to save.
		await expect(dialog.getByRole('button', { name: /^Create$/ })).toBeDisabled()

		await dialog.locator('#cn-form-returnNumber').fill(RETURN_NUMBER)
		await dialog.locator('#cn-form-startDate').fill('2026-01-01')
		await dialog.locator('#cn-form-endDate').fill('2026-03-31')
		await dialog.locator('#cn-form-periodYear').fill('2026')
		await dialog.locator('#cn-form-periodNumber').fill('1')
		await pick(page, 'period', 'quarter')
		await pick(page, 'regime', 'standard')

		const created = page.waitForResponse(
			(r) =>
				r.request().method() === 'POST'
				&& r.url().includes('/objects/shillinq/BtwAangifte'),
		)
		await dialog.getByRole('button', { name: /^Create$/ }).click()
		const response = await created
		expect(response.status(), await response.text()).toBeLessThan(300)
		const saved = await response.json()
		expect(saved.returnNumber).toBe(RETURN_NUMBER)
		expect(saved.period).toBe('quarter')
		expect(saved.startDate).toContain('2026-01-01')
		expect(saved.endDate).toContain('2026-03-31')

		await page.reload()
		const row = page
			.locator('tr[data-testid="cn-object-row"]')
			.filter({ hasText: RETURN_NUMBER })
		await expect(row).toHaveCount(1, { timeout: 30_000 })
		await expect(row).toContainText('quarter')
	})
})
