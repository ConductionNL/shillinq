/*!
 * SPDX-FileCopyrightText: 2026 Shillinq Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Cashflow 13wk, recurring costs: a cost tagged to a contract cannot start
 * before that contract does.
 *
 * @spec openspec/specs/bookkeeping-cashflow-13wk/spec.md
 */

import type { APIRequestContext, Page } from '@playwright/test'

import { expect, test } from '@playwright/test'

const APP = '/apps/shillinq'
const OBJECTS = '/index.php/apps/openregister/api/objects'
const HEADERS = { 'OCS-APIRequest': 'true' }

/**
 * The administration the admin works in, from shillinq's settings.
 *
 * @param request The admin's request context.
 * @return The administration id, or '' when none is configured.
 */
async function administration(request: APIRequestContext): Promise<string> {
	const response = await request.get('/index.php/apps/shillinq/api/settings', {
		headers: HEADERS,
	})
	if (!response.ok()) {
		return ''
	}
	return String((await response.json()).administration_id ?? '')
}

/** Pick an option of a select field in the open dialog by its visible text. */
async function pick(page: Page, field: string, option: string): Promise<void> {
	const dialog = page.locator('[role=dialog]').first()
	await dialog.locator('#cn-form-' + field).click()
	await page.getByRole('option', { name: option, exact: true }).first().click()
}

test.describe('cashflow 13wk: recurring cost tagged to a contract', () => {
	/*
	 * NOT tagged @e2e and fixme: on a fresh stack (OpenRegister main 2.2.0-beta.3)
	 * the save succeeds, and so does validTo before validFrom through the API, so
	 * CashflowRecurringGuard::validateOnSave (x-openregister-lifecycle
	 * preconditions.save) is not run on create. Tag
	 * bookkeeping-cashflow-13wk::a-recurring-cost-tagged-to-a-contract-must-stay-within-that-contract-s-dates
	 * and drop the fixme once a bad save is refused.
	 */
	test.fixme('a cost starting before its contract does is refused and not listed', async ({
		page,
		request,
	}) => {
		const administrationId = await administration(request)
		test.skip(administrationId === '', 'no administration configured')

		const run = String(Date.now())
		const title = 'E2E contract ' + run
		const created = await request.post(`${OBJECTS}/shillinq/Contract`, {
			headers: HEADERS,
			data: {
				contractNumber: 'CTR-' + run,
				title,
				contractType: 'service',
				status: 'active',
				startDate: '2027-01-01',
				administrationId,
			},
		})
		expect(created.ok(), `create Contract: ${await created.text()}`).toBeTruthy()

		const label = 'Insurance ' + run
		await page.goto(APP + '/cashflow/recurring')
		await page
			.getByRole('button', { name: 'Add Cashflow Recurring Cost' })
			.click()

		const dialog = page.locator('[role=dialog]').first()
		await dialog.locator('#cn-form-label').fill(label)
		await dialog.locator('#cn-form-recurId').fill('REC-' + run)
		await dialog.locator('#cn-form-enterpriseId').fill('ENT-001')
		await pick(page, 'category', 'RECURRING_RENT')
		await pick(page, 'direction', 'OUT')
		await pick(page, 'frequency', 'MONTHLY')
		await dialog.locator('#cn-form-dagFromMonth').fill('1')
		await dialog.locator('#cn-form-standardAmount').fill('620')
		await dialog.locator('#cn-form-validFrom').fill('2026-06-01')
		await pick(page, 'contractReference', title)
		await dialog.getByRole('button', { name: 'Create', exact: true }).click()

		// The save is refused: the dialog stays open and no row appears.
		await page.waitForTimeout(3000)
		await expect(dialog).toBeVisible()
		await dialog
			.getByRole('button', { name: /cancel|close/i })
			.first()
			.click()
		await expect(page.getByRole('row').filter({ hasText: label })).toHaveCount(0)
	})
})
