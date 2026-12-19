/*
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Waterschappen BBV variant: a mapping that pushes one GL account past 100%
 * for a fiscal year is refused in the UI and nothing is stored.
 *
 * @spec openspec/specs/bookkeeping-waterschappen-bbv-variant/spec.md
 */

import { expect, test } from '@playwright/test'

const OR = '/index.php/apps/openregister/api/objects/shillinq'
const AUTH = {
	Authorization: 'Basic ' + Buffer.from('admin:admin').toString('base64'),
	'OCS-APIRequest': 'true',
	'Content-Type': 'application/json',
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
		const account = '49' + stamp.slice(-4)
		const year = new Date().getFullYear()

		// The id the pickers read, so the seeded rows are the ones they list.
		const context = await (
			await page.request.get(
				'/index.php/apps/shillinq/api/administrations/context',
				{ headers: AUTH },
			)
		).json()
		const administrationId: string = context.activeAdministrationId
		expect(administrationId).toBeTruthy()

		const acc = await page.request.post(`${OR}/Account`, {
			headers: AUTH,
			data: {
				administrationId,
				accountNumber: account,
				name: 'Over-allocation ' + stamp,
				accountType: 'expenses',
				currency: 'EUR',
			},
		})
		expect(acc.status(), await acc.text()).toBeLessThan(300)

		const programmeCode = '9.' + stamp.slice(-4)
		const prog = await page.request.post(`${OR}/BBVProgramme`, {
			headers: AUTH,
			data: {
				administrationId,
				programmeCode,
				programmeName: 'Over-allocation ' + stamp,
				fiscalYear: year,
				status: 'active',
			},
		})
		expect(prog.status(), await prog.text()).toBeLessThan(300)

		const created: string[] = []
		for (const pct of [60, 40]) {
			const r = await page.request.post(`${OR}/BudgetBBVMapping`, {
				headers: AUTH,
				data: {
					administrationId,
					glAccountNumber: account,
					programmeCode,
					fiscalYear: year,
					allocationPercentage: pct,
					effectiveFrom: `${year}-01-01`,
					status: 'active',
				},
			})
			expect(r.status(), await r.text()).toBeLessThan(300)
			created.push((await r.json()).id)
		}

		await page.goto('/apps/shillinq/budget-mappings/new')
		await page.waitForLoadState('domcontentloaded')
		await expect(page.getByTestId('budget-bbv-mapping-detail')).toBeVisible({
			timeout: 15_000,
		})

		const gl = page.getByTestId('bbv-gl-account-picker')
		await gl.getByRole('combobox').fill(account)
		await page
			.getByRole('option', { name: new RegExp(account) })
			.first()
			.click()

		await page
			.getByTestId('bbv-programme-picker')
			.getByRole('combobox')
			.fill(programmeCode)
		await page
			.getByRole('option', {
				name: new RegExp(programmeCode.replace('.', '\\.')),
			})
			.first()
			.click()

		await page.getByTestId('bbv-mapping-detail-allocation').fill('5')
		await page
			.getByTestId('bbv-mapping-detail-effective-from')
			.fill(`${year}-01-01`)
		await page.getByTestId('bbv-mapping-detail-save').click()

		await expect(
			page.getByTestId('bbv-mapping-detail-save-error'),
		).toContainText(/more than 100%/, { timeout: 15_000 })
		await expect(page).toHaveURL(/budget-mappings\/new/)

		const rows = await (
			await page.request.get(
				`${OR}/BudgetBBVMapping?glAccountNumber=${account}&_limit=10`,
				{ headers: AUTH },
			)
		).json()
		expect(
			rows.results
				.map((x: { allocationPercentage: number }) => x.allocationPercentage)
				.sort(),
		).toEqual([40, 60])

		for (const id of created) {
			await page.request.delete(`${OR}/BudgetBBVMapping/${id}`, {
				headers: AUTH,
			})
		}
	})
})
