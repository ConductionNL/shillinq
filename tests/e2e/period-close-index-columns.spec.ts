/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Period Close index: the list of fiscal periods shows each period with its
 * identifying columns and its lifecycle state.
 *
 * Seeds one FiscalPeriod through the OpenRegister API (set-up only), then
 * checks what an operator sees in the browser, and removes it again.
 *
 * @e2e bookkeeping-period-close::index-page-lists-periods-with-state
 */

import type { APIRequestContext } from '@playwright/test'

import { expect, request as playwrightRequest, test } from '@playwright/test'
import { resolveBaseURL } from './base-url.ts'

const APP = '/index.php/apps/shillinq'
const OBJECTS = '/index.php/apps/openregister/api/objects/shillinq'
const RUN = Date.now()
const PERIOD_NAME = `E2E close period ${RUN}`

test.describe('Period Close index lists periods with their state', () => {
	test.describe.configure({ mode: 'serial' })

	let api: APIRequestContext
	let periodId = ''
	let administrationId = ''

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
		const res = await api.post(`${OBJECTS}/FiscalPeriod`, {
			data: {
				periodId: `E2E-${RUN}`,
				name: PERIOD_NAME,
				administrationId,
				startDate: '2031-03-01',
				endDate: '2031-03-31',
				fiscalYear: 2031,
				state: 'closing',
			},
		})
		expect(res.status(), await res.text()).toBeLessThan(300)
		const body = (await res.json()) as { id?: string; '@self'?: { id?: string } }
		periodId = String(body.id ?? body['@self']?.id ?? '')
		expect(periodId).not.toBe('')
	})

	test.afterAll(async () => {
		if (periodId) {
			await api.delete(`${OBJECTS}/FiscalPeriod/${periodId}`)
		}
		await api.dispose()
	})

	test('a period appears with its name, dates, fiscal year and state', async ({
		page,
	}) => {
		await page.setViewportSize({ width: 1600, height: 1000 })
		await page.goto(`${APP}/bookkeeping/period-close`)

		const row = page.locator('main tr', { hasText: PERIOD_NAME })
		await expect(row).toBeVisible({ timeout: 30_000 })
		await expect(row).toContainText(`E2E-${RUN}`)
		await expect(row).toContainText('2031')
		await expect(row).toContainText(/closing/i)

		const headers = page.locator('main thead')
		for (const label of [
			/period/i,
			/name/i,
			/start/i,
			/end/i,
			/fiscal year/i,
			/state/i,
		]) {
			await expect(headers).toContainText(label)
		}
	})
})
