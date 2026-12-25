/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Expense lines and the submit check, in the browser (expense-capture-core
 * REQ-EC-003, REQ-EC-005 and REQ-EC-007).
 *
 *  - A journey added on the Mileage Log with only its distance and vehicle
 *    gets the 2026 NL car rate (EUR 0.21) and its total (150 x 0.21 = 31.50)
 *    from the register; the form no longer asks for either.
 *  - A journey of 0 km is refused by the form and nothing is stored.
 *  - "Submit for approval" on a claim with no lines, or with a receipt
 *    without a cost centre, is refused on screen and the claim stays a draft.
 *
 * The rate is the CI seed's master data (MileageRate 2026 NL car 0.21); the
 * test pins that value and restores it afterwards.
 *
 * Gate-19 @e2e traceability:
 *   @e2e expense-capture-core::mileage-auto-calculates-total
 *   @e2e expense-capture-core::zero-or-negative-distance-is-rejected
 *   @e2e expense-capture-core::empty-claim-is-rejected
 *   @e2e expense-capture-core::missing-cost-centre-blocks-submission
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
const created: Array<{ schema: string; id: string }> = []
const restore: Array<{ schema: string; id: string; data: Record<string, unknown> }> =
	[]

/**
 * Create one object and remember it for clean-up.
 *
 * @param schema The schema slug.
 * @param data The object.
 * @return The stored object.
 */
async function make(
	schema: string,
	data: Record<string, unknown>,
): Promise<Record<string, unknown>> {
	const res = await api.post(`${OBJECTS}/${schema}`, { data })
	expect(res.status(), await res.text()).toBeLessThan(300)
	const body = await res.json()
	created.push({ schema, id: String(body.id) })
	return body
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
 * Set a master rate to a value for the run, and put it back afterwards.
 *
 * @param schema The rate schema.
 * @param query The query that finds the rate row.
 * @param field The rate field.
 * @param value The value the scenario names.
 */
async function pinRate(
	schema: string,
	query: string,
	field: string,
	value: number,
): Promise<void> {
	const row = (await list(schema, query))[0]
	expect(row, `CONTROL: a ${schema} row for ${query}`).toBeTruthy()
	restore.push({ schema, id: String(row.id), data: { [field]: row[field] } })
	const res = await api.patch(`${OBJECTS}/${schema}/${row.id}`, {
		data: { [field]: value },
	})
	expect(res.status(), await res.text()).toBeLessThan(300)
}

/**
 * A field of the create dialog, by its label.
 *
 * @param page The page.
 * @param key The schema property behind the field.
 */
function input(page: Page, key: string) {
	return page.locator(`#cn-form-${key}`)
}

/**
 * Fire "Submit for approval" from the claim page and wait for the answer.
 *
 * @param page The page.
 * @param claimId The claim.
 * @return The HTTP status of the transition.
 */
async function submitFromPage(page: Page, claimId: string): Promise<number> {
	await page.goto(`${APP}/inkoop/expense-claims/${claimId}`)
	const answered = page.waitForResponse(
		(res) =>
			res.request().method() === 'POST'
			&& new URL(res.url()).pathname.endsWith(
				`/objects/${claimId}/transition`,
			),
	)
	await page.getByRole('button', { name: 'More' }).click({ timeout: 30_000 })
	await page.getByRole('menuitem', { name: 'Submit for approval' }).click()
	return (await answered).status()
}

/**
 * A draft claim, reimbursable, with the given receipts.
 *
 * @param suffix Claim number suffix.
 * @param receiptIds The receipts on the claim.
 * @return The claim id.
 */
async function draftClaim(suffix: string, receiptIds: string[]): Promise<string> {
	const claim = await make('ExpenseClaimEntry', {
		claimNumber: `EC-${suffix}-${RUN}`,
		employeeId: 'admin',
		fromDate: '2026-11-01',
		toDate: '2026-11-30',
		totalAmount: 50,
		currency: 'EUR',
		settlementMode: 'reimbursable',
		receiptIds,
		state: 'draft',
		approvalState: 'pending',
		administrationId: administration,
	})
	return String(claim.id)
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

	await pinRate(
		'MileageRate',
		'fiscalYear=2026&country=NL&vehicleType=car&_limit=5',
		'ratePerKm',
		0.21,
	)
})

test.afterAll(async () => {
	for (const row of restore) {
		await api
			.patch(`${OBJECTS}/${row.schema}/${row.id}`, { data: row.data })
			.catch(() => undefined)
	}
	for (const row of created.reverse()) {
		await api.delete(`${OBJECTS}/${row.schema}/${row.id}`).catch(() => undefined)
	}
	await api?.dispose()
})

