/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Playwright e2e: the Receipts page lists receipts and filters them by
 * category (expense-capture-core).
 *
 * Two receipts with run-unique categories are seeded through the register API;
 * the page shows each with its date, vendor, category and amount in EUR, a
 * Category filter ("Contains") narrows the list to one of them, and the Date
 * column offers a filter too. Both receipts are deleted afterwards.
 *
 * The list has no status column (the Receipt schema carries no status); that
 * part of the scenario is not claimed here.
 *
 * @spec openspec/specs/expense-capture-core/spec.md
 *
 * @e2e expense-capture-core::receipts-page-lists-and-filters-by-category
 */

import { expect, test } from '@playwright/test'

const PAGE = '/index.php/apps/shillinq/inkoop/receipts'
const OBJECTS = '/index.php/apps/openregister/api/objects/shillinq/Receipt'
const HEADERS = { 'OCS-APIRequest': 'true' }
const STAMP = Date.now()
const TRAVEL = `travel-${STAMP}`
const MEALS = `meals-${STAMP}`

test.describe('the Receipts page', () => {
	const ids: string[] = []

	test.beforeAll(async ({ request }) => {
		for (const [category, vendor, amount] of [
			[TRAVEL, `NS Reizigers ${STAMP}`, 23.4],
			[MEALS, `Broodje Bert ${STAMP}`, 8.75],
		] as const) {
			const res = await request.post(OBJECTS, {
				headers: HEADERS,
				data: {
					receiptNumber: `RC-E2E-${category}`,
					photoUri: 'https://example.org/receipt.jpg',
					amount,
					currency: 'EUR',
					amountInBaseCurrency: amount,
					receiptDate: '2026-03-02',
					category,
					vendorName: vendor,
					administrationId: 'ADM-001',
				},
			})
			expect(res.status(), await res.text()).toBeLessThan(300)
			const body = await res.json()
			ids.push(String(body.id ?? body['@self']?.id))
		}
	})

	test.afterAll(async ({ request }) => {
		for (const id of ids) {
			await request.delete(`${OBJECTS}/${id}`, { headers: HEADERS })
		}
	})

	// @e2e expense-capture-core::receipts-page-lists-and-filters-by-category
	test('lists receipts with date, vendor, category and amount, and filters by category', async ({
		page,
	}) => {
		await page.goto(PAGE)
		for (const label of ['Date', 'Vendor', 'Category', 'Amount (EUR)']) {
			await expect(
				page
					.getByRole('columnheader', {
						name: new RegExp(`^\\s*${label.replace(/[()]/g, '\\$&')}`),
					})
					.first(),
			).toBeVisible({ timeout: 30_000 })
		}
		const rows = page.locator('tr[data-testid="cn-object-row"]')
		const travel = rows.filter({ hasText: TRAVEL })
		const meals = rows.filter({ hasText: MEALS })
		await expect(travel).toHaveCount(1, { timeout: 30_000 })
		await expect(meals).toHaveCount(1)
		await expect(travel).toContainText(`NS Reizigers ${STAMP}`)
		await expect(travel).toContainText('Mar 2')
		await expect(travel).toContainText('23.4')
		await expect(meals).toContainText('8.75')

		// Filter on Category.
		await page.getByRole('button', { name: 'Filter by Category' }).click()
		const popover = page
			.getByRole('dialog')
			.filter({ hasText: 'Filter Category' })
		await expect(popover).toBeVisible()
		await popover.getByRole('textbox').first().fill(TRAVEL)
		await popover.getByRole('button', { name: /^Apply$/ }).click()

		await expect(travel).toHaveCount(1, { timeout: 20_000 })
		await expect(meals).toHaveCount(0)
		for (const text of await rows.allInnerTexts()) {
			expect(text).toContain(TRAVEL)
		}

		// The date column can be filtered too.
		await expect(
			page.getByRole('button', { name: 'Filter by Date' }),
		).toBeVisible()
	})
})
