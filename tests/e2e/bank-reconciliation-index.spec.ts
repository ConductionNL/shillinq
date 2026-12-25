/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The Bank reconciliation index (bookkeeping-bank-reconciliation).
 *
 * The statements are answered through page.route so the test proves the
 * screen: the manifest's index page lists each imported statement with the
 * columns it declares. Which statements exist is the register's business and
 * is proven by the service tests.
 *
 * Known gap against the spec text: the scenario also names a matched-count
 * column, which the manifest does not declare yet; this test asserts what
 * the page shows today and does not claim that column.
 *
 * @spec openspec/specs/bookkeeping-bank-reconciliation/spec.md
 */

import { expect, test } from '@playwright/test'

const STATEMENTS = [
	{
		id: 'st-1',
		statementId: 'ST-2026-09',
		bankAccountIban: 'NL91ABNA0417164300',
		periodStart: '2026-09-01',
		periodEnd: '2026-09-30',
		importFormat: 'camt053',
		transactionCount: 25,
		lifecycleState: 'imported',
	},
	{
		id: 'st-2',
		statementId: 'ST-2026-10',
		bankAccountIban: 'NL91ABNA0417164300',
		periodStart: '2026-10-01',
		periodEnd: '2026-10-31',
		importFormat: 'mt940',
		transactionCount: 7,
		lifecycleState: 'reconciled',
	},
]

test.describe('bookkeeping-bank-reconciliation index', () => {
	/**
	 * @e2e bookkeeping-bank-reconciliation::bank-reconciliation-index-lists-statements
	 */
	test('the index lists each imported statement with its period, format, lines and status', async ({
		page,
	}) => {
		await page.route(
			'**/apps/openregister/api/v1/objects/shillinq/BankStatement?**',
			(route) =>
				route.fulfill({
					json: { results: STATEMENTS, total: STATEMENTS.length },
				}),
		)
		await page.goto('/index.php/apps/shillinq/bookkeeping/bank-reconciliation')

		const table = page.getByRole('table').first()
		await expect(table).toBeVisible({ timeout: 15_000 })
		for (const header of [
			'Statement',
			'IBAN',
			'Period From',
			'Period To',
			'Format',
			'Lines',
			'Status',
		]) {
			await expect(
				table.getByRole('columnheader', { name: header }),
			).toBeVisible()
		}

		const first = table.getByRole('row').filter({ hasText: 'ST-2026-09' })
		await expect(first).toContainText('NL91ABNA0417164300')
		await expect(first).toContainText('camt053')
		await expect(first).toContainText('25')
		await expect(first).toContainText('imported')

		const second = table.getByRole('row').filter({ hasText: 'ST-2026-10' })
		await expect(second).toContainText('mt940')
		await expect(second).toContainText('7')
		await expect(second).toContainText('reconciled')
	})
})
