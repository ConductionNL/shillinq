/*!
 * SPDX-FileCopyrightText: 2026 Shillinq Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Contract lifecycle in the browser, part two (contract-lifecycle-management
 * REQ-CLM-001, REQ-CLM-002 and REQ-CLM-008).
 *
 *  - A draft contract without an owner offers "Activate contract" under More.
 *    The step is refused on screen with the field it misses, and the contract
 *    stays a draft in the register.
 *  - An expiring contract offers "Renew contract". Renewing it marks it
 *    renewed and creates the successor draft (number -R1, start the day after
 *    the end date, a 12-month term), both records naming each other; the
 *    successor opens as its own contract page.
 *  - The detail page shows the renewal decision date OpenRegister computed
 *    from the end date and the notice period; nobody typed it.
 *  - The "Expiring soon" quick filter on the repository keeps the contract
 *    whose decision date is 10 days away and drops the one 200 days away.
 *
 * The index lists the reader's administration only (`administrationId`), so
 * the contracts are made in the CI seed's administration `ADM-001`.
 *
 * @spec openspec/specs/contract-lifecycle-management/spec.md
 */

import type { Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import { OrFixtures, UNIQUE_PREFIX } from './workflows/_fixtures.ts'

const APP = '/index.php/apps/shillinq'
const ADMINISTRATION = 'ADM-001'
const COUNTERPARTY = 'contacts://shillinq/principals-users-admin/acme-bv'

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

/**
 * An ISO date (yyyy-mm-dd) `days` from today, in UTC.
 *
 * @param days Days from today; negative for the past.
 */
function isoInDays(days: number): string {
	const d = new Date()
	d.setUTCDate(d.getUTCDate() + days)
	return d.toISOString().slice(0, 10)
}

/**
 * One labelled cell of the detail page's Details card: the label and the
 * value under it.
 *
 * @param page The page.
 * @param label The field label as the card shows it.
 */
function field(page: Page, label: string) {
	return page.getByText(label, { exact: true }).first().locator('xpath=..')
}

/**
 * The id a reference field holds, whether OpenRegister returns the bare uuid
 * or an object carrying it.
 *
 * @param value The stored reference.
 */
function refId(value: unknown): string {
	if (value && typeof value === 'object') {
		const o = value as Record<string, unknown>
		return String(o.id ?? o.uuid ?? o.value ?? '')
	}
	return String(value ?? '')
}

test.describe('contract-lifecycle-management: activate, renew and the decision window', () => {
	let or: OrFixtures

	test.beforeEach(async ({ request }) => {
		or = new OrFixtures(request)
		const missing = await or.missingSchema(['Contract'])
		test.skip(missing !== null, `the shillinq register lacks ${missing}`)
	})

	test.afterEach(async () => {
		await or?.cleanup()
	})

	// @e2e contract-lifecycle-management::activation-requires-the-mandatory-fields
	test('activating a draft without an owner is refused, names the owner, and it stays a draft', async ({
		page,
	}) => {
		const title = `Ownerless contract ${UNIQUE_PREFIX}`
		const { id } = await or.create('Contract', {
			contractNumber: `C-${UNIQUE_PREFIX}-A`,
			title,
			contractType: 'service',
			direction: 'outbound',
			status: 'draft',
			startDate: '2026-01-01',
			endDate: '2027-12-31',
			counterpartyReference: COUNTERPARTY,
			currency: 'EUR',
			administrationId: ADMINISTRATION,
		})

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
		await page.getByRole('menuitem', { name: 'Activate contract' }).click()
		const response = await refused
		expect(response.status(), 'the step is refused').toBeGreaterThanOrEqual(400)
		await expect(
			page
				.getByText(
					'The contract cannot be activated: fill in the contract owner first.',
				)
				.first(),
		).toBeVisible()

		expect(
			(await or.get('Contract', id)).status,
			'no state change is persisted',
		).toBe('draft')
	})

	// @e2e contract-lifecycle-management::renewal-creates-a-linked-successor-draft
	test('renewing an expiring contract marks it renewed and opens a linked successor draft', async ({
		page,
	}) => {
		const title = `Renewable contract ${UNIQUE_PREFIX}`
		const number = `C-${UNIQUE_PREFIX}-R`
		const { id } = await or.create('Contract', {
			contractNumber: number,
			title,
			contractType: 'service',
			direction: 'outbound',
			status: 'draft',
			startDate: '2026-01-01',
			endDate: '2026-12-31',
			renewalTerms: {
				renewalType: 'manual',
				renewalTermMonths: 12,
				noticePeriodDays: 90,
			},
			counterpartyReference: COUNTERPARTY,
			contractOwner: 'admin',
			currency: 'EUR',
			administrationId: ADMINISTRATION,
		})
		for (const action of ['activate', 'markExpiring']) {
			const res = await or.transition(id, action)
			expect(res.status(), `${action}: ${await res.text()}`).toBeLessThan(300)
		}
		expect((await or.get('Contract', id)).status).toBe('expiring')

		await page.goto(`${APP}/contracts/${id}`)
		await dismissDialogs(page)
		await expect(page.getByRole('heading', { name: title })).toBeVisible({
			timeout: 30_000,
		})

		const renewed = page.waitForResponse(
			(res) =>
				res.request().method() === 'POST'
				&& res.url().includes(`/objects/${id}/transition`),
		)
		await page.getByRole('button', { name: 'More' }).click()
		await page.getByRole('menuitem', { name: 'Renew contract' }).click()
		const response = await renewed
		expect(response.status(), await response.text()).toBeLessThan(300)

		const predecessor = await or.get('Contract', id)
		expect(predecessor.status).toBe('renewed')
		const successorId = refId(predecessor.successorContract)
		expect(successorId, 'the renewed contract names its successor').not.toBe('')

		const successor = await or.get('Contract', successorId)
		// The successor is not tracked by the fixture; remove it ourselves.
		test.info().annotations.push({ type: 'successor', description: successorId })
		try {
			expect(successor.status).toBe('draft')
			expect(successor.contractNumber).toBe(`${number}-R1`)
			expect(String(successor.startDate).slice(0, 10)).toBe('2027-01-01')
			expect(String(successor.endDate).slice(0, 10)).toBe('2027-12-31')
			expect(refId(successor.predecessorContract)).toBe(id)

			// The renewed contract shows its new state on screen.
			await page.reload()
			await dismissDialogs(page)
			await expect(page.getByRole('heading', { name: title })).toBeVisible({
				timeout: 30_000,
			})
			await expect(field(page, 'Status')).toContainText('renewed', {
				timeout: 30_000,
			})
			await expect(field(page, 'Successor Contract')).toContainText(
				successorId,
			)

			// The successor opens as a draft contract of its own.
			await page.goto(`${APP}/contracts/${successorId}`)
			await dismissDialogs(page)
			await expect(field(page, 'Contract Number')).toContainText(
				`${number}-R1`,
				{ timeout: 30_000 },
			)
			await expect(field(page, 'Status')).toContainText('draft')
			await expect(field(page, 'Start Date')).toContainText('01/01/2027')
			await expect(field(page, 'Predecessor Contract')).toContainText(id)
		} finally {
			await or.remove('Contract', successorId)
		}
	})

	// @e2e contract-lifecycle-management::renewal-decision-date-is-computed-not-hand-maintained
	test('the detail page shows the renewal decision date computed from the end date and notice period', async ({
		page,
	}) => {
		const title = `Notice period contract ${UNIQUE_PREFIX}`
		const { id } = await or.create('Contract', {
			contractNumber: `C-${UNIQUE_PREFIX}-D`,
			title,
			contractType: 'service',
			direction: 'outbound',
			status: 'draft',
			startDate: '2026-01-01',
			endDate: '2026-12-31',
			renewalTerms: {
				renewalType: 'manual',
				renewalTermMonths: 12,
				noticePeriodDays: 90,
			},
			counterpartyReference: COUNTERPARTY,
			contractOwner: 'admin',
			currency: 'EUR',
			administrationId: ADMINISTRATION,
		})
		const stored = await or.get('Contract', id)
		expect(
			String(stored.renewalDecisionDate).slice(0, 10),
			'the register computed it',
		).toBe('2026-10-02')

		await page.goto(`${APP}/contracts/${id}`)
		await dismissDialogs(page)
		await expect(page.getByRole('heading', { name: title })).toBeVisible({
			timeout: 30_000,
		})
		await expect(field(page, 'End Date')).toContainText('12/31/2026', {
			timeout: 30_000,
		})
		await expect(field(page, 'Renewal Decision Date')).toContainText(
			'10/02/2026',
		)
	})

	// @e2e contract-lifecycle-management::expiring-soon-filter-surfaces-contracts-in-the-decision-window
	test('the Expiring soon filter keeps the contract inside the decision window and drops the far one', async ({
		page,
	}) => {
		const soon = `Decide soon ${UNIQUE_PREFIX}`
		const later = `Decide later ${UNIQUE_PREFIX}`
		for (const [title, days, suffix] of [
			[soon, 10, 'S'],
			[later, 200, 'L'],
		] as const) {
			const { id } = await or.create('Contract', {
				contractNumber: `C-${UNIQUE_PREFIX}-${suffix}`,
				title,
				contractType: 'service',
				direction: 'outbound',
				status: 'draft',
				startDate: '2026-01-01',
				endDate: isoInDays(days),
				renewalTerms: {
					renewalType: 'manual',
					renewalTermMonths: 12,
					noticePeriodDays: 0,
				},
				counterpartyReference: COUNTERPARTY,
				contractOwner: 'admin',
				currency: 'EUR',
				administrationId: ADMINISTRATION,
			})
			const res = await or.transition(id, 'activate')
			expect(res.status(), await res.text()).toBeLessThan(300)
		}

		await page.goto(`${APP}/contracts`)
		await dismissDialogs(page)
		const search = page.getByRole('searchbox', { name: 'Search in this list' })
		await expect(search).toBeVisible({ timeout: 30_000 })
		await search.fill(UNIQUE_PREFIX)
		await expect(page.getByText(soon, { exact: true })).toBeVisible({
			timeout: 30_000,
		})
		await expect(page.getByText(later, { exact: true })).toBeVisible()

		await page.getByRole('button', { name: 'Expiring soon' }).click()
		await expect(page.getByText(later, { exact: true })).toHaveCount(0, {
			timeout: 30_000,
		})
		await expect(page.getByText(soon, { exact: true })).toBeVisible()
	})
})
