/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Playwright e2e: a first-quarter BTW return is registered as a draft
 * (REQ-VAT-001).
 *
 * The bookkeeper chooses "Prepare return" on the BTW returns page for
 * quarter 1 of 2026. The dialog confirms the draft return and the return's own
 * page shows it as a quarter return of 2026, number 1, in status draft. A
 * return with that number left behind by an earlier run is removed first, and
 * the one this spec prepares is deleted again afterwards.
 *
 * @spec openspec/specs/bookkeeping-vat-btw-filing/spec.md
 *
 * @e2e bookkeeping-vat-btw-filing::a-q1-return-is-registered-as-a-draft
 */

import { expect, test } from '@playwright/test'

const PAGE = '/index.php/apps/shillinq/vat-returns'
const OBJECTS = '/index.php/apps/openregister/api/objects/shillinq/BtwAangifte'
const RETURN_NUMBER = 'NL-2026-Q1'
const HEADERS = { 'OCS-APIRequest': 'true' }

test.describe('a first-quarter BTW return', () => {
	let createdId: string | null = null

	test.beforeAll(async ({ request }) => {
		const found = await request.get(
			`${OBJECTS}?returnNumber=${RETURN_NUMBER}&_limit=50`,
			{ headers: HEADERS },
		)
		const body = await found.json().catch(() => ({ results: [] }))
		for (const row of body.results ?? []) {
			const id = row.id ?? row['@self']?.id
			if (id && row.returnNumber === RETURN_NUMBER) {
				await request.delete(`${OBJECTS}/${id}`, { headers: HEADERS })
			}
		}
	})

	test.afterAll(async ({ request }) => {
		if (createdId !== null) {
			await request.delete(`${OBJECTS}/${createdId}`, { headers: HEADERS })
		}
	})

	// @e2e bookkeeping-vat-btw-filing::a-q1-return-is-registered-as-a-draft
	test('is registered as a draft for quarter 1 of 2026', async ({ page }) => {
		await page.goto(PAGE)
		await page
			.getByRole('button', { name: /^Actions$/ })
			.first()
			.click()
		await page
			.getByRole('menuitem', { name: /Prepare return/ })
			.first()
			.click()
		const dialog = page
			.getByRole('dialog')
			.filter({ hasText: 'Prepare return' })
			.last()
		await expect(dialog).toBeVisible()
		const numbers = dialog.locator('input[type="number"]')
		await numbers.nth(0).fill('2026')
		await numbers.nth(1).fill('1')

		const prepared = page.waitForResponse(
			(r) =>
				r.url().includes('/api/vat-returns')
				&& r.request().method() === 'POST',
		)
		await dialog.getByRole('button', { name: /^Prepare$/ }).click()
		const response = await prepared
		expect(response.status(), await response.text()).toBeLessThan(300)
		const saved = (await response.json()).data ?? {}
		createdId =
			String(saved.id ?? saved['@self']?.id ?? saved.uuid ?? '') || null
		await expect(dialog).toContainText(`Draft return ${RETURN_NUMBER}`)
		await dialog.getByTestId('cn-dialog-close').click()

		await page.reload()
		const row = page
			.locator('tr[data-testid="cn-object-row"]')
			.filter({ hasText: RETURN_NUMBER })
		await expect(row).toHaveCount(1, { timeout: 30_000 })
		await row.locator('a[data-testid="cn-row-link"]').first().click()
		await expect(page).toHaveURL(/\/vat-returns\/[0-9a-f-]{36}/)

		await expect(page.getByText(RETURN_NUMBER).first()).toBeVisible()
		await expect(page.getByText('draft', { exact: true }).first()).toBeVisible()
		await expect(
			page.getByText('quarter', { exact: true }).first(),
		).toBeVisible()
		await expect(page.getByText('2026').first()).toBeVisible()
	})
})
