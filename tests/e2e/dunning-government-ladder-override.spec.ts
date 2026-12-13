/*
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Playwright e2e: a government customer's dunning ladder override
 * (bookkeeping-credit-control-dunning, REQ-CCD-001).
 *
 * A credit controller configures dunning for a municipality: a
 * KlantLadderOverride on the base ladder with stages on days 0, 30, 60 and 90
 * and the reason "Wet betalingstermijnen overheid — 30-dagensbetaaltermijn".
 * The Customer ladder overrides page lists it for that customer with its
 * reason, and its detail page shows the replacement stages and the reason the
 * audit trail needs.
 *
 * The override is made in the CI seed's administration `ADM-001` for a
 * customer id unique to this run, and removed afterwards.
 *
 * @spec openspec/specs/bookkeeping-credit-control-dunning/spec.md
 *
 * @e2e bookkeeping-credit-control-dunning::overheid-klant-gets-extended-term-ladder-via-override
 */

import { expect, test } from '@playwright/test'

const APP = '/index.php/apps/shillinq'
const OBJECTS = '/index.php/apps/openregister/api/objects/shillinq/KlantLadderOverride'
const HEADERS = { 'OCS-APIRequest': 'true', Accept: 'application/json' }
const REASON = 'Wet betalingstermijnen overheid — 30-dagensbetaaltermijn'
const CUSTOMER = `klant-gemeente-amsterdam-e2e-${Date.now()}`
const STAGE_DAYS = [0, 30, 60, 90]

test.describe('A government customer gets an extended-term ladder via an override', () => {
	let overrideId: string | null = null

	test.beforeAll(async ({ request }) => {
		const made = await request.post(OBJECTS, {
			headers: HEADERS,
			data: {
				customerId: CUSTOMER,
				baseLadderId: 'ladder-zzp-default-2026',
				administrationId: 'ADM-001',
				reason: REASON,
				overrides: {
					stages: STAGE_DAYS.map((days, i) => ({
						nr: i + 1,
						dagenNaVervalDatum: days,
						naam: `Overheid stage ${i + 1}`,
						kanaal: 'EMAIL',
					})),
				},
			},
		})
		expect(made.status(), await made.text()).toBeLessThan(300)
		const saved = await made.json()
		overrideId = String(saved.id ?? saved['@self']?.id)
	})

	test.afterAll(async ({ request }) => {
		if (overrideId !== null) {
			await request.delete(`${OBJECTS}/${overrideId}`, { headers: HEADERS })
		}
	})

	// @e2e bookkeeping-credit-control-dunning::overheid-klant-gets-extended-term-ladder-via-override
	test('the override page shows the 0/30/60/90 stages and the statutory reason', async ({ page }) => {
		await page.goto(`${APP}/bookkeeping/dunning/overrides`)
		const row = page.getByRole('row').filter({ hasText: CUSTOMER })
		await expect(row).toBeVisible({ timeout: 30_000 })
		await expect(row).toContainText(REASON)

		await page.goto(`${APP}/bookkeeping/dunning/overrides/${overrideId}`)
		const main = page.getByRole('main')
		await expect(main.getByText(CUSTOMER).first()).toBeVisible({ timeout: 30_000 })
		await expect(main.getByText(REASON).first()).toBeVisible()
		for (const days of STAGE_DAYS.slice(1)) {
			await expect(main.getByText(new RegExp(`\\b${days}\\b`)).first()).toBeVisible()
		}
		await expect(main.getByText('Overheid stage 4').first()).toBeVisible()
	})
})
