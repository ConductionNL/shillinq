/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Customers list: every column the list names shows a value for every customer.
 *
 * Creates three customers through the OpenRegister API (set-up only), opens the
 * Customers page and reads each customer's row, then removes them again.
 *
 * @e2e bookkeeping-accounts-receivable-core::a-bookkeeper-scans-the-customer-list
 */

import type { APIRequestContext } from '@playwright/test'

import { expect, request as playwrightRequest, test } from '@playwright/test'
import { resolveBaseURL } from './base-url.ts'

const APP = '/index.php/apps/shillinq'
const OBJECTS = '/index.php/apps/openregister/api/objects/shillinq'
const RUN = Date.now()

const CUSTOMERS = [
	{
		suffix: 'A',
		name: 'Bakkerij De Korenaar',
		term: 14,
		delivery: 'email',
		limit: 5000,
	},
	{
		suffix: 'B',
		name: 'Stichting Buurthuis De Linde',
		term: 30,
		delivery: 'post',
		limit: 1250,
	},
	{
		suffix: 'C',
		name: 'Gemeente Voorbeeld',
		term: 60,
		delivery: 'email',
		limit: 25000,
	},
]

test.describe('Customers list shows a value in every column', () => {
	test.describe.configure({ mode: 'serial' })

	let api: APIRequestContext
	let administrationId = ''
	const created: string[] = []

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
		administrationId = String(
			((await ctx.json()) as { activeAdministrationId?: string })
				.activeAdministrationId ?? '',
		)
		expect(
			administrationId,
			'the suite user has an active administration',
		).not.toBe('')

		for (const c of CUSTOMERS) {
			const res = await api.post(`${OBJECTS}/CustomerMaster`, {
				data: {
					customerId: `E2E-${RUN}-${c.suffix}`,
					legalName: `${c.name} ${RUN}`,
					email: `facturen-${c.suffix.toLowerCase()}@e2e.example`,
					paymentTermDays: c.term,
					deliveryMethod: c.delivery,
					creditLimit: c.limit,
					lifecycleState: 'active',
					administrationId,
				},
			})
			expect(res.status(), await res.text()).toBeLessThan(300)
			const body = (await res.json()) as {
				id?: string
				'@self'?: { id?: string }
			}
			created.push(String(body.id ?? body['@self']?.id ?? ''))
		}
	})

	test.afterAll(async () => {
		for (const id of created) {
			if (id) {
				await api.delete(`${OBJECTS}/CustomerMaster/${id}`)
			}
		}
		await api.dispose()
	})

	test('each customer row carries its code, name, term, delivery, limit and status', async ({
		page,
	}) => {
		await page.setViewportSize({ width: 1800, height: 1000 })
		await page.goto(`${APP}/bookkeeping/customers`)

		const headers = page.locator('main thead')
		await expect(headers).toBeVisible({ timeout: 30_000 })
		for (const label of [
			'Code',
			'Name',
			'Payment term',
			'Delivery method',
			'Credit limit',
			'Status',
		]) {
			await expect(headers).toContainText(label)
		}

		for (const c of CUSTOMERS) {
			const row = page.locator('main tbody tr', {
				hasText: `E2E-${RUN}-${c.suffix}`,
			})
			await expect(row).toBeVisible({ timeout: 30_000 })
			await expect(row).toContainText(`${c.name} ${RUN}`)
			await expect(row).toContainText(String(c.term))
			await expect(row).toContainText(c.delivery)
			await expect(row).toContainText(/active/i)

			// No data cell stands empty: every cell shows text, not a bare placeholder.
			const cells = await row.locator('td').allInnerTexts()
			const filled = cells
				.map((t) => t.trim())
				.filter((t) => t !== '' && t !== '—' && t !== '-')
			expect(
				filled.length,
				`${c.name}: cells ${JSON.stringify(cells)}`,
			).toBeGreaterThanOrEqual(6)
		}
	})
})
