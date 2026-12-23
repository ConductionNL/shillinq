/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Waterschappen BBV variant: a mapping that pushes one GL account past 100%
 * for a fiscal year is refused in the UI and nothing is stored.
 *
 * @spec openspec/specs/bookkeeping-waterschappen-bbv-variant/spec.md
 */

import type { Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import {
	activeAdministration,
	AUTH,
	remove,
	seedAccount,
	seedMapping,
	seedProgramme,
} from './fixtures/bbv-seed.ts'

const MAPPINGS = '/index.php/apps/openregister/api/objects/shillinq/BudgetBBVMapping'

/** Pick the account and programme in the form, then save a mapping of `pct` percent. */
async function saveThroughForm(
	page: Page,
	mapping: { account: string; code: string; pct: string; year: number },
): Promise<void> {
	const { account, code, pct, year } = mapping
	await page.goto('/apps/shillinq/budget-mappings/new')
	await expect(page.getByTestId('budget-bbv-mapping-detail')).toBeVisible({
		timeout: 15_000,
	})

	await page
		.getByTestId('bbv-gl-account-picker')
		.getByRole('combobox')
		.fill(account)
	await page
		.getByRole('option', { name: new RegExp(account) })
		.first()
		.click()
	await page.getByTestId('bbv-programme-picker').getByRole('combobox').fill(code)
	await page
		.getByRole('option', { name: new RegExp(code.replace('.', '\\.')) })
		.first()
		.click()

	await page.getByTestId('bbv-mapping-detail-allocation').fill(pct)
	await page.getByTestId('bbv-mapping-detail-effective-from').fill(`${year}-01-01`)
	await page.getByTestId('bbv-mapping-detail-save').click()
}

test.describe('BBV mapping over-allocation', () => {
	/**
	 * @e2e bookkeeping-waterschappen-bbv-variant::over-allocation
	 */
	test('a third mapping that takes an account past 100% is refused', async ({
		page,
	}) => {
		test.setTimeout(90_000)
		const stamp = String(Date.now()).slice(-6)
		const year = new Date().getFullYear()
		const administrationId = await activeAdministration(page.request)
		const account = '49' + stamp.slice(-4)
		const code = '9.' + stamp.slice(-4)

		const rows = [
			await seedAccount(page.request, administrationId, account),
			await seedProgramme(page.request, administrationId, code, year),
		]
		for (const pct of [60, 40]) {
			rows.push(
				await seedMapping(
					page.request,
					{ administrationId, account, code, year },
					pct,
				),
			)
		}

		try {
			await saveThroughForm(page, { account, code, pct: '5', year })
			await expect(
				page.getByTestId('bbv-mapping-detail-save-error'),
			).toContainText(/more than 100%/, { timeout: 15_000 })
			await expect(page).toHaveURL(/budget-mappings\/new/)

			const stored = await (
				await page.request.get(
					`${MAPPINGS}?glAccountNumber=${account}&_limit=10`,
					{ headers: AUTH },
				)
			).json()
			expect(
				stored.results
					.map(
						(x: { allocationPercentage: number }) =>
							x.allocationPercentage,
					)
					.sort(),
			).toEqual([40, 60])
		} finally {
			await remove(page.request, rows)
		}
	})
})
