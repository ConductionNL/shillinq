/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A bookkeeper posts an approved expense claim from its expense claim page
 * (REQ-ECM-003), against real OpenRegister records in the active
 * administration, and reads the posted transaction on its General Ledger
 * page: each receipt debits its category's account (net of deductible VAT,
 * which goes to VAT receivable), the mileage debits the administration's
 * mileage account, and the expense-payable account takes the total.
 *
 * GIVEN, as the scenario states it: a train receipt of EUR 42.80 with
 * EUR 3.53 VAT in a public-transport category on 4510 (VAT deducted), a lunch
 * of EUR 37.50 in a meals category on 4440 (VAT not deducted), 86 km at
 * EUR 0.23 (the 2026 NL car rate is set to 0.23 for the run and put back),
 * the administration's mileage account 4530 and expense-payable account 2200
 * (put back afterwards). Accounts the chart lacks are created and removed.
 *
 * Gate-19 @e2e traceability:
 *   @e2e expense-capture-core::a-claim-posts-itself
 *
 * @spec openspec/specs/expense-capture-core/spec.md
 */

import type { APIRequestContext } from '@playwright/test'

import { expect, request, test } from '@playwright/test'

const APP = '/index.php/apps/shillinq'
const OBJECTS = '/index.php/apps/openregister/api/objects/shillinq'
const RUN = Date.now().toString(36)
const CLAIM_NUMBER = `EC-E2E-${RUN}`

let api: APIRequestContext
let administration = ''
let administrationUuid = ''
let settingsBefore: Record<string, unknown> = {}
let rateId = ''
let rateBefore: number | null = null
const created: Array<{ schema: string; id: string }> = []
let claimId = ''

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
 * The rows of a schema matching a query.
 *
 * @param schema The schema slug.
 * @param query The query string.
 * @return The rows.
 */
async function list(
	schema: string,
	query: string,
): Promise<Array<Record<string, unknown>>> {
	const res = await api.get(`${OBJECTS}/${schema}?${query}`)
	expect(res.status(), await res.text()).toBe(200)
	return ((await res.json()).results ?? []) as Array<Record<string, unknown>>
}

/**
 * Use the administration's expense account with this number, or create it.
 *
 * @param number The account number.
 * @param name The name when it has to be created.
 */
async function expenseAccount(number: string, name: string): Promise<void> {
	const found = (
		await list(
			'Account',
			`accountNumber=${number}&administrationId=${administration}&_limit=5`,
		)
	).find(
		(row) =>
			row.accountNumber === number && row.administrationId === administration,
	)
	if (found) {
		return
	}
	await make('Account', {
		accountNumber: number,
		name,
		accountType: 'expenses',
		administrationId: administration,
	})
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

	const adm = (
		await list('Administration', `administrationCode=${administration}&_limit=5`)
	).find((row) => row.administrationCode === administration)
	expect(adm, 'CONTROL: the active administration is a record').toBeTruthy()
	administrationUuid = String(adm!.id)
	settingsBefore = {
		mileageAccount: adm!.mileageAccount ?? null,
		expensePayableAccount: adm!.expensePayableAccount ?? null,
	}
	const set = await api.patch(`${OBJECTS}/Administration/${administrationUuid}`, {
		data: { mileageAccount: '4530', expensePayableAccount: '2200' },
	})
	expect(set.status(), await set.text()).toBeLessThan(300)

	const rate = (
		await list(
			'MileageRate',
			'fiscalYear=2026&country=NL&vehicleType=car&_limit=5',
		)
	)[0]
	expect(rate, 'CONTROL: a 2026 NL car mileage rate').toBeTruthy()
	rateId = String(rate.id)
	rateBefore = Number(rate.ratePerKm)
	const rated = await api.patch(`${OBJECTS}/MileageRate/${rateId}`, {
		data: { ratePerKm: 0.23 },
	})
	expect(rated.status(), await rated.text()).toBeLessThan(300)

	await expenseAccount('4510', 'Reiskosten openbaar vervoer')
	await expenseAccount('4440', 'Representatiekosten')
	await expenseAccount('4530', 'Kilometervergoeding')

	const transport = `ov-${RUN}`
	const meals = `maaltijden-${RUN}`
	await make('ExpenseCategory', {
		code: transport,
		name: { nl: 'Openbaar vervoer', en: 'Public transport' },
		expenseAccount: '4510',
		vatDeductionRule: 'full',
		active: true,
		administrationId: administration,
	})
	await make('ExpenseCategory', {
		code: meals,
		name: { nl: 'Maaltijden en representatie', en: 'Meals and entertainment' },
		expenseAccount: '4440',
		vatDeductionRule: 'none',
		active: true,
		administrationId: administration,
	})

	const train = await make('Receipt', {
		receiptNumber: `R-TRAIN-${RUN}`,
		vendorName: 'NS',
		amount: 42.8,
		amountInBaseCurrency: 42.8,
		vatAmount: 3.53,
		currency: 'EUR',
		receiptDate: '2026-11-03',
		photoUri: 'https://example.org/receipts/ns.jpg',
		category: transport,
		costCentreCode: 'CC-100',
		administrationId: administration,
	})
	const lunch = await make('Receipt', {
		receiptNumber: `R-LUNCH-${RUN}`,
		vendorName: 'Brasserie',
		amount: 37.5,
		amountInBaseCurrency: 37.5,
		vatAmount: 3.1,
		currency: 'EUR',
		receiptDate: '2026-11-04',
		photoUri: 'https://example.org/receipts/lunch.jpg',
		category: meals,
		costCentreCode: 'CC-100',
		administrationId: administration,
	})
	const mileage = await make('MileageEntry', {
		mileageNumber: `M-${RUN}`,
		journeyDate: '2026-11-05',
		distance: 86,
		vehicleType: 'car',
		ratePerKm: 0.23,
		totalAmount: 19.78,
		fromLocation: 'Utrecht',
		toLocation: 'Zwolle',
		purpose: 'Klantbezoek',
		costCentreCode: 'CC-100',
		administrationId: administration,
	})
	claimId = await make('ExpenseClaimEntry', {
		claimNumber: CLAIM_NUMBER,
		employeeId: 'svries',
		fromDate: '2026-11-01',
		toDate: '2026-11-30',
		totalAmount: 100.08,
		currency: 'EUR',
		receiptIds: [train, lunch],
		mileageIds: [mileage],
		state: 'approved',
		approvalState: 'approved',
		administrationId: administration,
	})
})

