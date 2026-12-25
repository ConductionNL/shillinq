/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Submitting a claim is checked against the spending policy, in the browser
 * (expense-capture-core REQ-ECM-004).
 *
 *  - A claim whose hotel night is within the policy limit (EUR 120 against
 *    EUR 150 per night) goes on without the approval step: the Expense Claims
 *    list shows it submitted with approval "not-required", and the "Awaiting
 *    approval" chip does not list it.
 *  - CONTROL, same policy: a EUR 210 night is held (approval "pending",
 *    listed under "Awaiting approval"), so the check above can fail.
 *
 * Not covered here: "the line shows the EUR 150 limit". No page shows
 * categoryLimitExceedances yet, so that half of the over-limit scenario
 * stays uncovered.
 *
 * Gate-19 @e2e traceability:
 *   @e2e expense-capture-core::a-claim-within-the-limits-goes-on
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
let policyId = ''
const created: Array<{ schema: string; id: string }> = []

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
	let res = await api.post(`${OBJECTS}/${schema}`, { data })
	// A busy database (503) is a retry, not an answer: the CI sqlite runs show it under load.
	for (let attempt = 0; attempt < 3 && res.status() === 503; attempt++) {
		await new Promise((done) => setTimeout(done, 1500))
		res = await api.post(`${OBJECTS}/${schema}`, { data })
	}
	expect(res.status(), await res.text()).toBeLessThan(300)
	const body = await res.json()
	created.push({ schema, id: String(body.id) })
	return body
}

/**
 * A draft claim with one hotel receipt of the given amount for one night.
 *
 * @param suffix Claim number suffix.
 * @param amount The hotel night in EUR.
 * @return The claim number and id.
 */
async function claimWithHotelNight(
	suffix: string,
	amount: number,
): Promise<{ number: string; id: string }> {
	const receipt = await make('Receipt', {
		receiptNumber: `R-${suffix}-${RUN}`,
		vendorName: 'Hotel Utrecht',
		amount,
		amountInBaseCurrency: amount,
		currency: 'EUR',
		receiptDate: '2026-11-03',
		photoUri: 'https://example.org/receipts/hotel.jpg',
		category: `hotel-${RUN}`,
		nights: 1,
		costCentreCode: 'CC-100',
		administrationId: administration,
	})
	const number = `EC-${suffix}-${RUN}`
	const claim = await make('ExpenseClaimEntry', {
		claimNumber: number,
		employeeId: 'admin',
		fromDate: '2026-11-01',
		toDate: '2026-11-30',
		totalAmount: amount,
		currency: 'EUR',
		settlementMode: 'reimbursable',
		receiptIds: [String(receipt.id)],
		reimbursementPolicyId: policyId,
		state: 'draft',
		approvalState: 'not-required',
		administrationId: administration,
	})
	return { number, id: String(claim.id) }
}

/**
 * Submit a claim from its page and wait for the answer.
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
 * The claim's row on the Expense Claims list, found through the search box.
 *
 * @param page The page.
 * @param number The claim number.
 */
async function rowOf(page: Page, number: string) {
	await page.goto(`${APP}/inkoop/expense-claims`)
	await page.getByRole('searchbox').first().fill(number)
	const row = page.getByRole('row').filter({ hasText: number })
	await expect(row).toHaveCount(1, { timeout: 20_000 })
	return row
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

	policyId = `POL-${RUN}`
	await make('ReimbursementPolicy', {
		policyId,
		name: `Limits ${RUN}`,
		administrationId: administration,
		categoryLimits: [{ category: `hotel-${RUN}`, limit: 150, per: 'night' }],
	})
})

test.afterAll(async () => {
	for (const row of created.reverse()) {
		await api.delete(`${OBJECTS}/${row.schema}/${row.id}`).catch(() => undefined)
	}
	await api?.dispose()
})

test.beforeEach(async ({ page }) => {
	await page.setViewportSize({ width: 1600, height: 1000 })
})

// @e2e expense-capture-core::a-claim-within-the-limits-goes-on
test('a claim within the limits goes on without the approval step, a claim over the limit waits', async ({
	page,
}) => {
	const over = await claimWithHotelNight('OVER', 210)
	expect(
		await submitFromPage(page, over.id),
		'the submit is accepted',
	).toBeLessThan(300)
	const overRow = await rowOf(page, over.number)
	await expect(overRow).toContainText('pending')

	const within = await claimWithHotelNight('WITHIN', 120)
	expect(
		await submitFromPage(page, within.id),
		'the submit is accepted',
	).toBeLessThan(300)
	const withinRow = await rowOf(page, within.number)
	await expect(withinRow).toContainText('submitted')
	await expect(withinRow).toContainText('not-required')
	await expect(withinRow).not.toContainText('pending')

	await page.goto(`${APP}/inkoop/expense-claims`)
	await page.getByRole('button', { name: /Awaiting approval/ }).click()
	await page.getByRole('searchbox').first().fill(`-${RUN}`)
	await expect(page.getByRole('row').filter({ hasText: over.number })).toHaveCount(
		1,
		{
			timeout: 20_000,
		},
	)
	await expect(
		page.getByRole('row').filter({ hasText: within.number }),
	).toHaveCount(0)
})
