/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Playwright e2e: the inventory valuation pages and their lifecycle actions.
 *
 *   1. the Inventory Valuation index lists records with the default columns
 *      (REQ-INV-008);
 *   2. the detail page shows the record's fields and offers the lifecycle
 *      actions of REQ-INV-009 in its More menu;
 *   3. Adjust valuation moves an active record to adjusted and the audit
 *      trail records the change;
 *   4. Mark obsolete is refused while stock is on hand and the record stays
 *      active.
 *
 * Fixtures are written over the OpenRegister object API with the suite's
 * administrator, in the administration the user has active, and removed
 * afterwards. Every warehouse is named after the run's timestamp.
 *
 * @spec openspec/specs/inventory-valuation-fifo-avg/spec.md
 *
 * @e2e inventory-valuation-fifo-avg::index-page-lists-valuation-records
 * @e2e inventory-valuation-fifo-avg::detail-page-renders-a-valuation-record
 * @e2e inventory-valuation-fifo-avg::active-valuation-transitions-to-adjusted-on-manual-correction
 * @e2e inventory-valuation-fifo-avg::archiving-a-non-empty-valuation-is-blocked
 */

import type { APIRequestContext, Page } from '@playwright/test'

import { expect, request as playwrightRequest, test } from '@playwright/test'
import { resolveBaseURL } from './base-url.ts'

const APP = '/index.php/apps/shillinq'
const OBJECTS = '/index.php/apps/openregister/api/objects/shillinq'
const RUN = Date.now()

interface OrObject {
	id?: string
	status?: string
	valuationMethod?: string
	'@self'?: { id?: string }
}

