/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Playwright e2e: the Stock Levels and Stock by Location pages
 * (inventory-stock-tracking).
 *
 *   1. the Stock Levels index lists stock records with the default columns;
 *   2. a record with 100 on hand, 25 reserved and 10 in transit reads as
 *      75 available on its detail page;
 *   3. the detail page shows every stock field and saves an edit;
 *   4. the same product in two warehouses is two rows on Stock by Location,
 *      not one summed row.
 *
 * Fixtures are written over the OpenRegister object API with the suite's
 * administrator, in the administration the user has active, and removed
 * afterwards. Every product SKU and warehouse is named after the run.
 *
 * @spec openspec/specs/inventory-stock-tracking/spec.md
 *
 * @e2e inventory-stock-tracking::the-stock-levels-index-page-lists-all-stock-records
 * @e2e inventory-stock-tracking::warehouse-operator-interprets-stock-at-a-glance
 * @e2e inventory-stock-tracking::the-detail-page-allows-editing-stock-quantities
 * @e2e inventory-stock-tracking::different-locations-have-independent-stock-for-the-same-product
 */

import type { APIRequestContext } from '@playwright/test'

import { expect, request as playwrightRequest, test } from '@playwright/test'
import { resolveBaseURL } from './base-url.ts'

const APP = '/index.php/apps/shillinq'
const OBJECTS = '/index.php/apps/openregister/api/objects/shillinq'
const RUN = Date.now().toString(36).toUpperCase()

interface OrObject {
	id?: string
	quantityOnHand?: number
	'@self'?: { id?: string }
}

test.use({ viewport: { width: 1700, height: 1000 } })

