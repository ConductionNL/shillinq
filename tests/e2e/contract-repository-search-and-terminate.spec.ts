/*!
 * SPDX-FileCopyrightText: 2026 Shillinq Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Contract lifecycle management in the browser (contract-lifecycle-management
 * REQ-CLM-002 and REQ-CLM-008).
 *
 *  - The Procurement Contracts index searches through OpenRegister's own
 *    `_search`: typing "cleaning" leaves the cleaning contract and drops the
 *    other one, and the request that does it is OpenRegister's object list.
 *  - An active contract offers "Terminate contract" under More. Without a
 *    termination reason the step is refused on screen and the contract stays
 *    active in the register.
 *
 * The index lists the reader's administration only (`administrationId`), so
 * the contracts are made in the CI seed's administration `ADM-001`.
 *
 * @e2e contract-lifecycle-management::repository-search-finds-a-contract-by-title
 * @e2e contract-lifecycle-management::termination-without-a-reason-is-rejected
 * @spec openspec/specs/contract-lifecycle-management/spec.md
 */

import type { Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import { OrFixtures, UNIQUE_PREFIX } from './workflows/_fixtures.ts'

const APP = '/index.php/apps/shillinq'
const ADMINISTRATION = 'ADM-001'

/**
 * Close the first-run wizard or support dialog when one is open.
 *
 * @param page The page.
 */
async function dismissDialogs(page: Page): Promise<void> {
	const dialog = page.getByRole('dialog')
	if (
		await dialog
			.first()
			.isVisible()
			.catch(() => false)
	) {
		await page.keyboard.press('Escape').catch(() => {})
		await dialog
			.first()
			.waitFor({ state: 'hidden', timeout: 4_000 })
			.catch(() => {})
	}
}

test.describe('contract-lifecycle-management in the browser', () => {
	let or: OrFixtures

	test.beforeEach(async ({ request }) => {
		or = new OrFixtures(request)
		const missing = await or.missingSchema(['Contract'])
		test.skip(missing !== null, `the shillinq register lacks ${missing}`)
	})

	test.afterEach(async () => {
		await or?.cleanup()
	})

	// @e2e contract-lifecycle-management::repository-search-finds-a-contract-by-title
	test('typing "cleaning" in the repository search keeps the cleaning contract and drops the other', async ({
		page,
	}) => {
		const cleaning = `Office cleaning services 2026 ${UNIQUE_PREFIX}`
		const catering = `Catering for the town hall ${UNIQUE_PREFIX}`
		await or.create('Contract', {
			contractNumber: `C-${UNIQUE_PREFIX}-1`,
			title: cleaning,
			contractType: 'service',
			status: 'draft',
			administrationId: ADMINISTRATION,
		})
		await or.create('Contract', {
			contractNumber: `C-${UNIQUE_PREFIX}-2`,
			title: catering,
			contractType: 'service',
			status: 'draft',
			administrationId: ADMINISTRATION,
		})

		await page.goto(`${APP}/contracts`)
		await dismissDialogs(page)
		const search = page.getByRole('searchbox', { name: 'Search in this list' })
		await expect(search).toBeVisible({ timeout: 30_000 })

		// Narrow to this run's two contracts first, so a long list cannot page them away.
		await search.fill(UNIQUE_PREFIX)
		await expect(page.getByText(cleaning, { exact: true })).toBeVisible({
			timeout: 30_000,
		})
		await expect(page.getByText(catering, { exact: true })).toBeVisible()

		const searched = page.waitForRequest(
			(req) =>
				req.method() === 'GET'
				&& /\/apps\/openregister\/api\/(v1\/)?objects\/shillinq\/Contract\?/.test(
					req.url(),
				)
				&& new URL(req.url()).searchParams.get('_search')
					=== `cleaning services 2026 ${UNIQUE_PREFIX}`,
		)
		await search.fill(`cleaning services 2026 ${UNIQUE_PREFIX}`)
		await searched
		await expect(page.getByText(cleaning, { exact: true })).toBeVisible({
			timeout: 30_000,
		})
		await expect(page.getByText(catering, { exact: true })).toHaveCount(0)
	})

	// @e2e contract-lifecycle-management::termination-without-a-reason-is-rejected
	test('terminating an active contract without a reason is refused and it stays active', async ({
		page,
	}) => {
		const title = `Facility contract ${UNIQUE_PREFIX}`
		const { id } = await or.create('Contract', {
			contractNumber: `C-${UNIQUE_PREFIX}-3`,
			title,
			contractType: 'service',
			status: 'draft',
			startDate: '2026-01-01',
			endDate: '2027-12-31',
			counterpartyReference:
				'contacts://shillinq/principals-users-admin/acme-bv',
			contractOwner: 'admin',
			administrationId: ADMINISTRATION,
		})
		const activated = await or.transition(id, 'activate')
		expect(activated.status(), await activated.text()).toBeLessThan(300)
		expect((await or.get('Contract', id)).status).toBe('active')

		await page.goto(`${APP}/contracts/${id}`)
		await dismissDialogs(page)
		await expect(page.getByRole('heading', { name: title })).toBeVisible({
			timeout: 30_000,
		})

		const refused = page.waitForResponse(
			(res) =>
				res.request().method() === 'POST'
				&& res.url().includes(`/objects/${id}/transition`),
		)
		await page.getByRole('button', { name: 'More' }).click()
		await page.getByRole('menuitem', { name: 'Terminate contract' }).click()
		const response = await refused
		expect(response.status(), 'the step is refused').toBeGreaterThanOrEqual(400)
		await expect(
			page
				.getByText(
					'The contract cannot be terminated: fill in the termination reason first.',
				)
				.first(),
		).toBeVisible()

		expect(
			(await or.get('Contract', id)).status,
			'no state change is persisted',
		).toBe('active')
		expect((await or.get('Contract', id)).terminationReason ?? '').toBe('')
	})
})
