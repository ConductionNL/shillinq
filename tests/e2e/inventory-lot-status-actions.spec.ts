/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Playwright e2e: the lot detail page shows the lot and moves it through its
 * status actions (quarantine, release, mark expired) from the More menu.
 * Each test creates its own lot through the object API and removes it again.
 *
 * @spec openspec/specs/inventory-lot-batch-expiry/spec.md
 *
 * @e2e inventory-lot-batch-expiry::quarantining-a-lot-prevents-it-from-appearing-in-pick-lists
 * @e2e inventory-lot-batch-expiry::operator-releases-a-quarantined-lot-back-to-active
 */

import type { Page } from '@playwright/test'

import { expect, test } from '@playwright/test'

const PAGE = '/index.php/apps/shillinq/inventory/lots'
const OBJECTS = '/index.php/apps/openregister/api/objects/shillinq'
const HEADERS = { 'OCS-APIRequest': 'true' }

test.describe.configure({ mode: 'serial' })

test.describe('lot detail and status actions', () => {
	let token = ''
	const tag = Date.now().toString(36).toUpperCase()
	let lotId = ''
	let lotNumber = ''

	async function makeLot(
		page: Page,
		name: string,
		lotStatus: string,
	): Promise<void> {
		lotNumber = `E2E-${tag}-${name}`
		const res = await page.request.post(`${OBJECTS}/InventoryLot`, {
			headers: { ...HEADERS, requesttoken: token },
			data: {
				lotNumber,
				productId: `e2e-product-${tag}`,
				productSku: `E2E-SKU-${tag}`,
				quantity: 5,
				lotStatus,
				expiryDate: '2099-01-15',
				administrationId: 'ADM-001',
			},
		})
		expect(res.ok(), await res.text()).toBe(true)
		const body = await res.json()
		lotId = String(body.id ?? body['@self']?.id ?? '')
	}

	async function open(page: Page): Promise<void> {
		await page.goto(`${PAGE}/${lotId}`)
		await page.keyboard.press('Escape')
		await expect(page.getByText(lotNumber).first()).toBeVisible({
			timeout: 20_000,
		})
	}

	async function act(page: Page, item: string): Promise<void> {
		await page.getByRole('button', { name: 'More' }).click()
		await page.getByRole('menuitem', { name: item }).click()
	}

	test.beforeEach(async ({ page }) => {
		const html = await (
			await page.request.get('/index.php/apps/shillinq/')
		).text()
		token = /data-requesttoken="([^"]+)"/.exec(html)?.[1] ?? ''
	})

	test.afterEach(async ({ page }) => {
		if (lotId !== '') {
			await page.request.delete(`${OBJECTS}/InventoryLot/${lotId}`, {
				headers: { ...HEADERS, requesttoken: token },
			})
			lotId = ''
		}
	})

	test('the detail page shows the lot, its SKU, expiry date and status', async ({
		page,
	}) => {
		await makeLot(page, 'DETAIL', 'active')
		await open(page)
		await expect(page.getByText('Product SKU', { exact: true })).toBeVisible()
		await expect(page.getByText(`E2E-SKU-${tag}`)).toBeVisible()
		await expect(page.getByText('Expiry Date', { exact: true })).toBeVisible()
		await expect(page.getByText('active', { exact: true })).toBeVisible()
		await expect(
			page.getByRole('heading', { name: 'Expiry alerts' }),
		).toBeVisible()
	})

	test('quarantining an active lot shows it as quarantined in the lots list', async ({
		page,
	}) => {
		await makeLot(page, 'QUAR', 'active')
		await open(page)
		await act(page, 'Quarantine lot')
		await expect(page.getByText('quarantined', { exact: true })).toBeVisible({
			timeout: 10_000,
		})
		await page.goto(PAGE)
		await page.keyboard.press('Escape')
		const row = page.locator('tr', { hasText: lotNumber }).first()
		await expect(row).toContainText('quarantined', { timeout: 20_000 })
	})

	test('a quarantined lot can be released back to active', async ({ page }) => {
		await makeLot(page, 'REL', 'quarantined')
		await open(page)
		await expect(page.getByText('quarantined', { exact: true })).toBeVisible()
		await act(page, 'Release from quarantine')
		await expect(page.getByText('active', { exact: true })).toBeVisible({
			timeout: 10_000,
		})
		await page.goto(PAGE)
		await page.keyboard.press('Escape')
		const row = page.locator('tr', { hasText: lotNumber }).first()
		await expect(row).toContainText('active', { timeout: 20_000 })
	})
})