test.afterAll(async () => {
	if (administrationUuid !== '') {
		await api
			.patch(`${OBJECTS}/Administration/${administrationUuid}`, {
				data: settingsBefore,
			})
			.catch(() => undefined)
	}
	if (rateId !== '' && rateBefore !== null) {
		await api
			.patch(`${OBJECTS}/MileageRate/${rateId}`, {
				data: { ratePerKm: rateBefore },
			})
			.catch(() => undefined)
	}
	for (const row of created.reverse()) {
		await api.delete(`${OBJECTS}/${row.schema}/${row.id}`).catch(() => undefined)
	}
	await api?.dispose()
})

// @e2e expense-capture-core::a-claim-posts-itself
test('posting an approved claim books each line to its account and credits the total to expense payable', async ({
	page,
}) => {
	await page.setViewportSize({ width: 1600, height: 1000 })
	await page.goto(`${APP}/inkoop/expense-claims/${claimId}`)
	await expect(page.getByText(CLAIM_NUMBER).first()).toBeVisible({
		timeout: 30_000,
	})

	await page.getByRole('button', { name: 'More' }).click()
	const answered = page.waitForResponse(
		(res) =>
			res.request().method() === 'POST'
			&& new URL(res.url()).pathname.endsWith(
				`/objects/${claimId}/transition`,
			),
	)
	await page.getByRole('menuitem', { name: 'Post' }).click()
	const response = await answered
	expect(response.status(), await response.text()).toBe(200)
	await expect(page.getByTestId('cn-lifecycle-actions-error')).toHaveCount(0)

	const claim = await api.get(`${OBJECTS}/ExpenseClaimEntry/${claimId}`)
	const stored = await claim.json()
	expect(stored.state).toBe('posted')
	const transaction = String(stored.glTransactionId ?? '')
	expect(transaction, 'the claim links its GL transaction').not.toBe('')

	await page.goto(`${APP}/general-ledger/${transaction}`)
	await expect(page.getByText(CLAIM_NUMBER).first()).toBeVisible({
		timeout: 30_000,
	})
	const lines = page.getByRole('row').filter({ hasText: /€/ })
	await expect(lines).toHaveCount(5, { timeout: 30_000 })

	// Account, Debit, Credit per booked line.
	const booked = await expect.poll(
		async () => {
			const rows = await lines.all()
			const read: string[] = []
			for (const row of rows) {
				const cells = (await row.getByRole('cell').allInnerTexts()).map(
					(c) => c.replace(/\s+/g, ' ').trim(),
				)
				read.push(`${cells[0].split(' ')[0]} D:${cells[1]} C:${cells[2]}`)
			}
			return read.sort()
		},
		{ timeout: 15_000 },
	)
	await booked.toEqual([
		'1230 D:€ 3,53 C:',
		'2200 D: C:€ 100,08',
		'4440 D:€ 37,50 C:',
		'4510 D:€ 39,27 C:',
		'4530 D:€ 19,78 C:',
	])
})
