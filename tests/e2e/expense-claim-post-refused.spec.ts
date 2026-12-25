/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A bookkeeper posts an expense claim from its expense claim page
 * (REQ-ECM-003), against real OpenRegister records in the active
 * administration: a claim whose receipt is left uncategorised, with no
 * confirmed account, is refused with a message that names that receipt, and
 * the claim stays approved with no GL transaction.
 *
 * The Post action comes from the claim's lifecycle (the page's
 * `lifecycleActions`) and sits in the header's More menu.
 *
 * Gate-19 @e2e traceability:
 *   @e2e expense-capture-core::an-uncategorised-receipt-stops-the-post
 *
 * @spec openspec/specs/expense-capture-core/spec.md
 */

import type { APIRequestContext } from '@playwright/test'

import { expect, request, test } from '@playwright/test'

const APP = '/index.php/apps/shillinq'
const OBJECTS = '/index.php/apps/openregister/api/objects/shillinq'
const RUN = Date.now().toString(36)
const RECEIPT_NUMBER = `R-E2E-${RUN}`
const CLAIM_NUMBER = `EC-E2E-${RUN}`

let api: APIRequestContext
let administration = ''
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
 * The stored claim.
 *
 * @return The claim object.
 */
async function storedClaim(): Promise<Record<string, unknown>> {
	const res = await api.get(`${OBJECTS}/ExpenseClaimEntry/${claimId}`)
	expect(res.status(), await res.text()).toBe(200)
	return await res.json()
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

	const receiptId = await make('Receipt', {
		receiptNumber: RECEIPT_NUMBER,
		vendorName: 'Kiosk Centraal',
		amount: 12.5,
		amountInBaseCurrency: 12.5,
		currency: 'EUR',
		receiptDate: '2026-11-03',
		photoUri: 'https://example.org/receipts/kiosk.jpg',
		category: 'uncategorised',
		costCentreCode: 'CC-100',
		administrationId: administration,
	})
	claimId = await make('ExpenseClaimEntry', {
		claimNumber: CLAIM_NUMBER,
		employeeId: 'svries',
		fromDate: '2026-11-01',
		toDate: '2026-11-30',
		totalAmount: 12.5,
		currency: 'EUR',
		receiptIds: [receiptId],
		state: 'approved',
		approvalState: 'approved',
		administrationId: administration,
	})
})

test.afterAll(async () => {
	for (const row of created.reverse()) {
		await api.delete(`${OBJECTS}/${row.schema}/${row.id}`).catch(() => undefined)
	}
	await api?.dispose()
})

// @e2e expense-capture-core::an-uncategorised-receipt-stops-the-post
test('posting a claim with an uncategorised receipt is refused naming that receipt, and the claim stays approved', async ({
	page,
}) => {
	await page.setViewportSize({ width: 1600, height: 1000 })
	await page.goto(`${APP}/inkoop/expense-claims/${claimId}`)
	await expect(page.getByText(CLAIM_NUMBER).first()).toBeVisible({
		timeout: 30_000,
	})

	await page.getByRole('button', { name: 'More' }).click()
	const post = page.getByRole('menuitem', { name: 'Post' })
	await expect(post, 'the claim page offers Post').toBeVisible({ timeout: 15_000 })

	const answered = page.waitForResponse(
		(res) =>
			res.request().method() === 'POST'
			&& new URL(res.url()).pathname.endsWith(
				`/objects/${claimId}/transition`,
			),
	)
	await post.click()
	expect((await answered).status(), 'the server refuses the post').toBe(422)

	const error = page.getByTestId('cn-lifecycle-actions-error')
	await expect(error).toBeVisible()
	await expect(error).toContainText('The expense claim was not posted')
	await expect(error).toContainText(RECEIPT_NUMBER)
	await expect(error).toContainText('no expense category and no confirmed account')

	const claim = await storedClaim()
	expect(claim.state, 'the claim stays approved').toBe('approved')
	expect(claim.glTransactionId ?? null, 'no GL transaction').toBeNull()

	await page.reload()
	await expect(page.getByText(CLAIM_NUMBER).first()).toBeVisible({
		timeout: 30_000,
	})
	await expect(page.getByText('approved').first()).toBeVisible()
})
