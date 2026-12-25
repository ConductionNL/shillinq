/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A receipt takes its category from the administration's list (REQ-ECM-002):
 * a consultant capturing a EUR 37.50 lunch receipt opens the category field
 * and chooses Maaltijden en representatie from the list of active categories;
 * an inactive category is not offered, and Save stores the category's code.
 *
 * Real OpenRegister records in the admin's active administration; the spec
 * gives its categories codes of their own and removes what it created.
 *
 * Gate-19 @e2e traceability:
 *   @e2e expense-capture-core::capturing-a-lunch-receipt
 *
 * @spec openspec/specs/expense-capture-core/spec.md
 */

import type { APIRequestContext } from '@playwright/test'

import { expect, request, test } from '@playwright/test'

const APP = '/index.php/apps/shillinq'
const OBJECTS = '/index.php/apps/openregister/api/objects/shillinq'
const STAMP = Date.now().toString(36)
const MEALS = `meals-e2e-${STAMP}`
const RETIRED = `retired-e2e-${STAMP}`
const MEALS_NAME = 'Maaltijden en representatie'
const RETIRED_NAME = `Oude categorie ${STAMP}`

let api: APIRequestContext
let administration = ''
let receiptId = ''
const created: Array<{ schema: string; id: string }> = []

/**
 * Create one object and remember it for clean-up.
 *
 * @param schema The schema slug.
 * @param data The object.
 * @return The new object's id.
 */
async function make(schema: string, data: Record<string, unknown>): Promise<string> {
	const res = await api.post(`${OBJECTS}/${schema}`, { data })
	expect(res.status(), await res.text()).toBeLessThan(300)
	const body = await res.json()
	const id = String(body.id ?? body['@self']?.id)
	created.push({ schema, id })
	return id
}

test.setTimeout(120_000)

test.beforeAll(async ({ baseURL }) => {
	const user = process.env.NC_ADMIN_USER ?? 'admin'
	const pass = process.env.NC_ADMIN_PASSWORD ?? 'admin'
	api = await request.newContext({
		baseURL,
		extraHTTPHeaders: {
			Authorization: `Basic ${Buffer.from(`${user}:${pass}`).toString('base64')}`,
			'OCS-APIRequest': 'true',
		},
	})
	const context = await api.get(
		'/index.php/apps/shillinq/api/administrations/context',
	)
	expect(context.status(), await context.text()).toBe(200)
	administration = String((await context.json()).activeAdministrationId ?? '')
	expect(administration, 'the admin has an active administration').not.toBe('')

	// The category account guard wants an expense account in the chart.
	const found = await api.get(
		`${OBJECTS}/Account?accountNumber=4440&administrationId=${administration}&_limit=5`,
	)
	const rows = ((await found.json()).results ?? []) as Array<
		Record<string, unknown>
	>
	if (
		!rows.some(
			(row) =>
				row.accountNumber === '4440'
				&& row.administrationId === administration,
		)
	) {
		await make('Account', {
			accountNumber: '4440',
			name: 'Representatiekosten',
			accountType: 'expenses',
			administrationId: administration,
		})
	}
	for (const [code, name, active] of [
		[MEALS, MEALS_NAME, true],
		[RETIRED, RETIRED_NAME, false],
	] as const) {
		await make('ExpenseCategory', {
			code,
			name: { nl: name, en: name },
			expenseAccount: '4440',
			vatDeductionRule: 'none',
			active,
			administrationId: administration,
		})
	}
	receiptId = await make('Receipt', {
		receiptNumber: `RC-E2E-LUNCH-${STAMP}`,
		photoUri: 'https://example.org/receipt.jpg',
		amount: 37.5,
		currency: 'EUR',
		amountInBaseCurrency: 37.5,
		receiptDate: '2026-03-02',
		vendorName: `Lunch met klant ${STAMP}`,
		// Captured, not yet categorised.
		category: 'uncategorised',
		administrationId: administration,
	})
})

test.afterAll(async () => {
	for (const { schema, id } of created.reverse()) {
		await api.delete(`${OBJECTS}/${schema}/${id}`).catch(() => undefined)
	}
	await api?.dispose()
})

test('the consultant chooses Maaltijden en representatie from the list of active categories, and Save stores it', async ({
	page,
}) => {
	await page.goto(`${APP}/inkoop/receipts/${receiptId}`)
	await expect(page.getByTestId('rc-amount')).toHaveValue(/37[.,]5/, {
		timeout: 30_000,
	})

	const picker = page.getByTestId('rc-category')
	await expect(picker).toBeVisible()
	// The field is a list to choose from, not a free text box.
	await picker.locator('input').click()
	const listbox = page.getByRole('listbox')
	await expect(listbox).toBeVisible()
	await picker.locator('input').fill('Maaltijden')
	// The search highlight splits an option's text into spans: match on text.
	const meals = page.getByRole('option').filter({ hasText: MEALS_NAME })
	await expect(meals).toHaveCount(1)
	// An inactive category is not offered.
	await picker.locator('input').fill(STAMP)
	await expect(meals).toHaveCount(1)
	await expect(
		page.getByRole('option').filter({ hasText: 'Oude categorie' }),
	).toHaveCount(0)
	// Text that names no category offers nothing to keep.
	await picker.locator('input').fill(`Lunch ${STAMP} zzz`)
	await expect(meals).toHaveCount(0)

	await picker.locator('input').fill('Maaltijden')
	await meals.click()
	await expect(picker).toContainText(MEALS_NAME)

	const saved = page.waitForResponse(
		(res) =>
			['PUT', 'PATCH'].includes(res.request().method())
			&& res.url().includes(receiptId),
	)
	await page.getByTestId('rc-save').click()
	expect((await saved).status()).toBeLessThan(300)

	await expect
		.poll(async () => {
			const res = await api.get(`${OBJECTS}/Receipt/${receiptId}`)
			return String((await res.json()).category ?? '')
		})
		.toBe(MEALS)
})
