/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Cancellation policies: an admin opens the page from the Advanced menu, sees every
 * policy with its name, minimum notice and no-show fee.
 *
 * Seeds one policy through the OpenRegister API (set-up only) and removes
 * everything it created afterwards.
 *
 * @e2e bookings-cancellation-rules::admin-navigates-to-cancellation-policies
 * @e2e bookings-cancellation-rules::list-all-policies
 */

import type { APIRequestContext } from '@playwright/test'

import { expect, request as playwrightRequest, test } from '@playwright/test'
import { resolveBaseURL } from './base-url.ts'

const APP = '/index.php/apps/shillinq'
const OBJECTS = '/index.php/apps/openregister/api/objects/shillinq'
const RUN = Date.now()
const SEEDED_NAME = `E2E Yoga policy ${RUN}`

test.describe('Cancellation policies page', () => {
	test.describe.configure({ mode: 'serial' })

	let api: APIRequestContext
	let administrationId = ''
	const ids: string[] = []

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

		const res = await api.post(`${OBJECTS}/CancellationPolicy`, {
			data: {
				policyId: `E2E-YOGA-${RUN}`,
				name: SEEDED_NAME,
				minNoticeDays: 2,
				rescheduleWindowDays: 7,
				lateFeeBrackets: [
					{ daysBeforeStart: 0, feeType: 'percentage', feeAmount: 20 },
				],
				noShowFee: 1500,
				refundPolicy: 'card_reversal',
				lifecycleState: 'active',
				administrationId,
			},
		})
		expect(res.status(), await res.text()).toBeLessThan(300)
		const body = (await res.json()) as { id?: string; '@self'?: { id?: string } }
		ids.push(String(body.id ?? body['@self']?.id ?? ''))
		expect(ids[0]).not.toBe('')
	})

	test.afterAll(async () => {
		for (const id of ids) {
			if (id) {
				await api.delete(`${OBJECTS}/CancellationPolicy/${id}`)
			}
		}
		await api.dispose()
	})

	test('the Advanced menu opens the cancellation policy page', async ({
		page,
	}) => {
		await page.setViewportSize({ width: 1600, height: 1200 })
		await page.goto(`${APP}/`)
		const nav = page.getByRole('navigation')
		await nav.getByText('Advanced', { exact: true }).click()
		await nav.getByRole('link', { name: 'Cancellation policy' }).click()
		await expect(page).toHaveURL(/\/verkoop\/annuleringsbeleid$/)
		await expect(
			page.getByRole('button', { name: 'Add Cancellation Policy' }),
		).toBeVisible({ timeout: 30_000 })
	})

	test('the list shows the policy name, minimum notice and no-show fee', async ({
		page,
	}) => {
		await page.setViewportSize({ width: 1600, height: 1200 })
		await page.goto(`${APP}/verkoop/annuleringsbeleid`)
		for (const header of ['Name', 'Min. notice (days)', 'No-show fee']) {
			await expect(
				page.getByRole('columnheader', { name: header }),
			).toBeVisible({ timeout: 30_000 })
		}
		const row = page.getByRole('row').filter({ hasText: SEEDED_NAME })
		await expect(row).toBeVisible()
		await expect(row.getByRole('cell', { name: '2', exact: true })).toBeVisible()
		await expect(
			row.getByRole('cell', { name: '1,500', exact: true }),
		).toBeVisible()
		await expect(row).toContainText('active')
	})
})
