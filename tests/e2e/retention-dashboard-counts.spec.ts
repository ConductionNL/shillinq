/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The Retention dashboard counts what needs attention, in the browser
 * (bookkeeping-archiefwet-retention REQ-RET-017).
 *
 * The dashboard counts every document retention of the register, so each test
 * reads the tile before it creates its records and asserts the difference.
 *
 * Gate-19 @e2e traceability:
 *   @e2e bookkeeping-archiefwet-retention::an-overdue-review-is-counted-and-listed
 *   @e2e bookkeeping-archiefwet-retention::retention-ending-soon-is-counted-per-window
 *
 * @spec openspec/specs/bookkeeping-archiefwet-retention/spec.md
 */

import type { APIRequestContext, Page } from '@playwright/test'

import { expect, request as pwRequest, test } from '@playwright/test'
import { OrFixtures, UNIQUE_PREFIX } from './workflows/_fixtures.ts'

const DASHBOARD = '/apps/shillinq/reporting/retention-dashboard'

let api: APIRequestContext | undefined
let fx: OrFixtures
let administrationId = ''
let policyId = ''

/**
 * A date relative to today, as the YYYY-MM-DD the register stores.
 *
 * @param days Days from today (negative for the past).
 * @return The date.
 */
function inDays(days: number): string {
	const date = new Date()
	date.setUTCDate(date.getUTCDate() + days)
	return date.toISOString().slice(0, 10)
}

/**
 * Open the dashboard and read the number on a tile.
 *
 * @param page The page.
 * @param label The tile title.
 * @return The number shown.
 */
async function tile(page: Page, label: string): Promise<number> {
	await page.goto(DASHBOARD, { waitUntil: 'domcontentloaded' })
	const main = page.locator('#app-content-vue, #app-content').first()
	await expect(main).toContainText('Disposed documents', { timeout: 30_000 })
	// The tile title is followed by its number; the same title heads the list below.
	await expect
		.poll(
			async () =>
				new RegExp(`${label}\\s+\\d+\\s`).test(await main.innerText()),
			{
				timeout: 30_000,
			},
		)
		.toBe(true)
	const match = new RegExp(`${label}\\s+(\\d+)\\s`).exec(await main.innerText())
	return Number(match?.[1])
}

/**
 * Create a document retention on a fresh document.
 *
 * @param name Suffix of the document id.
 * @param data The fields the scenario names.
 * @return The document id.
 */
async function retention(
	name: string,
	data: Record<string, unknown>,
): Promise<string> {
	const documentId = `${UNIQUE_PREFIX}-${name}`
	await fx.create('DocumentRetention', {
		documentId,
		policyId,
		administrationId,
		...data,
	})
	return documentId
}

test.beforeAll(async ({ baseURL }) => {
	api = await pwRequest.newContext({
		baseURL,
		storageState: 'tests/e2e/.auth/admin.json',
	})
	fx = new OrFixtures(api)
	const context = await api.get(
		'/index.php/apps/shillinq/api/administrations/context',
		{
			headers: { 'OCS-APIRequest': 'true' },
		},
	)
	expect(
		context.ok(),
		`administration context: HTTP ${context.status()}`,
	).toBeTruthy()
	administrationId = String((await context.json())?.activeAdministrationId ?? '')
	expect(administrationId, 'an active administration exists').not.toEqual('')
	policyId = (
		await fx.create('RetentionPolicy', {
			name: `${UNIQUE_PREFIX} Dashboard policy`,
			documentType: 'invoice',
			retentionYears: 7,
			administrationId,
		})
	).id
})

test.afterAll(async () => {
	await fx?.cleanup().catch(() => {})
	await api?.dispose()
})

test.beforeEach(async ({ page }) => {
	await page.setViewportSize({ width: 1600, height: 1400 })
})

test('an-overdue-review-is-counted-and-listed', async ({ page }) => {
	// @e2e bookkeeping-archiefwet-retention::an-overdue-review-is-counted-and-listed
	const before = await tile(page, 'Overdue reviews')
	const overdue = await retention('overdue', {
		status: 'active',
		reviewDueDate: inDays(-1),
		retentionEndDate: inDays(2000),
	})
	const later = await retention('review-later', {
		status: 'active',
		reviewDueDate: inDays(30),
		retentionEndDate: inDays(2000),
	})

	expect(await tile(page, 'Overdue reviews')).toBe(before + 1)
	const main = page.locator('#app-content-vue, #app-content').first()
	await expect(main.getByText(overdue)).toBeVisible()
	await expect(main.getByText(later)).toHaveCount(0)
})

test('retention-ending-soon-is-counted-per-window', async ({ page }) => {
	// @e2e bookkeeping-archiefwet-retention::retention-ending-soon-is-counted-per-window
	// A new record can only start "active" (retained needs a review first); the tiles count both.
	const before30 = await tile(page, 'Pending disposal \\(30 days\\)')
	const before90 = await tile(page, 'Pending disposal \\(90 days\\)')
	await retention('ends-20', {
		status: 'active',
		retentionEndDate: inDays(20),
		reviewDueDate: inDays(400),
	})
	await retention('ends-60', {
		status: 'active',
		retentionEndDate: inDays(60),
		reviewDueDate: inDays(400),
	})

	expect(await tile(page, 'Pending disposal \\(30 days\\)')).toBe(before30 + 1)
	expect(await tile(page, 'Pending disposal \\(90 days\\)')).toBe(before90 + 2)
})
