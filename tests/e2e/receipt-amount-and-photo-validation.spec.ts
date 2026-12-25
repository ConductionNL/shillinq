/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Receipt validation in the create dialog (expense-capture-core REQ-EC-002).
 *
 *  - A receipt with a negative amount is refused by the form with a
 *    validation message, and nothing is stored.
 *  - A receipt with no photo is refused by the form, and nothing is stored.
 *
 * Gate-19 @e2e traceability:
 *   @e2e expense-capture-core::schema-rejects-negative-amount
 *   @e2e expense-capture-core::photo-uri-is-required-before-claim-submission
 *
 * @spec openspec/specs/expense-capture-core/spec.md
 */

import type { APIRequestContext, Page } from '@playwright/test'

import { expect, request, test } from '@playwright/test'

const APP = '/index.php/apps/shillinq'
const OBJECTS = '/index.php/apps/openregister/api/objects/shillinq'
const RUN = Date.now().toString(36)

let api: APIRequestContext
let administration = ''
let categoryId = ''
let accountId = ''
const CATEGORY = `cat-${RUN}`

/**
 * The receipts stored under a receipt number.
 *
 * @param number The run-unique receipt number.
 * @return The matching rows.
 */
async function stored(number: string): Promise<Array<Record<string, unknown>>> {
	const res = await api.get(`${OBJECTS}/Receipt?receiptNumber=${number}&_limit=5`)
	expect(res.status(), await res.text()).toBe(200)
	return ((await res.json()).results ?? []) as Array<Record<string, unknown>>
}

/**
 * A field of the create dialog.
 *
 * @param page The page.
 * @param key The schema property behind the field.
 */
function input(page: Page, key: string) {
	return page.locator(`#cn-form-${key}`)
}

/**
 * Open the Receipts create dialog and fill the fields the scenario needs.
 *
 * @param page The page.
 * @param number The receipt number.
 * @param amount The amount typed.
 * @param photo The photo URI typed, or null to leave it empty.
 */
async function fillReceipt(
	page: Page,
	number: string,
	amount: string,
	photo: string | null,
): Promise<void> {
	await page.goto(`${APP}/inkoop/receipts`)
	await page
		.getByRole('button', { name: 'Add Receipt' })
		.click({ timeout: 30_000 })
	await input(page, 'receiptNumber').fill(number)
	await input(page, 'amount').fill(amount)
	await input(page, 'currency').fill('EUR')
	await input(page, 'receiptDate').fill('2026-11-05')
	await input(page, 'amountInBaseCurrency').fill('25')
	await input(page, 'category').click()
	await page.getByRole('option', { name: CATEGORY, exact: true }).click()
	await input(page, 'administrationId').fill(administration)
	if (photo !== null) {
		await input(page, 'photoUri').fill(photo)
	}
}

test.beforeAll(async ({ baseURL }) => {
	api = await request.newContext({
		baseURL,
		httpCredentials: {
			username: process.env.NC_ADMIN_USER ?? 'admin',
			password: process.env.NC_ADMIN_PASSWORD ?? 'admin',
		},
		extraHTTPHeaders: { 'OCS-APIRequest': 'true' },
	})
	const settings = await api.get(`${APP}/api/settings`)
	expect(settings.status(), await settings.text()).toBe(200)
	administration = String((await settings.json()).administration_id ?? '')
	expect(administration, 'CONTROL: an active administration').not.toBe('')
	const ledger = await api.post(`${OBJECTS}/Account`, {
		data: {
			accountNumber: `49${RUN.slice(-3)}`,
			name: `Receipt test ${RUN}`,
			accountType: 'expenses',
			administrationId: administration,
		},
	})
	expect(ledger.status(), await ledger.text()).toBeLessThan(300)
	const account = await ledger.json()
	accountId = String(account.id)
	const made = await api.post(`${OBJECTS}/ExpenseCategory`, {
		data: {
			code: CATEGORY,
			expenseAccount: String(account.accountNumber),
			name: { nl: 'Reiskosten', en: 'Travel' },
			vatDeductionRule: 'full',
			active: true,
			administrationId: administration,
		},
	})
	expect(made.status(), await made.text()).toBeLessThan(300)
	categoryId = String((await made.json()).id)
})

test.afterAll(async () => {
	if (categoryId) {
		await api
			.delete(`${OBJECTS}/ExpenseCategory/${categoryId}`)
			.catch(() => undefined)
	}
	if (accountId) {
		await api.delete(`${OBJECTS}/Account/${accountId}`).catch(() => undefined)
	}
	await api?.dispose()
})

test.beforeEach(async ({ page }) => {
	await page.setViewportSize({ width: 1600, height: 1000 })
})

// @e2e expense-capture-core::schema-rejects-negative-amount
test('a receipt of EUR -25.00 is refused with a validation message and not stored', async ({
	page,
}) => {
	const number = `RCP-${RUN}-neg`
	await fillReceipt(page, number, '-25', 'nextcloud://files/receipt.jpg')
	const dialog = page.getByRole('dialog').last()
	await dialog.getByRole('button', { name: 'Create', exact: true }).click()
	// Only the amount carries a negative value, so one message is the amount's.
	await expect(dialog.getByText('Minimum value is 0.')).toHaveCount(1, {
		timeout: 30_000,
	})
	expect(await stored(number)).toHaveLength(0)
})

// @e2e expense-capture-core::photo-uri-is-required-before-claim-submission
test('a receipt without a photo is refused and not stored', async ({ page }) => {
	const number = `RCP-${RUN}-nophoto`
	await fillReceipt(page, number, '25', null)
	const dialog = page.getByRole('dialog').last()
	await expect(dialog.getByText('Fill in: Photo URI')).toBeVisible({
		timeout: 30_000,
	})
	await expect(
		dialog.getByRole('button', { name: 'Create', exact: true }),
	).toBeDisabled()
	expect(await stored(number)).toHaveLength(0)
})