test.beforeEach(async ({ page }) => {
	await page.setViewportSize({ width: 1600, height: 1000 })
})

/**
 * Open the Mileage Log's create dialog and fill a journey.
 *
 * @param page The page.
 * @param number The mileage number.
 * @param distance The distance in km.
 */
async function fillJourney(
	page: Page,
	number: string,
	distance: string,
): Promise<void> {
	await page.goto(`${APP}/inkoop/mileage-log`)
	await page
		.getByRole('button', { name: 'Add Mileage Entry' })
		.click({ timeout: 30_000 })
	await input(page, 'mileageNumber').fill(number)
	await input(page, 'journeyDate').fill('2026-11-05')
	await input(page, 'fromLocation').fill('Utrecht')
	await input(page, 'toLocation').fill('Zwolle')
	await input(page, 'distance').fill(distance)
	await input(page, 'administrationId').fill(administration)
	await input(page, 'vehicleType').click()
	await page.getByRole('option', { name: 'car', exact: true }).click()
}

// @e2e expense-capture-core::mileage-auto-calculates-total
test('a journey of 150 km by car gets the 0.21 rate and a total of 31.50 without typing either', async ({
	page,
}) => {
	const number = `MLG-${RUN}-150`
	await fillJourney(page, number, '150')
	const saved = page.waitForResponse(
		(res) =>
			res.request().method() === 'POST'
			&& new URL(res.url()).pathname.endsWith(
				'/objects/shillinq/MileageEntry',
			),
	)
	await page
		.getByRole('dialog')
		.last()
		.getByRole('button', { name: 'Create', exact: true })
		.click()
	const response = await saved
	expect(response.status(), await response.text()).toBeLessThan(300)
	created.push({ schema: 'MileageEntry', id: String((await response.json()).id) })

	const row = page.getByRole('row').filter({ hasText: number })
	await expect(row).toBeVisible({ timeout: 30_000 })
	await expect(row).toContainText('0.21')
	await expect(row).toContainText('31.5')
})

// @e2e expense-capture-core::zero-or-negative-distance-is-rejected
test('a journey of 0 km is refused and not stored', async ({ page }) => {
	const number = `MLG-${RUN}-0`
	await fillJourney(page, number, '0')
	await page
		.getByRole('dialog')
		.last()
		.getByRole('button', { name: 'Create', exact: true })
		.click()
	await expect(
		page
			.getByRole('dialog')
			.last()
			.getByText(
				"Property 'distance' failed validation for rule 'exclusiveMinimum'.",
				{ exact: false },
			)
			.first(),
	).toBeVisible({ timeout: 15_000 })
	expect(
		await list('MileageEntry', `mileageNumber=${number}&_limit=5`),
		'nothing is stored',
	).toHaveLength(0)
})

// @e2e expense-capture-core::empty-claim-is-rejected
test('submitting a claim without lines is refused and it stays a draft', async ({
	page,
}) => {
	const claimId = await draftClaim('EMPTY', [])
	expect(await submitFromPage(page, claimId), 'the step is refused').toBe(422)
	await expect(
		page
			.getByText(
				'The claim cannot be submitted: it needs at least one line and every line needs a cost centre.',
			)
			.first(),
	).toBeVisible({ timeout: 15_000 })
	const stored = await (
		await api.get(`${OBJECTS}/ExpenseClaimEntry/${claimId}`)
	).json()
	expect(stored.state).toBe('draft')
})

// @e2e expense-capture-core::missing-cost-centre-blocks-submission
test('submitting a claim whose receipt has no cost centre is refused and it stays a draft', async ({
	page,
}) => {
	const receipt = await make('Receipt', {
		receiptNumber: `R-NOCC-${RUN}`,
		vendorName: 'NS',
		amount: 50,
		amountInBaseCurrency: 50,
		currency: 'EUR',
		receiptDate: '2026-11-03',
		photoUri: 'https://example.org/receipts/ns.jpg',
		category: 'travel',
		administrationId: administration,
	})
	const claimId = await draftClaim('NOCC', [String(receipt.id)])
	expect(await submitFromPage(page, claimId), 'the step is refused').toBe(422)
	await expect(
		page
			.getByText(
				'The claim cannot be submitted: it needs at least one line and every line needs a cost centre.',
			)
			.first(),
	).toBeVisible({ timeout: 15_000 })
	const stored = await (
		await api.get(`${OBJECTS}/ExpenseClaimEntry/${claimId}`)
	).json()
	expect(stored.state).toBe('draft')
})
