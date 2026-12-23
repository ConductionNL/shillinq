/*!
 * SPDX-FileCopyrightText: 2026 Shillinq Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Playwright e2e: the Currency Balances index and detail page
 * (bookkeeping-multi-currency, REQ-MC-006 / REQ-MC-007).
 *
 * The spec seeds three CurrencyBalance rows (EUR, USD, GBP) for one account
 * under a run-unique id, opens the index and checks that every currency row
 * shows, then opens one record and checks the current and previous balance
 * and the timestamp (the audit-trail sidebar is not asserted: this page shows
 * no sidebar toggle in the sandbox build, so that part of the scenario stays
 * uncovered). The rows are deleted afterwards.
 *
 * @spec openspec/specs/bookkeeping-multi-currency/spec.md
 *
 * @e2e bookkeeping-multi-currency::currency-balances-index-loads-and-displays-multi-account-view
 */

import { expect, test } from '@playwright/test'

const PAGE = '/index.php/apps/shillinq/bookkeeping/currency-balances'
const OBJECTS = '/index.php/apps/openregister/api/objects/shillinq/CurrencyBalance'
const ACCOUNTS = '/index.php/apps/openregister/api/objects/shillinq/BankAccount'
const HEADERS = { 'OCS-APIRequest': 'true' }
const RUN = `E2E-FX-${Date.now()}`

const ROWS = [
	{ currency: 'EUR', balance: 12500, previousBalance: 12000 },
	{ currency: 'USD', balance: 18750, previousBalance: 18000 },
	{ currency: 'GBP', balance: 4300, previousBalance: 4300 },
]

test.describe('the currency balances pages', () => {
	const ids: Record<string, string> = {}
	let accountId = ''

	test.beforeAll(async ({ request }) => {
		const account = await request.post(ACCOUNTS, {
			headers: HEADERS,
			data: {
				accountName: RUN,
				iban: 'NL91ABNA0417164300',
				primaryCurrency: 'EUR',
				lifecycleState: 'active',
			},
		})
		expect(
			account.ok(),
			`seeding the bank account: ${account.status()}`,
		).toBeTruthy()
		accountId = String((await account.json()).id)
		for (const row of ROWS) {
			const response = await request.post(OBJECTS, {
				headers: HEADERS,
				data: {
					balanceId: `${RUN}-${row.currency}`,
					accountId,
					currency: row.currency,
					balance: row.balance,
					previousBalance: row.previousBalance,
					lastUpdated: '2026-05-21T09:00:00Z',
				},
			})
			expect(
				response.ok(),
				`seeding ${row.currency}: ${response.status()}`,
			).toBeTruthy()
			const body = await response.json()
			ids[row.currency] = String(body.id ?? body['@self']?.id)
		}
	})

	test.afterAll(async ({ request }) => {
		for (const id of Object.values(ids)) {
			await request.delete(`${OBJECTS}/${id}`, { headers: HEADERS })
		}
		if (accountId) {
			await request.delete(`${ACCOUNTS}/${accountId}`, { headers: HEADERS })
		}
	})

	test('currency balances index loads and displays multi-account view', async ({
		page,
	}) => {
		await page.goto(PAGE)
		await expect(page.getByRole('table')).toBeVisible({ timeout: 30_000 })
		// The Account column shows the first eight characters of the account id.
		const mine = page.getByRole('row').filter({ hasText: accountId.slice(0, 8) })
		await expect(mine).toHaveCount(ROWS.length, { timeout: 30_000 })
		for (const row of ROWS) {
			await expect(mine.filter({ hasText: row.currency })).toHaveCount(1)
		}
		await expect(mine.filter({ hasText: 'USD' })).toContainText('18750')
		await expect(mine.filter({ hasText: 'USD' })).toContainText('18000')
		// Sortable by currency, as the scenario asks.
		await expect(
			page
				.getByRole('columnheader', { name: /Currency/ })
				.getByRole('button', { name: 'Currency', exact: true }),
		).toBeVisible()
	})

	test('detail page shows the current and previous balance and the timestamp', async ({
		page,
	}) => {
		await page.goto(`${PAGE}/${ids.USD}`)
		await expect(
			page.getByRole('button', { name: /18,750 Edit Balance/ }),
		).toBeVisible({ timeout: 30_000 })
		await expect(
			page.getByRole('button', { name: /18,000 Edit Previous Balance/ }),
		).toBeVisible()
		await expect(
			page.getByRole('button', { name: /USD Edit Currency/ }),
		).toBeVisible()
		await expect(
			page.getByRole('button', { name: /2026.*Edit Last Updated/ }),
		).toBeVisible()
	})
})
