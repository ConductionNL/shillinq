/*
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Connected bank accounts and the cash position (banking-connected-accounts).
 *
 * The cash position endpoint is answered through page.route with the seed of
 * the scenario, so the test proves the screens. The figures themselves are
 * proven by CashPositionByAccountTest against the calculator.
 *
 * @spec openspec/specs/bookkeeping-treasury-ihb/spec.md
 */

import { expect, test } from '@playwright/test'

const CASH_POSITION = {
	accounts: [
		{
			accountName: 'ING',
			iban: 'NL20INGB0001234567',
			ledgerAccountNumber: '1100',
			ledgerBalance: 84300,
			bankBalance: 84300,
			bankBalanceDate: '2026-09-28T06:00:00Z',
		},
		{
			accountName: 'Rabobank',
			iban: 'NL91RABO0123456789',
			ledgerAccountNumber: '1110',
			ledgerBalance: 250000,
			bankBalance: null,
			bankBalanceDate: null,
		},
	],
	other: 0,
	total: 334300,
}

test.describe('bookkeeping-treasury-ihb', () => {
	/**
	 * @e2e bookkeeping-treasury-ihb::a-controller-reads-the-combined-cash-position
	 */
	test('a controller reads the combined cash position', async ({ page }) => {
		await page.route('**/apps/shillinq/api/v1/cash-position**', (route) =>
			route.fulfill({ json: CASH_POSITION }),
		)
		await page.goto('/index.php/apps/shillinq/treasury/group-liquidity')

		await expect(page.getByText(/334[.,]300/).first()).toBeVisible({
			timeout: 15_000,
		})
		await expect(page.getByText('NL91RABO0123456789')).toBeVisible()
	})
})

test.describe('bookkeeping-bank-connectors', () => {
	const OR_BANK_ACCOUNTS =
		'/index.php/apps/openregister/api/objects/shillinq/BankAccount'

	/**
	 * @e2e bookkeeping-bank-connectors::a-controller-sees-which-accounts-are-connected
	 *
	 * The index draws its columns only once it has a row, and it lists the
	 * accounts of the active administration only, so the test files one
	 * account there first. "Connect a bank" is a header action, which the
	 * index places in its Actions menu.
	 */
	test('a controller sees which accounts are connected', async ({
		page,
		request,
	}) => {
		const context = await request.get(
			'/index.php/apps/shillinq/api/administrations/context',
			{
				headers: { 'OCS-APIRequest': 'true' },
			},
		)
		const administrationId = String(
			(await context.json())?.activeAdministrationId ?? '',
		)
		test.skip(
			administrationId === '',
			'The e2e user works in no administration on this stack.',
		)

		const accountName = `E2E connected ${Date.now().toString(36)}`
		const created = await request.post(OR_BANK_ACCOUNTS, {
			headers: { 'OCS-APIRequest': 'true' },
			data: {
				accountName,
				iban: 'NL20INGB0001234567',
				bankName: 'ING',
				primaryCurrency: 'EUR',
				ledgerAccountNumber: '1100',
				lastSyncAt: '2026-09-28T06:00:00Z',
				administrationId,
				lifecycleState: 'active',
			},
		})
		expect(
			created.ok(),
			`filing a BankAccount must succeed, got HTTP ${created.status()}`,
		).toBeTruthy()
		const id = String((await created.json())?.id ?? '')

		try {
			await page.goto('/index.php/apps/shillinq/bookkeeping/bank-accounts')

			await expect(
				page.getByRole('row').filter({ hasText: accountName }),
			).toBeVisible({ timeout: 15_000 })
			await expect(
				page.getByRole('columnheader', { name: 'Ledger account' }),
			).toBeVisible()
			await expect(
				page.getByRole('columnheader', { name: 'Last sync' }),
			).toBeVisible()

			await page
				.getByTestId('cn-actions')
				.getByRole('button', { name: 'Actions' })
				.click()
			await expect(
				page.getByRole('menuitem', { name: 'Connect a bank' }),
			).toBeVisible()
		} finally {
			if (id !== '') {
				await request.delete(`${OR_BANK_ACCOUNTS}/${id}`, {
					headers: { 'OCS-APIRequest': 'true' },
				})
			}
		}
	})
})
