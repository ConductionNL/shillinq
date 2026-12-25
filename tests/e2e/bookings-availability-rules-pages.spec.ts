/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Availability rules: the operator opens the rules list from the Advanced menu
 * and finds each rule with its resource, status and effective dates.
 *
 * Seeds one rule through the OpenRegister API (set-up only) and removes it
 * afterwards.
 *
 * @e2e bookings-availability-rules::operator-opens-the-availability-rules-index
 */

import type { APIRequestContext } from '@playwright/test'

import { expect, request as playwrightRequest, test } from '@playwright/test'
import { resolveBaseURL } from './base-url.ts'

const APP = '/index.php/apps/shillinq'
const OBJECTS = '/index.php/apps/openregister/api/objects/shillinq'
const RUN = Date.now()
const RULE = `E2E-RULE-${RUN}`

test.describe('Availability rules pages', () => {
	let api: APIRequestContext
	let administrationId = ''
	const created: Array<{ schema: string; id: string }> = []

	async function create(
		schema: string,
		data: Record<string, unknown>,
	): Promise<string> {
		const res = await api.post(`${OBJECTS}/${schema}`, { data })
		expect(res.status(), await res.text()).toBeLessThan(300)
		const body = (await res.json()) as {
			id?: string
			'@self'?: { id?: string }
		}
		const id = String(body.id ?? body['@self']?.id ?? '')
		expect(id).not.toBe('')
		created.push({ schema, id })
		return id
	}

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

		await create('AvailabilityRule', {
			administrationId,
			availabilityRuleId: RULE,
			resource: 'e2e-sanne',
			status: 'active',
			effectiveFrom: '2031-01-01',
			effectiveUntil: '2031-12-31',
			description: `E2E weekday rule ${RUN}`,
		})
	})

	test.afterAll(async () => {
		for (const { schema, id } of created.reverse()) {
			await api.delete(`${OBJECTS}/${schema}/${id}`)
		}
		await api.dispose()
	})

	test('the Advanced menu opens the rules list with each rule, its status and dates', async ({
		page,
	}) => {
		await page.setViewportSize({ width: 1600, height: 1200 })
		await page.goto(`${APP}/`)
		const nav = page.getByRole('navigation')
		await nav.getByText('Advanced', { exact: true }).click()
		await nav.getByRole('link', { name: 'Availability Rules' }).click()
		await expect(page).toHaveURL(/\/verkoop\/beschikbaarheidsregels$/)

		const row = page.getByRole('row').filter({ hasText: RULE })
		await expect(row).toBeVisible({ timeout: 30_000 })
		await expect(row).toContainText('e2e-sanne')
		await expect(row).toContainText('active')
		await expect(row).toContainText('2031')
	})
})