test.describe('inventory valuation: pages and lifecycle', () => {
	test.describe.configure({ mode: 'serial' })

	let api: APIRequestContext
	let administrationId = ''
	let seq = 0
	const created: string[] = []

	function idOf(object: OrObject): string {
		return String(object.id ?? object['@self']?.id ?? '')
	}

	async function valuation(
		quantity: number,
		method = 'FIFO',
	): Promise<{ id: string; name: string }> {
		const name = `E2E-IV-${RUN}-${++seq}`
		const res = await api.post(`${OBJECTS}/InventoryValuation`, {
			data: {
				name,
				quantity,
				unitCost: 12.5,
				totalValue: quantity * 12.5,
				valuationMethod: method,
				date: '2026-09-20T00:00:00Z',
				warehouse: `WH-${RUN}`,
				status: 'active',
				administrationId,
			},
		})
		expect(res.status(), await res.text()).toBeLessThan(300)
		const id = idOf((await res.json()) as OrObject)
		created.push(id)
		return { id, name }
	}

	async function stored(id: string): Promise<OrObject> {
		const res = await api.get(`${OBJECTS}/InventoryValuation/${id}`)
		expect(res.ok(), `valuation ${id} is stored`).toBe(true)
		return (await res.json()) as OrObject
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
			await api.delete(`${OBJECTS}/InventoryValuation/${id}`)
		}
		await api.dispose()
	})

	/**
	 * Open a valuation's detail page and run one of its More actions.
	 *
	 * @param page   The page.
	 * @param id     The valuation id.
	 * @param action The menu item.
	 */
	async function pressAction(
		page: Page,
		id: string,
		action: RegExp,
	): Promise<void> {
		await page.goto(`${APP}/inventory/valuations/${id}`)
		await expect(page.locator('main')).toContainText('Valuation Method', {
			timeout: 30_000,
		})
		await page.getByRole('button', { name: 'More' }).click()
		const transition = page.waitForResponse(
			(r) =>
				r.request().method() === 'POST'
				&& r.url().includes(`/objects/${id}/transition`),
		)
		await page.getByRole('menuitem', { name: action }).click()
		await transition
	}

	// @e2e inventory-valuation-fifo-avg::index-page-lists-valuation-records
	test('the index lists a valuation with its quantity, cost, value, method and status', async ({
		page,
	}) => {
		const { name } = await valuation(8)
		await page.goto(`${APP}/inventory/valuation`)
		const header = page.locator('thead')
		await expect(header).toBeVisible({ timeout: 30_000 })
		const columns = (await header.innerText()).toLowerCase()
		for (const column of [
			'warehouse',
			'quantity',
			'unit cost',
			'total value',
			'method',
			'status',
		]) {
			expect(columns, `the index has a ${column} column`).toContain(column)
		}
		await page.getByPlaceholder('Search in this list').fill(name)
		const row = page.locator('tbody tr').filter({ hasText: `WH-${RUN}` })
		await expect(row).toHaveCount(1, { timeout: 30_000 })
		await expect(row).toContainText('8')
		await expect(row).toContainText('12.5')
		await expect(row).toContainText('100')
		await expect(row).toContainText('FIFO')
		await expect(row).toContainText('active')
	})

	// @e2e inventory-valuation-fifo-avg::detail-page-renders-a-valuation-record
	test('the detail page shows the record and its lifecycle actions', async ({
		page,
	}) => {
		const { id, name } = await valuation(8)
		await page.goto(`${APP}/inventory/valuations/${id}`)
		const main = page.locator('main')
		await expect(main).toContainText(name, { timeout: 30_000 })
		for (const label of [
			'Quantity',
			'Unit Cost',
			'Total Value',
			'Valuation Method',
			'Date',
			'Warehouse',
			'Status',
		]) {
			await expect(main, `the page shows ${label}`).toContainText(label)
		}
		await expect(main).toContainText(`WH-${RUN}`)
		await expect(main).toContainText('FIFO')
		await page.getByRole('button', { name: 'More' }).click()
		await expect(
			page.getByRole('menuitem', { name: /Adjust valuation/ }),
		).toBeVisible()
		await expect(
			page.getByRole('menuitem', { name: /Mark obsolete/ }),
		).toBeVisible()
	})

	// @e2e inventory-valuation-fifo-avg::active-valuation-transitions-to-adjusted-on-manual-correction
	test('Adjust valuation moves an active record to adjusted and the change is audited', async ({
		page,
	}) => {
		const { id } = await valuation(5)
		await pressAction(page, id, /Adjust valuation/)
		await expect(page.getByTestId('cn-lifecycle-actions-error')).toHaveCount(0)
		await page.reload()
		await expect(
			page
				.locator('main')
				.getByText(/^(active|adjusted|obsolete)$/)
				.first(),
		).toHaveText('adjusted', { timeout: 30_000 })
		expect((await stored(id)).status).toBe('adjusted')

		const audit = await api.get(
			`${OBJECTS}/InventoryValuation/${id}/audit-trails`,
		)
		expect(audit.ok(), 'the audit trail answers').toBe(true)
		const trail = (
			(await audit.json()) as { results: Array<Record<string, unknown>> }
		).results
		const change = trail.find((entry) =>
			JSON.stringify(entry.changed ?? '').includes('adjusted'),
		)
		expect(change, 'the audit trail records the move to adjusted').toBeTruthy()
		expect(change?.user).toBe(process.env.NC_ADMIN_USER ?? 'admin')
	})

	// @e2e inventory-valuation-fifo-avg::archiving-a-non-empty-valuation-is-blocked
	test('Mark obsolete is refused while stock is on hand', async ({ page }) => {
		const { id } = await valuation(200)
		await pressAction(page, id, /Mark obsolete/)
		await expect(page.getByTestId('cn-lifecycle-actions-error')).toBeVisible({
			timeout: 30_000,
		})
		await page.reload()
		await expect(
			page
				.locator('main')
				.getByText(/^(active|adjusted|obsolete)$/)
				.first(),
		).toHaveText('active', { timeout: 30_000 })
		expect((await stored(id)).status).toBe('active')
	})
})
