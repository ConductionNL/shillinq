/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Retention policy and retention schedule pages (bookkeeping-archiefwet-
 * retention, REQ-RET-016). Seeds one policy, one document retention under it
 * and one schedule through the objects API, opens each from its index the way
 * an officer would, and removes the fixtures in afterAll.
 *
 * Gate-19 @e2e traceability:
 *   @e2e bookkeeping-archiefwet-retention::a-policys-page-shows-the-document-retentions-under-it
 *   @e2e bookkeeping-archiefwet-retention::a-retention-schedule-shows-its-dates
 *
 * @spec openspec/specs/bookkeeping-archiefwet-retention/spec.md
 */

import type { APIRequestContext, Page } from '@playwright/test'

import { expect, request as pwRequest, test } from '@playwright/test'
import { OrFixtures, UNIQUE_PREFIX } from './workflows/_fixtures.ts'

const APP = '/apps/shillinq'
const POLICY = {
	name: `${UNIQUE_PREFIX} Financial records, 7 years`,
	documentType: 'invoice',
	retentionYears: 7,
}
const DOCUMENT_ID = `${UNIQUE_PREFIX}-doc`

let api: APIRequestContext | undefined
let fx: OrFixtures | undefined
let policyId = ''

test.beforeAll(async ({ baseURL }) => {
	api = await pwRequest.newContext({
		baseURL,
		storageState: 'tests/e2e/.auth/admin.json',
	})
	fx = new OrFixtures(api)
	const context = await api.get(`/index.php${APP}/api/administrations/context`, {
		headers: { 'OCS-APIRequest': 'true' },
	})
	expect(
		context.ok(),
		`administration context: HTTP ${context.status()}`,
	).toBeTruthy()
	const administrationId = String(
		(await context.json())?.activeAdministrationId ?? '',
	)
	expect(
		administrationId,
		'an active administration exists (ci-seed.sh creates one)',
	).not.toEqual('')
	// The indexes show the active administration's records only.
	policyId = (await fx.create('RetentionPolicy', { ...POLICY, administrationId }))
		.id
	await fx.create('DocumentRetention', {
		documentId: DOCUMENT_ID,
		policyId,
		status: 'active',
		administrationId,
		reviewDueDate: '2028-12-16',
		retentionEndDate: '2029-01-15',
	})
	await fx.create('RetentionSchedule', {
		documentId: DOCUMENT_ID,
		policyId,
		startDate: '2024-01-15',
		retentionYears: 5,
		administrationId,
		retentionEndDate: '2029-01-15',
		reviewDueDate: '2028-12-16',
	})
})

test.afterAll(async () => {
	await fx?.cleanup().catch(() => {})
	await api?.dispose()
})

async function openFromIndex(
	page: Page,
	route: string,
	rowText: string,
): Promise<void> {
	await page.setViewportSize({ width: 1600, height: 1200 })
	await page.goto(`${APP}${route}`, { waitUntil: 'domcontentloaded' })
	const row = page.locator('tr', { hasText: rowText }).first()
	await expect(row).toBeVisible({ timeout: 30_000 })
	await row.click()
	await expect(page).toHaveURL(new RegExp(`${route}/[0-9a-f-]{36}`))
}

test('a-policys-page-shows-the-document-retentions-under-it', async ({ page }) => {
	// @e2e bookkeeping-archiefwet-retention::a-policys-page-shows-the-document-retentions-under-it
	await openFromIndex(page, '/reporting/retention-policies', POLICY.name)
	await expect(page).toHaveURL(new RegExp(policyId))

	const main = page.locator('#app-content-vue, #app-content').first()
	await expect(main.getByText(POLICY.name).first()).toBeVisible({
		timeout: 20_000,
	})
	await expect
		.poll(async () => main.innerText(), { timeout: 20_000 })
		.toMatch(/Document type\s*invoice/)
	expect(await main.innerText()).toMatch(/Retention period \(years\)\s*7\b/)
	// The related collection lists the document retention that points at this policy.
	await expect(main.locator('tr', { hasText: DOCUMENT_ID }).first()).toBeVisible({
		timeout: 20_000,
	})
})

test('a-retention-schedule-shows-its-dates', async ({ page }) => {
	// @e2e bookkeeping-archiefwet-retention::a-retention-schedule-shows-its-dates
	await openFromIndex(page, '/reporting/retention-schedules', DOCUMENT_ID)

	const main = page.locator('#app-content-vue, #app-content').first()
	await expect(main.getByText(DOCUMENT_ID).first()).toBeVisible({
		timeout: 20_000,
	})
	await expect
		.poll(async () => main.innerText(), { timeout: 20_000 })
		.toMatch(/Retention ends\s*\S*.*2029/)
	const text = await main.innerText()
	expect(text).toMatch(/Retention policy\s*\S/)
	expect(text).toMatch(/Retention starts\s*\S*.*2024/)
	expect(text).toMatch(/Retention period \(years\)\s*5\b/)
	expect(text).toMatch(/Review due\s*\S*.*2028/)
})
