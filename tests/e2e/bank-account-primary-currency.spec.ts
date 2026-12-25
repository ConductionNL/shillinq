/*!
 * SPDX-FileCopyrightText: 2026 Shillinq Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Playwright e2e: declaring the primary currency of a bank account through the
 * Add Bank Account form (bookkeeping-multi-currency, REQ-MC-001 / REQ-MC-002).
 * Each test creates its account under a run-unique name and deletes it again.
 *
 * @spec openspec/specs/bookkeeping-multi-currency/spec.md
 */

import type { Page } from '@playwright/test'

import { expect, test } from '@playwright/test'

const PAGE = '/index.php/apps/shillinq/bookkeeping/bank-accounts'
const ACCOUNTS = '/index.php/apps/openregister/api/objects/shillinq/BankAccount'
const HEADERS = { 'OCS-APIRequest': 'true' }
const RUN = `E2E-PC-${Date.now()}`

test.describe('bank account primary currency', () => {
	const created: string[] = []

	test.afterEach(async ({ request }) => {
		const list = await request.get(`${ACCOUNTS}?_limit=200`, {
			headers: HEADERS,
		})
		const body = await list.json().catch(() => ({ results: [] }))
		for (const row of body.results ?? []) {
			if (String(row.accountName ?? '').startsWith(RUN)) {
				created.push(String(row.id))
				await request.delete(`${ACCOUNTS}/${row.id}`, { headers: HEADERS })
			}
		}
	})

	async function openForm(page: Page) {
		await page.goto(PAGE)
		await page.getByRole('button', { name: 'Add Bank Account' }).click()
		const dialog = page.getByRole('dialog')
		await expect(dialog).toBeVisible({ timeout: 30_000 })
		return dialog
	}

	/**
	 * @e2e bookkeeping-multi-currency::multi-currency-account-with-explicit-primarycurrency
	 */
	test('an account with an explicit primary currency is saved and shown', async ({
		page,
		request,
	}) => {
		const name = `${RUN}-usd`
		const dialog = await openForm(page)
		await dialog.getByRole('textbox', { name: 'Account Name' }).fill(name)
		await dialog
			.getByRole('textbox', { name: 'IBAN' })
			.fill('NL91ABNA0417164300')
		await dialog.getByRole('textbox', { name: 'Primary Currency' }).fill('USD')
		await dialog.getByRole('button', { name: 'Create' }).click()
		await expect(dialog).toBeHidden({ timeout: 30_000 })
		const row = page.getByRole('row').filter({ hasText: name })
		await expect(row).toHaveCount(1, { timeout: 30_000 })
		await expect(row).toContainText('USD')
		const list = await request.get(`${ACCOUNTS}?_limit=200`, {
			headers: HEADERS,
		})
		const saved = ((await list.json()).results ?? []).find(
			(r: { accountName?: string }) => r.accountName === name,
		)
		expect(saved?.primaryCurrency).toBe('USD')
	})

	/**
	 * @e2e bookkeeping-multi-currency::validate-primarycurrency-is-iso-4217-compliant
	 */
	test('an invalid primary currency code is refused', async ({
		page,
		request,
	}) => {
		const name = `${RUN}-bad`
		const dialog = await openForm(page)
		await dialog.getByRole('textbox', { name: 'Account Name' }).fill(name)
		await dialog
			.getByRole('textbox', { name: 'IBAN' })
			.fill('NL91ABNA0417164300')
		await dialog
			.getByRole('textbox', { name: 'Primary Currency' })
			.fill('INVALID')
		await dialog.getByRole('button', { name: 'Create' }).click()
		await expect(dialog).toContainText('Maximum 3 characters', {
			timeout: 15_000,
		})
		await expect(dialog).toBeVisible()
		const list = await request.get(`${ACCOUNTS}?_limit=200`, {
			headers: HEADERS,
		})
		const found = ((await list.json()).results ?? []).filter(
			(r: { accountName?: string }) => r.accountName === name,
		)
		expect(found).toHaveLength(0)
	})

	/**
	 * @e2e bookkeeping-multi-currency::allow-null-primarycurrency-for-backward-compat
	 */
	test('an account saved without a primary currency reads as EUR', async ({
		page,
		request,
	}) => {
		const name = `${RUN}-legacy`
		const dialog = await openForm(page)
		await dialog.getByRole('textbox', { name: 'Account Name' }).fill(name)
		await dialog
			.getByRole('textbox', { name: 'IBAN' })
			.fill('NL91ABNA0417164300')
		await dialog.getByRole('textbox', { name: 'Primary Currency' }).fill('')
		await dialog.getByRole('button', { name: 'Create' }).click()
		await expect(dialog).toBeHidden({ timeout: 30_000 })
		await expect(page.getByRole('row').filter({ hasText: name })).toHaveCount(
			1,
			{
				timeout: 30_000,
			},
		)
		const list = await request.get(`${ACCOUNTS}?_limit=200`, {
			headers: HEADERS,
		})
		const found = ((await list.json()).results ?? []).filter(
			(r: { accountName?: string }) => r.accountName === name,
		)
		expect(found).toHaveLength(1)
		expect(found[0].primaryCurrency).toBe('EUR')
	})
})
