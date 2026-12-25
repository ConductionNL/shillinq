/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Playwright e2e: creating a reorder rule from the Reorder Rules index.
 *
 *   1. Add Inventory Reorder Rule, filled with a consistent set of levels,
 *      saves the rule and the index lists it;
 *   2. the same form with a reorder point below the minimum level is
 *      refused with the validation message and stores nothing (REQ-IRA-002).
 *
 * Rules are written by the form itself and removed afterwards. Every stock
 * id starts with E2E-IRA- and the run's timestamp.
 *
 * @spec openspec/specs/inventory-reorder-automation/spec.md
 *
 * @e2e inventory-reorder-automation::operator-can-create-new-reorder-rule-from-ui
 * @e2e inventory-reorder-automation::reorder-point-must-be-minimum-level
 */

import type { APIRequestContext, Page } from '@playwright/test'

import { expect, request as playwrightRequest, test } from '@playwright/test'
import { resolveBaseURL } from './base-url.ts'

const APP = '/index.php/apps/shillinq'
const OBJECTS = '/index.php/apps/openregister/api/objects/shillinq'
const RUN = Date.now()

/** The part of a reorder rule this spec reads. */
interface Rule {
	id?: string
	inventoryStockId?: string
	minimumLevel?: number
	maximumLevel?: number
	reorderPoint?: number
	reorderQuantity?: number
}

test.describe('reorder rules: the create form', () => {
	test.describe.configure({ mode: 'serial' })

	let api: APIRequestContext
	let administrationId = ''
	let seq = 0

	/**
	 * The rules stored for a stock id.
	 *
	 * @param stockId The inventory stock id.
	 * @return The rules.
	 */
	async function rulesFor(stockId: string): Promise<Rule[]> {
		const res = await api.get(
			`${OBJECTS}/InventoryReorderRule?inventoryStockId=${encodeURIComponent(stockId)}&_limit=20`,
		)
		expect(res.ok(), 'the rules answer').toBe(true)
		return ((await res.json()) as { results: Rule[] }).results
	}

	/**
	 * Open the create form and fill it.
	 *
	 * @param page    The page.
	 * @param stockId The inventory stock id.
	 * @param levels  The levels to enter.
	 */
	async function fillForm(
		page: Page,
		stockId: string,
		levels: { min: number; max: number; point: number; quantity: number },
	): Promise<void> {
		await page.goto(`${APP}/inventory/reorder-rules`)
		await expect(page.locator('thead')).toBeVisible({ timeout: 30_000 })
		await page
			.getByRole('button', { name: 'Add Inventory Reorder Rule' })
			.click()
		const dialog = page.getByRole('dialog')
		await expect(dialog).toBeVisible()
		await dialog.locator('#cn-form-administrationId').fill(administrationId)
		await dialog.locator('#cn-form-inventoryStockId').fill(stockId)
		await dialog.locator('#cn-form-minimumLevel').fill(String(levels.min))
		await dialog.locator('#cn-form-maximumLevel').fill(String(levels.max))
		await dialog.locator('#cn-form-reorderPoint').fill(String(levels.point))
		await dialog
			.locator('#cn-form-reorderQuantity')
			.fill(String(levels.quantity))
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
		const res = await api.get(
			`${OBJECTS}/InventoryReorderRule?_search=E2E-IRA-${RUN}&_limit=50`,
		)
		if (res.ok()) {
			for (const rule of ((await res.json()) as { results: Rule[] }).results) {
				if (String(rule.inventoryStockId).startsWith(`E2E-IRA-${RUN}`)) {
					await api.delete(`${OBJECTS}/InventoryReorderRule/${rule.id}`)
				}
			}
		}
		await api.dispose()
	})

	// @e2e inventory-reorder-automation::operator-can-create-new-reorder-rule-from-ui
	test('the form saves a rule with its levels and the index lists it', async ({
		page,
	}) => {
		const stockId = `E2E-IRA-${RUN}-${++seq}`
		await fillForm(page, stockId, { min: 10, max: 100, point: 25, quantity: 40 })
		const saved = page.waitForResponse(
			(r) =>
				r.request().method() === 'POST'
				&& r.url().includes('/InventoryReorderRule'),
		)
		await page
			.getByRole('dialog')
			.getByRole('button', { name: 'Create' })
			.click()
		expect((await saved).status()).toBeLessThan(300)

		const [rule] = await rulesFor(stockId)
		expect(rule, 'the rule is stored').toBeTruthy()
		expect(rule.minimumLevel).toBe(10)
		expect(rule.maximumLevel).toBe(100)
		expect(rule.reorderPoint).toBe(25)
		expect(rule.reorderQuantity).toBe(40)

		await page.goto(`${APP}/inventory/reorder-rules`)
		await page.getByPlaceholder('Search in this list').fill(stockId)
		const row = page.locator('tbody tr').filter({ hasText: stockId })
		await expect(row).toHaveCount(1, { timeout: 30_000 })
		await expect(row).toContainText('10')
		await expect(row).toContainText('100')
		await expect(row).toContainText('25')
	})

	// @e2e inventory-reorder-automation::reorder-point-must-be-minimum-level
	test('a reorder point below the minimum level is refused and nothing is stored', async ({
		page,
	}) => {
		const stockId = `E2E-IRA-${RUN}-${++seq}`
		await fillForm(page, stockId, { min: 10, max: 100, point: 5, quantity: 40 })
		const saved = page.waitForResponse(
			(r) =>
				r.request().method() === 'POST'
				&& r.url().includes('/InventoryReorderRule'),
		)
		await page
			.getByRole('dialog')
			.getByRole('button', { name: 'Create' })
			.click()
		expect((await saved).status()).toBe(422)
		await expect(page.getByRole('dialog')).toContainText(
			/reorderPoint must be greater than or equal to minimumLevel/i,
			{ timeout: 30_000 },
		)
		expect(await rulesFor(stockId)).toHaveLength(0)
	})
})
