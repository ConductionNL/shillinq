/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Waterschappen BBV variant with data behind it: the dashboard lists the
 * seeded programmes, a drill-down opens one programme's mappings, and the
 * mapping index lists every mapping of an account.
 *
 * @spec openspec/specs/bookkeeping-waterschappen-bbv-variant/spec.md
 */

import type { APIRequestContext } from '@playwright/test'
import type { Row } from './fixtures/bbv-seed.ts'

import { expect, test } from '@playwright/test'
import {
	activeAdministration,
	remove,
	seedAccount,
	seedMapping,
	seedProgramme,
} from './fixtures/bbv-seed.ts'

interface Seeded {
	account: string
	codes: string[]
	rows: Row[]
}

/** Three programmes, one account and five mappings (two programmes carry two). */
async function seed(request: APIRequestContext): Promise<Seeded> {
	const stamp = String(Date.now()).slice(-6)
	const year = new Date().getFullYear()
	const administrationId = await activeAdministration(request)
	const account = '47' + stamp.slice(-4)
	const codes = [1, 2, 3].map((n) => `8${n}.${stamp.slice(-4)}`)
	const rows = [await seedAccount(request, administrationId, account)]
	for (const code of codes) {
		rows.push(await seedProgramme(request, administrationId, code, year))
	}
	for (const code of [codes[0], codes[0], codes[1], codes[1], codes[2]]) {
		rows.push(
			await seedMapping(
				request,
				{ administrationId, account, code, year },
				10,
			),
		)
	}
	return { account, codes, rows }
}

test.describe('BBV with seeded programmes', () => {
	/**
	 * @e2e bookkeeping-waterschappen-bbv-variant::a-water-boards-year-at-a-glance
	 * @e2e bookkeeping-waterschappen-bbv-variant::drill-down
	 */
	test('the dashboard lists the three programmes and a drill-down opens their mappings', async ({
		page,
	}) => {
		test.setTimeout(90_000)
		const seeded = await seed(page.request)
		try {
			await page.goto('/apps/shillinq/bbv-dashboard')
			await expect(page.getByTestId('bbv-programme-table')).toBeVisible({
				timeout: 20_000,
			})
			for (const code of seeded.codes) {
				await expect(page.getByTestId(`bbv-open-${code}`)).toBeVisible({
					timeout: 15_000,
				})
			}
			await expect(page.getByTestId('bbv-programme-table')).toContainText(
				'BBV ' + seeded.codes[0],
			)

			await page.getByTestId(`bbv-open-${seeded.codes[0]}`).click()
			await expect
				.poll(() => page.url(), { timeout: 15_000 })
				.toMatch(/budget-mappings/)
			await expect(page.getByTestId('budget-bbv-mapping-detail')).toBeVisible({
				timeout: 15_000,
			})
		} finally {
			await remove(page.request, seeded.rows)
		}
	})

	/**
	 * FINDING (not tagged): BudgetBBVMappingIndex wraps CnIndexPage without a
	 * `schema` prop, and CnIndexPage derives its columns from the schema, so the
	 * index renders every mapping as a blank row (no GL account, programme or
	 * allocation text) and the "all five are listed" scenario cannot be asserted
	 * on screen. Re-enable and add the marker
	 * `bookkeeping-waterschappen-bbv-variant::all-mappings-in-one-list` once the
	 * index passes its schema.
	 */
	test.fixme('the mapping index lists all five mappings of an account', async ({
		page,
	}) => {
		test.setTimeout(90_000)
		const seeded = await seed(page.request)
		try {
			await page.goto('/apps/shillinq/budget-mappings')
			await expect(page.getByTestId('bbv-mapping-index')).toBeVisible({
				timeout: 20_000,
			})
			await page.getByTestId('bbv-mapping-search').fill(seeded.account)
			await expect(
				page.getByText(seeded.account, { exact: false }).first(),
			).toBeVisible({ timeout: 15_000 })
			await expect(
				page.getByRole('row').filter({ hasText: seeded.account }),
			).toHaveCount(5, { timeout: 15_000 })
		} finally {
			await remove(page.request, seeded.rows)
		}
	})
})
