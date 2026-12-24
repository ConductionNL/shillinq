/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Playwright e2e: the OSS registration page (REQ-OSS-012).
 *
 * The bookkeeper registers the Belastingdienst's OSS identifier from the
 * "Add OSS-registratie" dialog and marks it deregistered again from the
 * registration's own page. Each test creates its registration with a unique
 * identifier and removes it afterwards.
 *
 * @spec openspec/specs/bookkeeping-btw-oss-eu/spec.md#REQ-OSS-012
 *
 * @e2e bookkeeping-btw-oss-eu::active-registration-enables-oss-eligibility
 * @e2e bookkeeping-btw-oss-eu::deregistration-disables-eligibility-and-resets-counter
 */

import type { APIRequestContext } from '@playwright/test'

import { expect, test } from '@playwright/test'

const INDEX = '/index.php/apps/shillinq/bookkeeping/oss/registration'
const OBJECTS = '/index.php/apps/openregister/api/objects/shillinq/OssRegistration'
const HEADERS = { 'OCS-APIRequest': 'true' }
const STAMP = Date.now()

async function removeByIdentifier(request: APIRequestContext, identifier: string) {
	const found = await request.get(`${OBJECTS}?_limit=200`, { headers: HEADERS })
	const body = await found.json().catch(() => ({ results: [] }))
	for (const row of body.results ?? []) {
		const id = row.id ?? row['@self']?.id
		if (id && row.ossIdentifier === identifier) {
			await request.delete(`${OBJECTS}/${id}`, { headers: HEADERS })
		}
	}
}

test.describe('the OSS registration page', () => {
	const identifier = `NL-OSS-E2E-${STAMP}`

	test.setTimeout(120_000)

	test.afterEach(async ({ request }) => {
		await removeByIdentifier(request, identifier)
	})

	test('an active registration is stored with its destination countries', async ({
		page,
		request,
	}) => {
		await page.goto(INDEX)
		await page.getByRole('button', { name: /Add OSS-registratie/ }).click()
		const dialog = page.getByRole('dialog').last()
		await expect(dialog.getByText('Create OSS-registratie').first()).toBeVisible(
			{ timeout: 30_000 },
		)

		await dialog.locator('#cn-form-ossIdentifier').fill(identifier)
		await dialog.locator('#cn-form-effectiveDate').fill('2026-07-01')

		await dialog.locator('#cn-form-registrationStatus').click()
		await page.getByRole('option', { name: 'active', exact: true }).click()

		const countries = dialog.locator('#cn-form-destinationCountries')
		for (const code of ['DE', 'FR', 'IT']) {
			await countries.fill(code)
			await page
				.getByRole('option', { name: code, exact: true })
				.first()
				.click()
		}

		await dialog.getByRole('button', { name: 'Create', exact: true }).click()

		// The registration is stored: the register holds it as active with the countries.
		await expect
			.poll(
				async () => {
					const res = await request.get(`${OBJECTS}?_limit=200`, {
						headers: HEADERS,
					})
					const body = await res.json().catch(() => ({ results: [] }))
					const row = (body.results ?? []).find(
						(r: { ossIdentifier?: string }) =>
							r.ossIdentifier === identifier,
					)
					return row
						? [
								row.registrationStatus,
								[...(row.destinationCountries ?? [])]
									.sort()
									.join(','),
							]
						: null
				},
				{ timeout: 30_000 },
			)
			.toEqual(['active', 'DE,FR,IT'])

		// And the index lists it with its status.
		await page.goto(INDEX)
		const row = page.getByRole('row', { name: new RegExp(identifier) })
		await expect(row).toBeVisible({ timeout: 30_000 })
		await expect(row).toContainText('active')
	})

	test('marking an active registration deregistered stores the status and the end date', async ({
		page,
		request,
	}) => {
		const created = await request.post(OBJECTS, {
			headers: HEADERS,
			data: {
				ossIdentifier: identifier,
				effectiveDate: '2026-07-01',
				homeMemberState: 'NL',
				registrationStatus: 'active',
				destinationCountries: ['DE'],
				administrationId: 'ADM-001',
			},
		})
		expect(created.ok()).toBeTruthy()
		const id = (await created.json()).id as string

		await page.goto(INDEX)
		await page.getByRole('link', { name: identifier }).click()
		await expect(page.getByText('active', { exact: true })).toBeVisible({
			timeout: 30_000,
		})

		await page.getByRole('button', { name: 'Edit', exact: true }).click()
		const dialog = page.getByRole('dialog').last()
		await dialog.locator('#cn-form-registrationStatus').click()
		await page.getByRole('option', { name: 'deregistered', exact: true }).click()
		await dialog.locator('#cn-form-deregistrationDate').fill('2026-12-31')
		await dialog.getByRole('button', { name: /^(Save|Update)$/ }).click()

		await expect
			.poll(
				async () => {
					const res = await request.get(`${OBJECTS}/${id}`, {
						headers: HEADERS,
					})
					const row = await res.json().catch(() => ({}))
					return [row.registrationStatus, row.deregistrationDate]
				},
				{ timeout: 30_000 },
			)
			.toEqual(['deregistered', '2026-12-31'])

		await page.goto(INDEX)
		const row = page.getByRole('row', { name: new RegExp(identifier) })
		await expect(row).toContainText('deregistered', { timeout: 30_000 })
	})
})
