/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Playwright e2e: the sidebar has a Barcodes entry (under Purchasing, where the menu layout puts Inventory) that opens the index
 * of all barcodes. The test creates its own barcode through the object API and
 * removes it again.
 *
 * @spec openspec/specs/inventory-barcode-sku/spec.md
 *
 * @e2e inventory-barcode-sku::manifest-includes-barcode-navigation
 */

import { expect, test } from '@playwright/test'

const OBJECTS = '/index.php/apps/openregister/api/objects/shillinq'
const HEADERS = { 'OCS-APIRequest': 'true' }

test.describe('barcode navigation', () => {
	let token = ''
	let barcodeId = ''
	const tag = Date.now().toString().slice(-9)
	const code = `87${tag}0`

	test.beforeEach(async ({ page }) => {
		const html = await (
			await page.request.get('/index.php/apps/shillinq/')
		).text()
		token = /data-requesttoken="([^"]+)"/.exec(html)?.[1] ?? ''
	})

	test.afterEach(async ({ page }) => {
		if (barcodeId !== '') {
			await page.request.delete(`${OBJECTS}/Barcode/${barcodeId}`, {
				headers: { ...HEADERS, requesttoken: token },
			})
			barcodeId = ''
		}
	})

	test('the Barcodes entry in the sidebar opens the list of all barcodes', async ({
		page,
	}) => {
		const res = await page.request.post(`${OBJECTS}/Barcode`, {
			headers: { ...HEADERS, requesttoken: token },
			data: {
				barcode: code,
				barcodeType: 'EAN',
				format: 'EAN-13',
				productId: `e2e-product-${tag}`,
				productSku: `E2E-BC-${tag}`,
				uomCode: 'EA',
				quantity: 1,
				isActive: true,
			},
		})
		expect(res.ok(), await res.text()).toBe(true)
		const body = await res.json()
		barcodeId = String(body.id ?? body['@self']?.id ?? '')

		await page.goto('/index.php/apps/shillinq/')
		await page.keyboard.press('Escape')
		// Inventory entries sit under the Purchasing module in the sidebar.
		const nav = page.getByRole('navigation', { name: 'Main navigation' })
		await nav.getByRole('link', { name: 'Purchasing', exact: true }).click()
		await nav.getByRole('link', { name: 'Barcodes', exact: true }).click()
		await expect(page).toHaveURL(/\/inventory\/barcodes$/)
		const row = page.locator('tr', { hasText: code }).first()
		await expect(row).toBeVisible({ timeout: 20_000 })
		await expect(row).toContainText(`E2E-BC-${tag}`)
		await expect(row).toContainText('EAN-13')
	})
})
