/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * AR invoice page: a draft invoice cannot be sent, and the page says why.
 *
 * Creates a draft invoice through the OpenRegister API (set-up only), opens its
 * page as a bookkeeper would, and removes it again. The page's send action is
 * the one the spec calls "Send by email": it mails the invoice for a customer
 * whose delivery method is email, so that is the action checked.
 *
 * @e2e bookkeeping-accounts-receivable-core::a-draft-invoice-cannot-be-sent
 */

import type { APIRequestContext } from '@playwright/test'

import { expect, request as playwrightRequest, test } from '@playwright/test'
import { resolveBaseURL } from './base-url.ts'

const APP = '/index.php/apps/shillinq'
const OBJECTS = '/index.php/apps/openregister/api/objects/shillinq'
const RUN = Date.now()

test.describe('A draft AR invoice cannot be sent', () => {
	test.describe.configure({ mode: 'serial' })

	let api: APIRequestContext
	let invoiceId = ''

	test.beforeAll(async () => {
		api = await playwrightRequest.newContext({
			baseURL: resolveBaseURL(),
			httpCredentials: {
				username: process.env.NC_ADMIN_USER ?? 'admin',
				password: process.env.NC_ADMIN_PASS ?? 'admin',
				send: 'always',
			},
			extraHTTPHeaders: { 'OCS-APIRequest': 'true' },
		})
		const ctx = await api.get(`${APP}/api/administrations/context`)
		expect(ctx.ok(), 'the administration context answers').toBe(true)
		const administrationId = String(
			((await ctx.json()) as { activeAdministrationId?: string })
				.activeAdministrationId ?? '',
		)
		expect(
			administrationId,
			'the suite user has an active administration',
		).not.toBe('')

		const customers = await api.get(`${OBJECTS}/CustomerMaster?_limit=1`)
		expect(customers.ok(), 'the customer list answers').toBe(true)
		const customer = (
			(await customers.json()) as { results: Array<{ id: string }> }
		).results[0]
		expect(customer, 'the seed provides a customer').toBeTruthy()

		const res = await api.post(`${OBJECTS}/ARInvoice`, {
			data: {
				invoiceNumber: `E2E-${RUN}`,
				customerId: customer.id,
				administrationId,
				periodId: '2031-03',
				invoiceDate: '2031-03-01',
				dueDate: '2031-03-31',
				netAmount: 100,
				grossAmount: 121,
				lifecycleState: 'draft',
			},
		})
		expect(res.status(), await res.text()).toBeLessThan(300)
		const body = (await res.json()) as { id?: string; '@self'?: { id?: string } }
		invoiceId = String(body.id ?? body['@self']?.id ?? '')
		expect(invoiceId).not.toBe('')
	})

	test.afterAll(async () => {
		if (invoiceId) {
			await api.delete(`${OBJECTS}/ARInvoice/${invoiceId}`)
		}
		await api.dispose()
	})

	test('the send action is disabled and the page states that only an issued invoice can be sent', async ({
		page,
	}) => {
		await page.setViewportSize({ width: 1600, height: 1200 })
		await page.goto(`${APP}/bookkeeping/accounts-receivable/${invoiceId}`)

		const send = page.getByTestId('ar-invoice-send')
		await expect(send).toBeVisible({ timeout: 30_000 })
		await expect(send).toBeDisabled()
		await expect(
			page.getByTestId('ar-invoice-send-disabled-reason'),
		).toContainText('Only an issued invoice can be sent.')
	})
})