test.describe('inventory stock levels: pages', () => {
	test.describe.configure({ mode: 'serial' })

	let api: APIRequestContext
	let administrationId = ''
	const created: string[] = []

	function idOf(object: OrObject): string {
		return String(object.id ?? object['@self']?.id ?? '')
	}

	async function stock(
		sku: string,
		location: string,
		quantities: {
			onHand: number
			reserved?: number
			inTransit?: number
		},
	): Promise<string> {
		const res = await api.post(`${OBJECTS}/InventoryStock`, {
			data: {
				productId: sku,
				productSku: sku,
				locationCode: location,
				locationName: `Warehouse ${location}`,
				quantityOnHand: quantities.onHand,
				quantityReserved: quantities.reserved ?? 0,
				quantityInTransit: quantities.inTransit ?? 0,
				unitCost: 45,
				lastRestockDate: '2026-11-02T00:00:00Z',
				status: 'active',
				administrationId,
			},
		})
		expect(res.status(), await res.text()).toBeLessThan(300)
		const id = idOf((await res.json()) as OrObject)
		expect(id).not.toBe('')
		created.push(id)
		return id
	}

	test.beforeAll(async () => {
		api = await playwrightRequest.newContext({
			baseURL: resolveBaseURL(),
			httpCredentials: {
				username: process.env.NC_ADMIN_USER ?? 'admin',
				password: process.env.NC_ADMIN_PASS ?? 'admin',
				send: 'always',
			},
			extraHTTPHeaders: { 'OCS-APIRequest': 'true' },
		})
		const res = await api.get(`${APP}/api/administrations/context`)
		expect(res.ok(), 'the administration context answers').toBe(true)
		administrationId = String(
			((await res.json()) as { activeAdministrationId?: string })
				.activeAdministrationId ?? '',
		)
		expect(administrationId).not.toBe('')
	})

	test.afterAll(async () => {
		for (const id of created) {
			await api.delete(`${OBJECTS}/InventoryStock/${id}`)
		}
		await api.dispose()
	})

	// @e2e inventory-stock-tracking::the-stock-levels-index-page-lists-all-stock-records
	test('the Stock Levels index lists a record with product, location and quantities', async ({
		page,
	}) => {
		const sku = `E2E-IDX-${RUN}`
		await stock(sku, `AMS-${RUN}`, { onHand: 40, reserved: 15 })
		await page.goto(`${APP}/inventory/stock`)
		const header = page.locator('thead')
		await expect(header).toBeVisible({ timeout: 30_000 })
		const columns = (await header.innerText()).toLowerCase()
		for (const column of [
			'product',
			'location',
			'on-hand',
			'reserved',
			'available',
			'last restock',
		]) {
			expect(columns, `the index has a ${column} column`).toContain(column)
		}
		await page.getByPlaceholder('Search in this list').fill(sku)
		const row = page.locator('tbody tr').filter({ hasText: sku })
		await expect(row).toHaveCount(1, { timeout: 30_000 })
		await expect(row).toContainText(`Warehouse AMS-${RUN}`)
		const cells = (await row.locator('td').allInnerTexts()).map((t) => t.trim())
		expect(cells, 'on hand, reserved and available are shown').toEqual(
			expect.arrayContaining(['40', '15', '25']),
		)
	})

	// @e2e inventory-stock-tracking::warehouse-operator-interprets-stock-at-a-glance
	// @e2e inventory-stock-tracking::the-detail-page-allows-editing-stock-quantities
	test('the detail page reads 75 available for 100 on hand, 25 reserved, 10 in transit, and saves an edit', async ({
		page,
	}) => {
		const sku = `E2E-DTL-${RUN}`
		const id = await stock(sku, `RTM-${RUN}`, {
			onHand: 100,
			reserved: 25,
			inTransit: 10,
		})
		await page.goto(`${APP}/inventory/stock/${id}`)
		const main = page.locator('main')
		await expect(main).toContainText(sku, { timeout: 30_000 })
		for (const label of [
			'Product SKU',
			'Location Code',
			'Location Name',
			'Quantity On-hand',
			'Quantity Reserved',
			'Quantity In-Transit',
			'Quantity Available',
			'Unit Cost',
			'Last Restock Date',
			'Status',
			'Administration',
		]) {
			await expect(main, `the page shows ${label}`).toContainText(label)
		}
		// Each field's value is an inline-edit button named after its label.
		const field = (label: string) =>
			main.getByRole('button', { name: new RegExp(`Edit ${label}$`) })
		await expect(field('Quantity On-hand')).toHaveText('100')
		await expect(field('Quantity Reserved')).toHaveText('25')
		await expect(field('Quantity In-Transit')).toHaveText('10')
		await expect(field('Quantity Available')).toHaveText('75')

		// Edit: a physical count finds 90 on hand.
		await page
			.getByRole('button', { name: /^Edit$/ })
			.first()
			.click()
		const onHand = page.locator('#cn-form-quantityOnHand')
		await expect(onHand).toBeVisible({ timeout: 15_000 })
		await onHand.fill('90')
		const saved = page.waitForResponse(
			(r) =>
				r.url().includes(`/InventoryStock/${id}`)
				&& ['PUT', 'PATCH'].includes(r.request().method()),
		)
		await page.getByRole('button', { name: /^Save$/ }).click()
		const response = await saved
		expect(response.status(), await response.text()).toBeLessThan(300)
		const stored = (await (
			await api.get(`${OBJECTS}/InventoryStock/${id}`)
		).json()) as OrObject
		expect(Number(stored.quantityOnHand)).toBe(90)
		await page.reload()
		await expect(field('Quantity Available')).toHaveText('65', {
			timeout: 30_000,
		})
	})

	// @e2e inventory-stock-tracking::different-locations-have-independent-stock-for-the-same-product
	test('one product in two warehouses is two rows on Stock by Location', async ({
		page,
	}) => {
		const sku = `E2E-LOC-${RUN}`
		await stock(sku, `AMS-${RUN}`, { onHand: 12 })
		await stock(sku, `RTM-${RUN}`, { onHand: 7 })
		await page.goto(`${APP}/inventory/stock-by-location`)
		await expect(page.locator('thead')).toBeVisible({ timeout: 30_000 })
		await page.getByPlaceholder('Search in this list').fill(sku)
		const rows = page.locator('tbody tr').filter({ hasText: sku })
		await expect(rows).toHaveCount(2, { timeout: 30_000 })
		const amsterdam = rows.filter({ hasText: `Warehouse AMS-${RUN}` })
		const rotterdam = rows.filter({ hasText: `Warehouse RTM-${RUN}` })
		await expect(amsterdam).toHaveCount(1)
		await expect(rotterdam).toHaveCount(1)
		expect(
			(await amsterdam.locator('td').allInnerTexts()).map((t) => t.trim()),
		).toContain('12')
		expect(
			(await rotterdam.locator('td').allInnerTexts()).map((t) => t.trim()),
		).toContain('7')
		// Not aggregated: no row carries the sum.
		await expect(rows.filter({ hasText: /\b19\b/ })).toHaveCount(0)
	})
})
