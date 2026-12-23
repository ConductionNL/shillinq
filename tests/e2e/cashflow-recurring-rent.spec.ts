/*!
 * SPDX-FileCopyrightText: 2026 Shillinq Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Cashflow 13wk, recurring costs: a monthly rent is registered through the
 * Recurring Costs page and then shows up in its list with the schedule that
 * was entered.
 *
 * @spec openspec/specs/bookkeeping-cashflow-13wk/spec.md#req-cf-005
 */

import type { Page } from '@playwright/test'

import { expect, test } from '@playwright/test'

const APP = '/apps/shillinq'

/** Pick an option of a select field in the open dialog by its visible text. */
async function pick(page: Page, field: string, option: string): Promise<void> {
	const dialog = page.locator('[role=dialog]').first()
	await dialog.locator('#cn-form-' + field).click()
	await page.getByRole('option', { name: option, exact: true }).first().click()
}

test.describe('cashflow 13wk: recurring rent', () => {
	/**
	 * @e2e bookkeeping-cashflow-13wk::monthly-rent-recurring-every-1st-of-month
	 */
	test('a monthly rent on the 1st is registered and listed', async ({ page }) => {
		const label = 'Rent office ' + Date.now()

		await page.goto(APP + '/cashflow/recurring')
		await page
			.getByRole('button', { name: 'Add Cashflow Recurring Cost' })
			.click()

		const dialog = page.locator('[role=dialog]').first()
		await dialog.locator('#cn-form-label').fill(label)
		await dialog.locator('#cn-form-recurId').fill('REC-' + Date.now())
		await dialog.locator('#cn-form-enterpriseId').fill('ENT-001')
		await pick(page, 'category', 'RECURRING_RENT')
		await pick(page, 'direction', 'OUT')
		await pick(page, 'frequency', 'MONTHLY')
		await dialog.locator('#cn-form-dagFromMonth').fill('1')
		await dialog.locator('#cn-form-standardAmount').fill('1850')
		await dialog.locator('#cn-form-validFrom').fill('2026-01-01')
		await dialog.getByRole('button', { name: 'Create', exact: true }).click()

		await expect(dialog).toBeHidden({ timeout: 15_000 })
		const row = page.getByRole('row').filter({ hasText: label })
		await expect(row).toBeVisible({ timeout: 15_000 })
		await expect(row).toContainText('RECURRING_RENT')
		await expect(row).toContainText('MONTHLY')
	})
})
