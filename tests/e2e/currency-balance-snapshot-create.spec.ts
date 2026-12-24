/*!
 * SPDX-FileCopyrightText: 2026 Shillinq Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Playwright e2e: recording a currency balance snapshot through the Add
 * Currency Balance form (bookkeeping-multi-currency, REQ-MC-003 "Create a
 * currency balance snapshot"). A bank account is seeded under a run-unique name,
 * the snapshot is picked onto it in the form, and both are deleted afterwards.
 *
 * @spec openspec/specs/bookkeeping-multi-currency/spec.md
 *
 * @e2e bookkeeping-multi-currency::create-a-currency-balance-snapshot
 */

import { expect, test } from '@playwright/test'

const PAGE = '/index.php/apps/shillinq/bookkeeping/currency-balances'
const OBJECTS = '/index.php/apps/openregister/api/objects/shillinq/CurrencyBalance'
const ACCOUNTS = '/index.php/apps/openregister/api/objects/shillinq/BankAccount'
const HEADERS = { 'OCS-APIRequest': 'true' }
const RUN = `E2E-SNAP-${Date.now()}`

test.describe('a currency balance snapshot is recorded in the form', () => {
	let accountId = ''
	let balanceKey = ''

	test.beforeAll(async ({ request }) => {
		const account = await request.post(ACCOUNTS, {
			headers: HEADERS,
			data: {
				accountName: RUN,
				iban: 'NL91ABNA0417164300',
				primaryCurrency: 'USD',
				lifecycleState: 'active',
			},
		})
		expect(
			account.ok(),
			`seeding the bank account: ${account.status()}`,
		).toBeTruthy()
		accountId = String((await account.json()).id)
	})

	test.afterAll(async ({ request }) => {
		const list = await request.get(`${OBJECTS}?_limit=200`, { headers: HEADERS })
		for (const row of (await list.json()).results ?? []) {
			if (String(row.balanceId ?? '').startsWith(RUN)) {
				await request.delete(`${OBJECTS}/${row.id}`, { headers: HEADERS })
			}
		}
		if (accountId) {
			await request.delete(`${ACCOUNTS}/${accountId}`, { headers: HEADERS })
		}
	})

	test('the saved snapshot is queryable by its account and currency', async ({
		page,
		request,
	}) => {
		balanceKey = `${RUN}-usd`
		await page.goto(PAGE)
		await page.getByRole('button', { name: 'Add Currency Balance' }).click()
		const dialog = page.getByRole('dialog')
		await expect(dialog).toBeVisible({ timeout: 30_000 })
		const account = dialog.getByRole('combobox').first()
		await account.click()
		await account.fill(RUN)
		const option = page.getByRole('option').first()
		const picked = ((await option.innerText()) ?? '').trim()
		await option.click()
		await dialog.locator('#cn-form-balance').fill('18750')
		await dialog.locator('#cn-form-balanceId').fill(balanceKey)
		await dialog.locator('#cn-form-currency').fill('USD')
		await dialog.locator('#cn-form-lastUpdated').fill('2026-05-21T09:00')
		await dialog.getByRole('button', { name: 'Create' }).click()
		await expect(dialog).toBeHidden({ timeout: 30_000 })
		const row = page
			.getByRole('row')
			.filter({ hasText: picked.slice(0, 8) })
			.filter({ hasText: 'USD' })
			.filter({ hasText: '18750' })
		await expect(row).toHaveCount(1, { timeout: 30_000 })
		await expect(row).toContainText('USD')
		await expect(row).toContainText('18750')
		const list = await request.get(`${OBJECTS}?_limit=50&currency=USD`, {
			headers: HEADERS,
		})
		const hits = ((await list.json()).results ?? []).filter(
			(r: { balanceId?: string }) => r.balanceId === balanceKey,
		)
		expect(hits).toHaveLength(1)
		expect(Number(hits[0].balance)).toBe(18750)
		expect(String(hits[0].accountId)).toBe(picked)
	})
})
