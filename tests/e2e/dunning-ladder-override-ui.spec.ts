/*
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Playwright e2e: the dunning ladder and customer-override forms
 * (bookkeeping-credit-control-dunning, REQ-CCD-001).
 *
 *   1. the Dunning Ladders form names the fields it still needs (Klant Groep,
 *      Naam, Stages) and keeps Create off until they are given;
 *   2. the Customer ladder overrides form does the same for Base Ladder ID,
 *      Klant ID and Reden, so an override cannot be saved without its reason;
 *   3. an override with its reason is created from the form, appears in the
 *      list and its detail page shows the reason, which is the audit text the
 *      "Overheid klant" scenario asks for.
 *
 * The override of step 3 is removed again afterwards through the register API.

 * Step 3 is test.fixme: the form has no field for the register's required
 * `overrides` property, so Create is refused with "The required property
 * (overrides) is missing". No @e2e tag is claimed, because the "Overheid klant"
 * scenario is not covered until an override can be saved from the UI.
 */

import type { Page } from '@playwright/test'

import { expect, test } from '@playwright/test'

const APP = '/index.php/apps/shillinq'
const REASON = 'Wet betalingstermijnen overheid — 30-dagensbetaaltermijn'

async function openCreate(page: Page, path: string, button: string) {
	await page.goto(`${APP}/bookkeeping/dunning/${path}`)
	const add = page.getByRole('button', { name: button }).first()
	await add.waitFor({ timeout: 20_000 })
	await add.click()
	const dialog = page.getByRole('dialog').first()
	await expect(dialog).toBeVisible()
	return dialog
}

test.describe('dunning ladder and override forms', () => {
	test('the ladder form lists what is still missing and keeps Create off', async ({ page }) => {
		const dialog = await openCreate(page, 'ladders', 'Add Dunning Ladder')
		const create = dialog.getByRole('button', { name: 'Create', exact: true })
		await expect(dialog.getByText('Fill in: Klant Groep, Naam, Stages')).toBeVisible()
		await expect(create).toBeDisabled()

		await dialog.locator('#cn-form-name').fill('Government ladder')
		await expect(dialog.getByText('Fill in: Klant Groep, Stages')).toBeVisible()
		await expect(create).toBeDisabled()
	})

	test('the override form will not save without its reason', async ({ page }) => {
		const dialog = await openCreate(page, 'overrides', 'Add Klant Ladder Override')
		const create = dialog.getByRole('button', { name: 'Create', exact: true })
		await expect(dialog.getByText('Fill in: Base Ladder ID, Klant ID, Reden')).toBeVisible()
		await expect(create).toBeDisabled()

		await dialog.locator('#cn-form-baseLadderId').fill('e2e-ladder')
		await dialog.locator('#cn-form-customerId').fill('e2e-gemeente-amsterdam')
		await expect(dialog.getByText('Fill in: Reden')).toBeVisible()
		await expect(create).toBeDisabled()

		await dialog.locator('#cn-form-reason').fill(REASON)
		await expect(dialog.getByText(/Fill in:/)).toHaveCount(0)
		await expect(create).toBeEnabled()
	})

	test.fixme('an override with its reason is created and shows the reason on its page', async ({ page, request }) => {
		const dialog = await openCreate(page, 'overrides', 'Add Klant Ladder Override')
		await dialog.locator('#cn-form-administrationId').fill('e2e-adm')
		await dialog.locator('#cn-form-baseLadderId').fill('e2e-ladder')
		await dialog.locator('#cn-form-customerId').fill('e2e-gemeente-amsterdam')
		await dialog.locator('#cn-form-reason').fill(REASON)
		await dialog.getByRole('button', { name: 'Create', exact: true }).click()
		await expect(dialog).toBeHidden({ timeout: 15_000 })

		await page.goto(`${APP}/bookkeeping/dunning/overrides`)
		const row = page.getByRole('row').filter({ hasText: 'e2e-gemeente-amsterdam' }).first()
		await expect(row).toBeVisible({ timeout: 20_000 })
		await row.click()
		await expect(page.getByText(REASON).first()).toBeVisible({ timeout: 15_000 })

		// Clean up through the register API.
		const list = await request.get('/index.php/apps/openregister/api/objects?_limit=200&customerId=e2e-gemeente-amsterdam')
		if (list.ok()) {
			const body = await list.json()
			for (const o of body.results ?? []) {
				if (o?.customerId === 'e2e-gemeente-amsterdam') {
					await request.delete(`/index.php/apps/openregister/api/objects/${o['@self']?.register ?? ''}/${o['@self']?.schema ?? ''}/${o['@self']?.id ?? o.id}`)
				}
			}
		}
	})
})
