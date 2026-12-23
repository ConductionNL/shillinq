/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A bookkeeper sets the business share of a car-cost account from its detail
 * page: a deductible percentage of 70 and a private-share account; the page
 * then shows both (bookkeeping-chart-of-accounts, REQ-DED).
 *
 * The account is written over the OpenRegister object API in the user's
 * active administration and removed afterwards.
 *
 * @e2e bookkeeping-chart-of-accounts::a-sole-trader-sets-the-business-share-of-car-costs
 *
 * @spec openspec/specs/bookkeeping-chart-of-accounts/spec.md
 */

import type { APIRequestContext } from '@playwright/test'

import { expect, request as playwrightRequest, test } from '@playwright/test'
import { resolveBaseURL } from './base-url.ts'

const APP = '/index.php/apps/shillinq'
const OBJECTS = '/index.php/apps/openregister/api/objects/shillinq'
const RUN = Date.now()

test.describe('Business share of an account', () => {
	let api: APIRequestContext
	let accountId = ''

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
		expect(administrationId).not.toBe('')
		const res = await api.post(`${OBJECTS}/Account`, {
			data: {
				accountNumber: `E2E${String(RUN).slice(-5)}`,
				name: `E2E Autokosten ${RUN}`,
				accountType: 'expenses',
				currency: 'EUR',
				lifecycleState: 'active',
				administrationId,
			},
		})
		expect(res.status(), await res.text()).toBeLessThan(300)
		const body = (await res.json()) as { id?: string; '@self'?: { id?: string } }
		accountId = String(body.id ?? body['@self']?.id)
	})

	test.afterAll(async () => {
		await api.delete(`${OBJECTS}/Account/${accountId}`)
		await api.dispose()
	})

	// @e2e bookkeeping-chart-of-accounts::a-sole-trader-sets-the-business-share-of-car-costs
	test('70 percent deductible with a private-share account is saved and shown', async ({
		page,
	}) => {
		await page.goto(`${APP}/chart-of-accounts/${accountId}`)
		await expect(page.locator('main')).toContainText(`E2E Autokosten ${RUN}`, {
			timeout: 30_000,
		})
		await page.getByTestId('cn-detail-page-edit').click()
		const dialog = page.getByRole('dialog')
		await expect(dialog).toBeVisible({ timeout: 15_000 })
		await dialog.locator('#cn-form-deductiblePercentage').fill('70')
		await dialog.locator('#cn-form-privateShareAccountNumber').fill('1810')
		const saved = page.waitForResponse(
			(r) =>
				['PUT', 'PATCH', 'POST'].includes(r.request().method())
				&& r.url().includes(`/Account/${accountId}`),
		)
		await dialog.getByRole('button', { name: /^(Save|Update)/ }).click()
		expect((await saved).status()).toBeLessThan(300)

		await page.goto(`${APP}/chart-of-accounts/${accountId}`)
		const main = page.locator('main')
		await expect(main).toContainText('Deductible percentage', {
			timeout: 30_000,
		})
		await expect(
			main.locator('[id$="-deductiblePercentage-value"]'),
		).toContainText('70')
		await expect(
			main.locator('[id$="-privateShareAccountNumber-value"]'),
		).toContainText('1810')

		const res = await api.get(`${OBJECTS}/Account/${accountId}`)
		const account = (await res.json()) as {
			deductiblePercentage?: number
			privateShareAccountNumber?: string
		}
		expect(Number(account.deductiblePercentage)).toBe(70)
		expect(account.privateShareAccountNumber).toBe('1810')
	})
})
