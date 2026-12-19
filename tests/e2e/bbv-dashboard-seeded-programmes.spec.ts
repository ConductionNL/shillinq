/*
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

import { expect, test } from '@playwright/test'

const OR = '/index.php/apps/openregister/api/objects/shillinq'
const AUTH = {
	Authorization: 'Basic ' + Buffer.from('admin:admin').toString('base64'),
	'OCS-APIRequest': 'true',
	'Content-Type': 'application/json',
}

interface Seeded {
	administrationId: string
	account: string
	codes: string[]
	ids: string[]
	year: number
}

async function post(
	request: APIRequest,
	schema: string,
	data: object,
): Promise<string> {
	const r = await request.post(`${OR}/${schema}`, { headers: AUTH, data })
	expect(r.status(), await r.text()).toBeLessThan(300)
	return (await r.json()).id
}

type APIRequest = APIRequestContext

/** Three programmes, one account and five mappings (a programme can carry two). */
async function seed(request: APIRequest): Promise<Seeded> {
	const stamp = String(Date.now()).slice(-6)
	const year = new Date().getFullYear()
	const context = await (
		await request.get('/index.php/apps/shillinq/api/administrations/context', {
			headers: AUTH,
		})
	).json()
	const administrationId: string = context.activeAdministrationId
	const account = '47' + stamp.slice(-4)
	const ids: string[] = []
	ids.push(
		await post(request, 'Account', {
			administrationId,
			accountNumber: account,
			name: 'Glance ' + stamp,
			accountType: 'expenses',
			currency: 'EUR',
		}),
	)
	const codes = [1, 2, 3].map((n) => `8${n}.${stamp.slice(-4)}`)
	for (const code of codes) {
		ids.push(
			await post(request, 'BBVProgramme', {
				administrationId,
				programmeCode: code,
				programmeName: 'Glance ' + code,
				fiscalYear: year,
				status: 'active',
			}),
		)
	}
	const plan: Array<[string, number]> = [
		[codes[0], 10],
		[codes[0], 10],
		[codes[1], 10],
		[codes[1], 10],
		[codes[2], 10],
	]
	for (const [code, pct] of plan) {
		ids.push(
			await post(request, 'BudgetBBVMapping', {
				administrationId,
				glAccountNumber: account,
				programmeCode: code,
				fiscalYear: year,
				allocationPercentage: pct,
				effectiveFrom: `${year}-01-01`,
				status: 'active',
			}),
		)
	}
	return { administrationId, account, codes, ids, year }
}

async function cleanup(
	request: APIRequest,
	seeded: Seeded,
	schemas: string[],
): Promise<void> {
	for (const [i, id] of seeded.ids.entries()) {
		await request.delete(`${OR}/${schemas[i]}/${id}`, { headers: AUTH })
	}
}

const SCHEMAS = [
	'Account',
	'BBVProgramme',
	'BBVProgramme',
	'BBVProgramme',
	...Array(5).fill('BudgetBBVMapping'),
]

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
				'Glance ' + seeded.codes[0],
			)

			await page.getByTestId(`bbv-open-${seeded.codes[0]}`).click()
			await expect
				.poll(() => page.url(), { timeout: 15_000 })
				.toMatch(/budget-mappings/)
			await expect(page.getByTestId('budget-bbv-mapping-detail')).toBeVisible({
				timeout: 15_000,
			})
		} finally {
			await cleanup(page.request, seeded, SCHEMAS)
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
			await cleanup(page.request, seeded, SCHEMAS)
		}
	})
})
