/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The Generate invoice page without an hours source (invoice-from-time-and-expense
 * REQ-STEB-001).
 *
 * With no hours app connected on the instance, the "Hours to bill" list says
 * the hours are not available because the hours app is not connected; it does
 * not show an empty list or a total of zero.
 *
 * The CI stack has no hours source (humaniq is not installed), which is the
 * state the scenario names.
 *
 * Gate-19 @e2e traceability:
 *   @e2e invoice-from-time-and-expense::without-an-hours-source-the-page-says-so
 *
 * @spec openspec/specs/invoice-from-time-and-expense/spec.md
 */

import { expect, test } from '@playwright/test'

const PAGE = '/index.php/apps/shillinq/invoice/generate'
const OBJECTS = '/index.php/apps/openregister/api/objects/shillinq'
const HEADERS = { 'OCS-APIRequest': 'true' }
const RUN = Date.now()
const CUSTOMER = `E2E-NOHOURS-${RUN}`

let projectId = ''

// The hours source is only asked about a project of the chosen customer.
test.beforeAll(async ({ request }) => {
	const ctx = await request.get(
		'/index.php/apps/shillinq/api/administrations/context',
		{ headers: HEADERS },
	)
	const administrationId = String(
		((await ctx.json()) as { activeAdministrationId?: string })
			.activeAdministrationId ?? '',
	)
	expect(administrationId, 'CONTROL: an active administration').not.toBe('')
	const res = await request.post(`${OBJECTS}/engagement`, {
		headers: HEADERS,
		data: {
			administrationId,
			projectNumber: `PRJ-${RUN}`,
			name: `E2E no hours source ${RUN}`,
			customerId: CUSTOMER,
			state: 'active',
			totalContractValue: 1000,
			totalEstimatedCosts: 500,
			recognitionMethod: 'completed-contract',
			recognitionStage: 'execution',
			currency: 'EUR',
		},
	})
	expect(res.ok(), await res.text()).toBe(true)
	projectId = String(((await res.json()) as { id?: string }).id ?? '')
})

test.afterAll(async ({ request }) => {
	if (projectId) {
		await request
			.delete(`${OBJECTS}/engagement/${projectId}`, { headers: HEADERS })
			.catch(() => undefined)
	}
})

test.beforeEach(async ({ page }) => {
	await page.setViewportSize({ width: 1600, height: 1000 })
})

// @e2e invoice-from-time-and-expense::without-an-hours-source-the-page-says-so
test('the hours list says the hours app is not connected, not a total of zero', async ({
	page,
}) => {
	await page.goto(PAGE)
	await page.getByLabel('Customer', { exact: false }).first().fill(CUSTOMER)
	await page.getByLabel('Project (optional)').fill(projectId)
	await page.getByLabel('From').fill('2026-10-01')
	await page.getByLabel('To', { exact: true }).fill('2026-10-31')
	const hours = page.getByTestId('billable-hours')
	await expect(hours).toBeVisible({ timeout: 30_000 })
	await expect(hours).toContainText('Hours to bill')
	await expect(hours).toContainText(
		'Hours are not available: the hours app is not connected.',
	)
	await expect(hours).not.toContainText('Every approved hour')
	await expect(hours.getByRole('checkbox')).toHaveCount(0)
})
