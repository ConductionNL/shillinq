/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Playwright e2e: the Lots & Batches page lists lots first-expiry-first-out.
 * Each test creates its own lots through the object API with a unique lot
 * number prefix, reads the page and removes the lots again.
 *
 * @spec openspec/specs/inventory-lot-batch-expiry/spec.md
 *
 * @e2e inventory-lot-batch-expiry::three-lots-with-different-expiry-dates-are-returned-in-fefo-order
 * @e2e inventory-lot-batch-expiry::lots-without-expiry-date-sort-last
 * @e2e inventory-lot-batch-expiry::the-index-page-lists-lots-in-fefo-order
 */

import type { APIRequestContext, Page } from '@playwright/test'

import { expect, test } from '@playwright/test'

const PAGE = '/index.php/apps/shillinq/inventory/lots'
const OBJECTS = '/index.php/apps/openregister/api/objects/shillinq'
const HEADERS = { 'OCS-APIRequest': 'true' }

test.describe.configure({ mode: 'serial' })

test.describe('lots page order', () => {
	let token = ''
	const tag = Date.now().toString(36).toUpperCase()
	const ids: string[] = []

	async function lot(
		request: APIRequestContext,
		name: string,
		expiryDate: string | null,
	): Promise<void> {
		const data: Record<string, unknown> = {
			lotNumber: `E2E-${tag}-${name}`,
			productId: `e2e-product-${tag}`,
			productSku: `E2E-SKU-${tag}`,
			quantity: 10,
			lotStatus: 'active',
			administrationId: 'ADM-001',
		}
		if (expiryDate !== null) {
			data.expiryDate = expiryDate
		}
		const res = await request.post(`${OBJECTS}/InventoryLot`, {
			headers: { ...HEADERS, requesttoken: token },
			data,
		})
		expect(res.ok(), await res.text()).toBe(true)
		const body = await res.json()
		ids.push(String(body.id ?? body['@self']?.id ?? ''))
	}

	/** Lot numbers of this run, in the order the page shows them. */
	async function shown(page: Page): Promise<string[]> {
		await page.goto(PAGE)
		await page.keyboard.press('Escape')
		await expect(page.getByText(`E2E-${tag}-B`).first()).toBeVisible({
			timeout: 20_000,
		})
		const text = await page.locator('table').first().innerText()
		return [...text.matchAll(new RegExp(`E2E-${tag}-[A-Z]`, 'g'))].map((m) =>
			m[0].slice(-1),
		)
	}

	test.beforeAll(async ({ request }) => {
		const html = await (await request.get('/index.php/apps/shillinq/')).text()
		token = /data-requesttoken="([^"]+)"/.exec(html)?.[1] ?? ''
		// Created out of order so the sort cannot be creation order.
		await lot(request, 'B', '2027-01-15')
		await lot(request, 'D', null)
		await lot(request, 'C', '2027-09-01')
		await lot(request, 'A', '2026-06-15')
	})

	test.afterAll(async ({ request }) => {
		for (const id of ids) {
			await request.delete(`${OBJECTS}/InventoryLot/${id}`, {
				headers: { ...HEADERS, requesttoken: token },
			})
		}
	})

	test('the page shows dated lots by expiry date, earliest first', async ({
		page,
	}) => {
		const order = await shown(page)
		expect(order.filter((letter) => letter !== 'D')).toEqual(['A', 'B', 'C'])
	})

	test('a lot without an expiry date comes after every dated lot', async ({
		page,
	}) => {
		const order = await shown(page)
		expect(order).toEqual(['A', 'B', 'C', 'D'])
	})

	test('the page shows the lot number, SKU, expiry date, quantity and status columns', async ({
		page,
	}) => {
		await shown(page)
		const headers = (
			await page.locator('table').first().locator('th').allInnerTexts()
		).map((h) => h.trim())
		expect(headers).toEqual(
			expect.arrayContaining([
				'Lot Number',
				'Product SKU',
				'Expiry Date',
				'Quantity',
				'Status',
			]),
		)
		const row = page.locator('tr', { hasText: `E2E-${tag}-A` }).first()
		await expect(row).toContainText(/Jun 15/)
		await expect(row).toContainText('10')
		await expect(row).toContainText('active')
	})
})
