/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Playwright e2e: a voluntary OSS registration cannot be deregistered while
 * its Article 369a lock-in runs (REQ-OSS-009). The refusal and the unchanged
 * stored status are asserted. The scenario also wants the refusal to explain
 * the lock-in; the UI shows the generic lifecycle error instead, so that part
 * is a test.fixme and the scenario carries no marker.
 *
 * @spec openspec/specs/bookkeeping-btw-oss-eu/spec.md#REQ-OSS-009
 */

import type { APIRequestContext, Page } from '@playwright/test'

import { expect, test } from '@playwright/test'

const INDEX = '/index.php/apps/shillinq/bookkeeping/oss/registration'
const OBJECTS = '/index.php/apps/openregister/api/objects/shillinq/OssRegistration'
const HEADERS = { 'OCS-APIRequest': 'true' }

/** Seed a voluntary registration, open its page and try to mark it deregistered. */
async function tryToDeregister(
	page: Page,
	request: APIRequestContext,
): Promise<{ id: string; dialogText: string }> {
	const identifier = `NL-OSS-LOCK-${Date.now()}`
	const created = await request.post(OBJECTS, {
		headers: HEADERS,
		data: {
			ossIdentifier: identifier,
			effectiveDate: '2026-07-01',
			homeMemberState: 'NL',
			registrationStatus: 'voluntaryBelowThreshold',
			voluntaryBelowThreshold: true,
			lockInPeriodEndDate: '2028-12-31',
			destinationCountries: ['DE'],
			administrationId: 'ADM-001',
		},
	})
	expect(created.ok(), await created.text()).toBeTruthy()
	const id = (await created.json()).id as string

	await page.goto(INDEX)
	await page.getByRole('link', { name: identifier }).click()
	await page.getByRole('button', { name: 'Edit', exact: true }).click()
	const dialog = page.getByRole('dialog').last()
	await dialog.locator('#cn-form-registrationStatus').click()
	await page.getByRole('option', { name: 'deregistered', exact: true }).click()
	await dialog.locator('#cn-form-deregistrationDate').fill('2026-12-31')
	await dialog.getByRole('button', { name: /^(Save|Update)$/ }).click()
	await expect(dialog.getByText(/No transition allows moving/)).toBeVisible({
		timeout: 30_000,
	})
	return { id, dialogText: await dialog.innerText() }
}

test.describe('voluntary OSS registration lock-in', () => {
	test.setTimeout(120_000)

	test('deregistering during the lock-in is refused and nothing is stored', async ({
		page,
		request,
	}) => {
		const { id } = await tryToDeregister(page, request)
		try {
			const row = await (
				await request.get(`${OBJECTS}/${id}`, { headers: HEADERS })
			).json()
			expect(row.registrationStatus).toBe('voluntaryBelowThreshold')
			expect(row.deregistrationDate ?? null).toBeNull()
		} finally {
			await request.delete(`${OBJECTS}/${id}`, { headers: HEADERS })
		}
	})

	test.fixme('the refusal explains the Article 369a lock-in', async ({
		page,
		request,
	}) => {
		// FINDING: the dialog shows the generic lifecycle-invalid-transition text.
		const { id, dialogText } = await tryToDeregister(page, request)
		try {
			expect(dialogText).toMatch(/369a|lock-in|following two calendar years/i)
		} finally {
			await request.delete(`${OBJECTS}/${id}`, { headers: HEADERS })
		}
	})
})
