/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A bookkeeper sets the expense account of an expense category on its page
 * (REQ-ECM-001), against real OpenRegister records: an expense account is
 * saved and shows with its name on the Expense categories list; a balance
 * sheet account is refused with the guard's message and the stored account is
 * kept.
 *
 * The list is scoped to the active administration (REQ-LMA-002), so the
 * records live in the admin's active administration. Chart accounts that are
 * already there are reused; whatever the spec creates (a category with a code
 * of its own, missing accounts) is removed afterwards.
 *
 * Gate-19 @e2e traceability:
 *   @e2e expense-capture-core::a-bookkeeper-maps-software-subscriptions
 *   @e2e expense-capture-core::a-balance-sheet-account-is-refused
 *
 * @spec openspec/specs/expense-capture-core/spec.md
 */

import type { APIRequestContext, Page } from '@playwright/test'

import { expect, request, test } from '@playwright/test'

const APP = '/index.php/apps/shillinq'
const OBJECTS = '/index.php/apps/openregister/api/objects/shillinq'
const CODE = `software-e2e-${Date.now().toString(36)}`
const CATEGORY_NAME = 'Software en abonnementen'

let api: APIRequestContext
const created: Array<{ schema: string; id: string }> = []
let categoryId = ''
let administration = ''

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
	const id = String((await res.json()).id)
	created.push({ schema, id })
	return id
}

/**
 * Use the administration's account with this number, or create it.
 *
 * @param number The account number.
 * @param name The account name when it has to be created.
 * @param accountType The type the account must have.
 */
async function account(
	number: string,
	name: string,
	accountType: string,
): Promise<void> {
	const res = await api.get(
		`${OBJECTS}/Account?accountNumber=${number}&administrationId=${administration}&_limit=5`,
	)
	expect(res.status(), await res.text()).toBe(200)
	const rows = ((await res.json()).results ?? []) as Array<Record<string, unknown>>
	const found = rows.find(
		(row) =>
			row.accountNumber === number && row.administrationId === administration,
	)
	if (found) {
		expect(
			found.accountType,
			`CONTROL: account ${number} is of type ${accountType}`,
		).toBe(accountType)
		return
	}
	await make('Account', {
		accountNumber: number,
		name,
		accountType,
		administrationId: administration,
	})
}

/**
 * The stored expense account of the category.
 *
 * @return The account number.
 */
async function storedAccount(): Promise<string> {
	const res = await api.get(`${OBJECTS}/ExpenseCategory/${categoryId}`)
	expect(res.status(), await res.text()).toBe(200)
	return String((await res.json()).expenseAccount ?? '')
}

/**
 * Open the category's page and its Edit dialog, and put a number in Expense account.
 *
 * @param page The page.
 * @param account The account number to enter.
 * @return The dialog.
 */
async function enterAccount(page: Page, account: string) {
	await page.goto(`${APP}/expense-categories/${categoryId}`)
	await expect(page.getByRole('heading', { name: CATEGORY_NAME })).toBeVisible({
		timeout: 30_000,
	})
	await page.getByTestId('cn-detail-page-edit').click()
	const dialog = page.getByRole('dialog').last()
	const field = dialog.getByLabel(/Expense account/i).first()
	await expect(field).toBeVisible()
	await field.fill(account)
	return dialog
}

test.describe.configure({ mode: 'serial' })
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
	// The administration's chart: two expense accounts and a bank account.
	await account('4999', 'Overige algemene kosten', 'expenses')
	await account('4340', 'Software en SaaS-abonnementen', 'expenses')
	await account('1100', 'Vorderingen', 'assets')
	categoryId = await make('ExpenseCategory', {
		code: CODE,
		name: { nl: CATEGORY_NAME, en: 'Software and subscriptions' },
		expenseAccount: '4999',
		vatDeductionRule: 'full',
		active: true,
		administrationId: administration,
	})
})

test.afterAll(async () => {
	for (const { schema, id } of created.reverse()) {
		await api.delete(`${OBJECTS}/${schema}/${id}`).catch(() => undefined)
	}
	await api?.dispose()
})

test('a bookkeeper sets Software en abonnementen to 4340 and the list shows 4340 Software en SaaS-abonnementen', async ({
	page,
}) => {
	const dialog = await enterAccount(page, '4340')
	const saved = page.waitForResponse(
		(res) =>
			['PUT', 'PATCH'].includes(res.request().method())
			&& res.url().includes(`/ExpenseCategory/${categoryId}`),
	)
	await dialog.getByRole('button', { name: /^Save/ }).click()
	expect((await saved).status()).toBeLessThan(300)
	await expect.poll(storedAccount).toBe('4340')

	await page.goto(`${APP}/expense-categories`)
	const row = page.getByRole('row').filter({ hasText: CODE })
	await expect(row).toHaveCount(1, { timeout: 30_000 })
	await expect(row).toContainText(CATEGORY_NAME)
	await expect(row).toContainText('4340 Software en SaaS-abonnementen')
})

test('setting the category to balance sheet account 1100 is refused with the not-an-expense-account message', async ({
	page,
}) => {
	const before = await storedAccount()
	expect(before, 'CONTROL: the category holds an expense account').toBe('4340')

	const dialog = await enterAccount(page, '1100')
	const refused = page.waitForResponse(
		(res) =>
			['PUT', 'PATCH'].includes(res.request().method())
			&& res.url().includes(`/ExpenseCategory/${categoryId}`),
	)
	await dialog.getByRole('button', { name: /^Save/ }).click()
	expect((await refused).status()).toBe(422)

	await expect(
		dialog.getByText(/Account 1100 .* is not an expense account/),
	).toBeVisible()
	expect(await storedAccount(), 'nothing is stored').toBe('4340')
})
