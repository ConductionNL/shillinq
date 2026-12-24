/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Chart of accounts: the list shows the accounts of the ledger with their
 * number, name, type and status, and opening one shows its fields and the
 * postings made on it.
 *
 * Reads an account the seed provides through the OpenRegister API and checks
 * the browser shows that account's own values, so no number is hard-coded.
 *
 * @e2e bookkeeping-chart-of-accounts::the-index-page-lists-accounts
 * @e2e bookkeeping-chart-of-accounts::the-detail-page-renders-an-account
 */

import type { APIRequestContext } from '@playwright/test'

import { expect, request as playwrightRequest, test } from '@playwright/test'
import { resolveBaseURL } from './base-url.ts'

const APP = '/index.php/apps/shillinq'
const OBJECTS = '/index.php/apps/openregister/api/objects/shillinq'

interface Account {
	id: string
	accountNumber: string
	name: string
	accountType: string
	lifecycleState: string
	currency?: string
}

test.describe('Chart of accounts index and detail', () => {
	test.describe.configure({ mode: 'serial' })

	let api: APIRequestContext
	let account: Account

	test.beforeAll(async () => {
		api = await playwrightRequest.newContext({
			baseURL: resolveBaseURL(),
			httpCredentials: {
				username: process.env.NC_ADMIN_USER ?? 'admin',
				password: process.env.NC_ADMIN_PASS ?? 'admin',
				send: 'always',
			},
			extraHTTPHeaders: { 'OCS-APIRequest': 'true' },
		})
		const res = await api.get(
			`${OBJECTS}/Account?_limit=20&_order[accountNumber]=asc`,
		)
		expect(res.ok(), 'the account list answers').toBe(true)
		const accounts = (
			(await res.json()) as { results: Account[] }
		).results.filter(
			(a) => a.accountNumber && a.name && a.accountType && a.lifecycleState,
		)
		expect(accounts.length, 'the seed provides accounts').toBeGreaterThan(0)
		account = accounts[0]
	})

	test.afterAll(async () => {
		await api.dispose()
	})

	test('the list shows the accounts with number, name, type and status', async ({
		page,
	}) => {
		await page.setViewportSize({ width: 1600, height: 1000 })
		await page.goto(`${APP}/chart-of-accounts`)

		const rows = page.locator('main tbody tr')
		await expect(rows.first()).toBeVisible({ timeout: 30_000 })
		expect(
			await rows.count(),
			'more than one account is listed',
		).toBeGreaterThan(1)

		const headers = page.locator('main thead')
		await expect(headers).toContainText('Account')
		await expect(headers).toContainText('Type')
		await expect(headers).toContainText('Status')

		const row = page.locator('main tbody tr', { hasText: account.name }).first()
		await expect(row).toContainText(account.accountNumber)
		await expect(row).toContainText(account.accountType)
		await expect(row).toContainText(account.lifecycleState)
	})

	test('opening an account shows its fields and the actions open to it', async ({
		page,
	}) => {
		await page.setViewportSize({ width: 1600, height: 1000 })
		await page.goto(`${APP}/chart-of-accounts`)
		const row = page.locator('main tbody tr', { hasText: account.name }).first()
		await expect(row).toBeVisible({ timeout: 30_000 })
		await row.click()

		await expect(page).toHaveURL(new RegExp(`/chart-of-accounts/${account.id}`))
		const main = page.locator('main')
		await expect(
			main.getByRole('heading', { name: account.name }).first(),
		).toBeVisible({ timeout: 30_000 })
		for (const label of [
			'Account Number',
			'Account Type',
			'Currency',
			'Status',
			'VAT Applicable',
			'Deductible percentage',
		]) {
			await expect(main).toContainText(label)
		}
		await expect(main).toContainText(account.accountNumber)
		await expect(main).toContainText(account.accountType)
		await expect(main).toContainText(account.lifecycleState)
		await expect(
			main.getByRole('button', { name: 'Edit', exact: true }),
		).toBeVisible()
		await expect(
			main.getByRole('button', { name: 'More', exact: true }),
		).toBeVisible()
	})
})
