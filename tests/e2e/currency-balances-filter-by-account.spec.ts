/*!
 * SPDX-FileCopyrightText: 2026 Shillinq Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Playwright e2e: the Currency Balances index narrowed to one account
 * (bookkeeping-multi-currency, REQ-MC-004 "Query all currencies for one
 * account" through the index page's Account filter).
 *
 * Seeds two bank accounts: one with EUR, USD and GBP balances and one with a
 * single EUR balance. Filtering the index on the first account must show its
 * three currency rows and none of the other account's row.
 *
 * @spec openspec/specs/bookkeeping-multi-currency/spec.md
 *
 * @e2e bookkeeping-multi-currency::query-all-currencies-for-one-account
 */

import { expect, test } from '@playwright/test'

const PAGE = '/index.php/apps/shillinq/bookkeeping/currency-balances'
const OBJECTS = '/index.php/apps/openregister/api/objects/shillinq/CurrencyBalance'
const ACCOUNTS = '/index.php/apps/openregister/api/objects/shillinq/BankAccount'
const HEADERS = { 'OCS-APIRequest': 'true' }
const RUN = `E2E-ONE-${Date.now()}`

test.describe('the currency balances index filtered by account', () => {
	const balanceIds: string[] = []
	const accountIds: string[] = []
	let target = ''
	let other = ''

	async function seedAccount(request, suffix: string): Promise<string> {
		const response = await request.post(ACCOUNTS, {
			headers: HEADERS,
			data: {
				accountName: `${RUN}-${suffix}`,
				iban: 'NL91ABNA0417164300',
				primaryCurrency: 'EUR',
				lifecycleState: 'active',
			},
		})
		expect(
			response.ok(),
			`seeding account ${suffix}: ${response.status()}`,
		).toBeTruthy()
		const id = String((await response.json()).id)
		accountIds.push(id)
		return id
	}

	async function seedBalance(
		request,
		accountId: string,
		currency: string,
		balance: number,
	) {
		const response = await request.post(OBJECTS, {
			headers: HEADERS,
			data: {
				balanceId: `${RUN}-${accountId.slice(0, 4)}-${currency}`,
				accountId,
				currency,
				balance,
				previousBalance: balance,
				lastUpdated: '2026-05-21T09:00:00Z',
			},
		})
		expect(
			response.ok(),
			`seeding ${currency}: ${response.status()}`,
		).toBeTruthy()
		const body = await response.json()
		balanceIds.push(String(body.id ?? body['@self']?.id))
	}

	test.beforeAll(async ({ request }) => {
		target = await seedAccount(request, 'target')
		other = await seedAccount(request, 'other')
		await seedBalance(request, target, 'EUR', 45230)
		await seedBalance(request, target, 'USD', 12000)
		await seedBalance(request, target, 'GBP', 8500)
		await seedBalance(request, other, 'EUR', 31000)
	})

	test.afterAll(async ({ request }) => {
		for (const id of balanceIds) {
			await request.delete(`${OBJECTS}/${id}`, { headers: HEADERS })
		}
		for (const id of accountIds) {
			await request.delete(`${ACCOUNTS}/${id}`, { headers: HEADERS })
		}
	})

	test('filtering on one account returns one row per currency and nothing else', async ({
		page,
	}) => {
		await page.goto(PAGE)
		await expect(page.getByRole('table')).toBeVisible({ timeout: 30_000 })
		// Before filtering both accounts show.
		await expect(
			page.getByRole('row').filter({ hasText: other.slice(0, 8) }),
		).toHaveCount(1, { timeout: 30_000 })

		await page.getByRole('button', { name: 'Filter by Account' }).click()
		await page.getByRole('checkbox', { name: target }).check()
		await page.getByRole('button', { name: 'Apply' }).click()

		const mine = page.getByRole('row').filter({ hasText: target.slice(0, 8) })
		await expect(mine).toHaveCount(3, { timeout: 30_000 })
		for (const currency of ['EUR', 'USD', 'GBP']) {
			await expect(mine.filter({ hasText: currency })).toHaveCount(1)
		}
		await expect(
			page.getByRole('row').filter({ hasText: other.slice(0, 8) }),
		).toHaveCount(0)
	})
})
