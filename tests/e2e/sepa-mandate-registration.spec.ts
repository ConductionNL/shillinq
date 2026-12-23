/*!
 * SPDX-FileCopyrightText: 2026 Shillinq Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Playwright e2e: registering a SEPA direct debit mandate through the
 * "Add SEPA Mandate" form (bookkeeping-sepa-direct-debit, REQ-SDD-001).
 *
 * A bookkeeper registers a CORE consumer mandate with a reference of their own
 * and it is saved active with that reference. The two refusal scenarios (B2B
 * with a consumer account, a reused reference) are NOT covered here: the
 * server saves both today, so there is no refusal to assert. Every mandate this
 * run creates is removed afterwards.
 *
 * @spec openspec/specs/bookkeeping-sepa-direct-debit/spec.md
 *
 * @e2e bookkeeping-sepa-direct-debit::core-mandate-for-consumer-is-accepted
 */

import type { Locator, Page } from '@playwright/test'

import { expect, test } from '@playwright/test'

const PAGE = '/index.php/apps/shillinq/bookkeeping/sepa-mandates'
const OBJECTS = '/index.php/apps/openregister/api/objects/shillinq/SepaMandate'
const HEADERS = { 'OCS-APIRequest': 'true' }
const RUN = `${Date.now()}`
const CREDITOR = 'NL98ZZZ123456780000'

/**
 * Pick one option of a form combobox by its label.
 *
 * @param dialog The create dialog.
 * @param label  The field label.
 * @param option The option text.
 */
async function pick(dialog: Locator, label: string, option: string): Promise<void> {
	await dialog.getByRole('combobox', { name: label, exact: true }).first().click()
	await dialog.page().getByRole('option', { name: option, exact: true }).click()
}

/**
 * Open the create form and fill it.
 *
 * @param page   The page.
 * @param fields The mandate to register.
 * @return The open dialog.
 */
async function fill(
	page: Page,
	fields: { reference: string; scheme: string; account: string },
): Promise<Locator> {
	await page.goto(PAGE)
	await page
		.getByRole('button', { name: /^Add SEPA Mandate/ })
		.first()
		.click()
	const dialog = page.getByRole('dialog').first()
	await expect(dialog.getByLabel('Mandate Reference')).toBeVisible({
		timeout: 30_000,
	})
	await dialog.getByLabel('Creditor Identifier').fill(CREDITOR)
	await dialog.getByLabel('Debtor IBAN').fill('NL91ABNA0417164300')
	await dialog.getByLabel('Debtor Name').fill(`E2E ${RUN}`)
	await dialog.getByLabel('Mandate Reference').fill(fields.reference)
	await dialog.getByLabel('Signed By').fill('J. de Vries')
	await dialog.getByLabel('Signed At').fill('2026-05-10')
	await pick(dialog, 'Scheme', fields.scheme)
	await pick(dialog, 'Debtor Account Type', fields.account)
	await pick(dialog, 'Type', 'recurring')
	await pick(dialog, 'Status', 'active')
	return dialog
}

test.describe('registering a SEPA mandate', () => {
	const reference = `E2E-${RUN}`

	test.afterAll(async ({ request }) => {
		const found = await request.get(
			`${OBJECTS}?mandateReference=${reference}&_limit=20`,
			{ headers: HEADERS },
		)
		const body = await found.json().catch(() => ({ results: [] }))
		for (const row of body.results ?? []) {
			const id = row.id ?? row['@self']?.id
			if (id) {
				await request.delete(`${OBJECTS}/${id}`, { headers: HEADERS })
			}
		}
	})

	test('core mandate for consumer is accepted', async ({ page, request }) => {
		const dialog = await fill(page, {
			reference,
			scheme: 'CORE',
			account: 'consumer',
		})
		await dialog.getByRole('button', { name: /^Create/ }).click()
		await expect(
			page.getByRole('row').filter({ hasText: reference }),
		).toBeVisible({ timeout: 30_000 })
		const found = await request.get(
			`${OBJECTS}?mandateReference=${reference}&_limit=20`,
			{ headers: HEADERS },
		)
		const rows = (await found.json()).results ?? []
		expect(rows).toHaveLength(1)
		expect(rows[0].status).toBe('active')
		expect(rows[0].mandateReference).toBe(reference)
	})
})
