/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Playwright e2e: an OSS return is only finalised against a valid, active
 * registration (REQ-OSS-005). From the return's Edit dialog the bookkeeper
 * moves a draft to submitted: with a deregistered registration the save is
 * refused and the draft stays. (The success path is not tested: the sandbox's
 * sqlite answers that patch with 'database is locked'.)
 *
 * @spec openspec/specs/bookkeeping-btw-oss-eu/spec.md#REQ-OSS-005
 *
 * @e2e bookkeeping-btw-oss-eu::finalisation-refused-without-valid-registration
 */

import type { APIRequestContext, Page } from '@playwright/test'

import { expect, test } from '@playwright/test'

const BASE = '/index.php/apps/openregister/api/objects/shillinq/'
const HEADERS = { 'OCS-APIRequest': 'true' }

interface Seeded {
	registrationId: string
	returnId: string
}

/** Seed a registration with the given status and a draft return that belongs to it. */
async function seed(
	request: APIRequestContext,
	registrationStatus: 'active' | 'deregistered',
): Promise<Seeded> {
	const registration = await request.post(BASE + 'OssRegistration', {
		headers: HEADERS,
		data: {
			ossIdentifier: `NL-OSS-SUB-${Date.now()}`,
			effectiveDate: '2026-07-01',
			homeMemberState: 'NL',
			registrationStatus,
			...(registrationStatus === 'deregistered'
				? { deregistrationDate: '2026-09-30' }
				: {}),
			destinationCountries: ['DE'],
			administrationId: 'ADM-001',
		},
	})
	expect(registration.ok(), await registration.text()).toBeTruthy()
	const registrationId = (await registration.json()).id as string

	const ossReturn = await request.post(BASE + 'OssReturn', {
		headers: HEADERS,
		data: {
			registrationId,
			periodYear: 2026,
			periodQuarter: 'Q1',
			type: 'regular',
			status: 'draft',
			totalVatAmount: 0,
			totalTaxableBase: 0,
			administrationId: 'ADM-001',
		},
	})
	expect(ossReturn.ok(), await ossReturn.text()).toBeTruthy()
	return { registrationId, returnId: (await ossReturn.json()).id as string }
}

/** Open the return, choose status submitted in the Edit dialog and save. */
async function submitFromEdit(page: Page, returnId: string) {
	await page.goto(`/index.php/apps/shillinq/bookkeeping/oss/returns/${returnId}`)
	await page.getByRole('button', { name: 'Edit', exact: true }).click()
	const dialog = page.getByRole('dialog').last()
	await dialog.locator('#cn-form-status').click()
	await page.getByRole('option', { name: 'submitted', exact: true }).click()
	await dialog.getByRole('button', { name: /^(Save|Update)$/ }).click()
	return dialog
}

async function storedStatus(request: APIRequestContext, returnId: string) {
	const row = await (
		await request.get(BASE + 'OssReturn/' + returnId, { headers: HEADERS })
	).json()
	return row.status as string
}

async function clean(request: APIRequestContext, seeded: Seeded) {
	await request.delete(BASE + 'OssReturn/' + seeded.returnId, { headers: HEADERS })
	await request.delete(BASE + 'OssRegistration/' + seeded.registrationId, {
		headers: HEADERS,
	})
}

test.describe('OSS return finalisation', () => {
	test.setTimeout(120_000)

	test('a draft is refused while its registration is deregistered', async ({
		page,
		request,
	}) => {
		const seeded = await seed(request, 'deregistered')
		try {
			const dialog = await submitFromEdit(page, seeded.returnId)
			await expect(dialog.getByText(/oss\.registration\.invalid/)).toBeVisible(
				{
					timeout: 30_000,
				},
			)
			expect(await storedStatus(request, seeded.returnId)).toBe('draft')
		} finally {
			await clean(request, seeded)
		}
	})
})
