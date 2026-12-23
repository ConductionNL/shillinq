/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Playwright e2e: the BTW returns index (REQ-BTW manifest pages).
 *
 * "Prepare return" (the index's Actions menu) saves a draft return for a
 * quarter; the index then lists it with its period, its balance and its
 * status. The spec's columns `periodEnd`, `state` and
 * `teBetalenOfTeruggave` are shown under the labels Year / # (the period),
 * Balance and Status.
 *
 * The server prepares past periods only (2020 onwards), so the quarter is one
 * of 2020 to 2024 picked from the run's timestamp. A return with that number
 * left behind by an earlier run is removed first, and the one this spec
 * prepares is deleted again afterwards.
 *
 * @spec openspec/specs/bookkeeping-vat-btw-filing/spec.md
 *
 * @e2e bookkeeping-vat-btw-filing::the-btw-index-lists-returns
 * @e2e bookkeeping-vat-btw-filing::a-q1-return-is-registered-as-a-draft
 */

import { expect, test } from '@playwright/test'

const PAGE = '/index.php/apps/shillinq/vat-returns'
const OBJECTS = '/index.php/apps/openregister/api/objects/shillinq/BtwAangifte'
const STAMP = Date.now()
const YEAR = 2020 + (Math.floor(STAMP / 1000) % 5)
const QUARTER = 1 + (Math.floor(STAMP / 7) % 4)
const RETURN_NUMBER = `NL-${YEAR}-Q${QUARTER}`

test.describe('the BTW returns index', () => {
	let createdId: string | null = null

	test.beforeAll(async ({ request }) => {
		const found = await request.get(
			`${OBJECTS}?returnNumber=${RETURN_NUMBER}&_limit=50`,
			{ headers: { 'OCS-APIRequest': 'true' } },
		)
		const body = await found.json().catch(() => ({ results: [] }))
		for (const row of body.results ?? []) {
			const id = row.id ?? row['@self']?.id
			if (id && row.returnNumber === RETURN_NUMBER) {
				await request.delete(`${OBJECTS}/${id}`, {
					headers: { 'OCS-APIRequest': 'true' },
				})
			}
		}
	})

	test.afterAll(async ({ request }) => {
		if (createdId !== null) {
			await request.delete(`${OBJECTS}/${createdId}`, {
				headers: { 'OCS-APIRequest': 'true' },
			})
		}
	})

	// @e2e bookkeeping-vat-btw-filing::the-btw-index-lists-returns
	// @e2e bookkeeping-vat-btw-filing::a-q1-return-is-registered-as-a-draft
	test('a prepared return is listed with its period, balance and status', async ({
		page,
	}) => {
		await page.goto(PAGE)
		// A list with no returns shows the empty state instead of column headers.
		await expect(
			page.getByRole('button', { name: /^Actions$/ }).first(),
		).toBeVisible({ timeout: 30_000 })
		await expect(
			page
				.locator('tr[data-testid="cn-object-row"]')
				.filter({ hasText: RETURN_NUMBER }),
		).toHaveCount(0)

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
		await numbers.nth(0).fill(String(YEAR))
		await numbers.nth(1).fill(String(QUARTER))

		const prepared = page.waitForResponse(
			(r) =>
				r.url().includes('/api/vat-returns')
				&& r.request().method() === 'POST',
		)
		await dialog.getByRole('button', { name: /^Prepare$/ }).click()
		const response = await prepared
		expect(response.status(), await response.text()).toBeLessThan(300)
		const body = await response.json()
		const saved = body.data ?? body
		createdId =
			String(saved.id ?? saved['@self']?.id ?? saved.uuid ?? '') || null
		await expect(dialog).toContainText(`Draft return ${RETURN_NUMBER}`)
		await dialog.getByTestId('cn-dialog-close').click()

		await page.reload()
		const row = page
			.locator('tr[data-testid="cn-object-row"]')
			.filter({ hasText: RETURN_NUMBER })
		await expect(row).toHaveCount(1, { timeout: 30_000 })
		for (const label of ['Return number', 'Year', 'Balance', 'Status']) {
			await expect(
				page
					.getByRole('columnheader', { name: new RegExp(`^\\s*${label}`) })
					.first(),
			).toBeVisible()
		}
		const cells = row.locator('td')
		const text = (await cells.allInnerTexts()).map((t) => t.trim())
		expect(text).toContain('quarter')
		expect(text).toContain(String(QUARTER))
		expect(
			text.some((t) => t.replace(/[.,\s]/g, '') === String(YEAR)),
			`year ${YEAR} in ${text}`,
		).toBe(true)
		expect(text).toContain('draft')
		// Balance, BTW collected and input tax of a period with no booked lines.
		expect(
			text.filter((t) => /^(€\s?)?0([.,]00)?$/.test(t)).length,
		).toBeGreaterThanOrEqual(3)

		// The row opens the return's own page.
		await row.locator('a[data-testid="cn-row-link"]').first().click()
		await expect(page).toHaveURL(/\/vat-returns\/[0-9a-f-]{36}/)
		await expect(page.getByText(RETURN_NUMBER).first()).toBeVisible()
	})
})
