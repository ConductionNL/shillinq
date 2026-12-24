/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Playwright e2e: the general ledger pages and the Post transaction action.
 *
 *   1. the General Ledger index lists postings with their number, posting
 *      date, description and state (REQ-GL-007);
 *   2. the detail page of a transaction with three lines shows its header and
 *      the three lines with account and debit / credit amount (REQ-GL-007);
 *   3. a draft transaction without lines can be added from the index form
 *      (REQ-GL-002);
 *   4. pressing Post transaction on a balanced draft posts it, for two lines,
 *      for three lines and for the memorial entry of REQ-LPP-001, with no
 *      error about an unresolved lifecycle action (REQ-GL-005, REQ-LPP-001);
 *   5. pressing Post transaction on an unbalanced draft, also one that is
 *      EUR 0.01 off, shows the refusal and leaves the draft as it was
 *      (REQ-GL-005, REQ-LPP-001);
 *   6. an active per-posting allocation rule splits a posted cost 40 / 60
 *      over two cost centres, and a transaction no rule matches posts with
 *      exactly its own lines (REQ-LPP-002).
 *
 * Fixtures are written over the OpenRegister object API with the suite's
 * administrator, in the administration the user has active. Drafts and the
 * allocation rule are removed afterwards; a posted transaction is kept, as
 * the ledger keeps every posted entry. Every transaction number starts with
 * E2E-GLP- and carries the run's timestamp.
 *
 * @spec openspec/specs/bookkeeping-general-ledger/spec.md
 *
 * @e2e bookkeeping-general-ledger::index-page-lists-postings-with-state
 * @e2e bookkeeping-general-ledger::detail-page-renders-header-lines
 * @e2e bookkeeping-general-ledger::a-draft-posting-can-be-created-without-lines
 * @e2e bookkeeping-general-ledger::a-balanced-2-line-transaction-posts
 * @e2e bookkeeping-general-ledger::a-balanced-n-line-transaction-posts
 * @e2e bookkeeping-general-ledger::a-bookkeeper-posts-a-balanced-memorial-entry
 * @e2e bookkeeping-general-ledger::an-unbalanced-2-line-transaction-is-rejected
 * @e2e bookkeeping-general-ledger::an-unbalanced-transaction-is-still-refused
 * @e2e bookkeeping-general-ledger::a-rent-allocation-splits-a-posted-cost-over-two-departments
 * @e2e bookkeeping-general-ledger::a-transaction-no-rule-matches-posts-unchanged
 */

import type { APIRequestContext, Page } from '@playwright/test'

import { expect, request as playwrightRequest, test } from '@playwright/test'
import { resolveBaseURL } from './base-url.ts'

const APP = '/index.php/apps/shillinq'
const OR_API = '/index.php/apps/openregister/api'
const OBJECTS = `${OR_API}/objects/shillinq`
const RUN = Date.now()
const REFUSAL = /cannot be posted: it is not balanced/

/** One GL line as the fixtures write it. */
interface Line {
	account: string
	side: 'debit' | 'credit'
	amount: number
	costCenterCode?: string
}

/** The part of an OpenRegister object this spec reads. */
interface OrObject {
	id?: string
	state?: string
	accountNumber?: string
	side?: string
	amount?: number
	costCenterCode?: string | null
	dimensions?: Record<string, unknown> | null
	'@self'?: { id?: string }
}

test.describe('general ledger: pages and the Post transaction action', () => {
	test.describe.configure({ mode: 'serial' })

	let api: APIRequestContext
	let administrationId = ''
	let seq = 0
	const drafts: string[] = []
	const rules: string[] = []

	/**
	 * The id OpenRegister answers an object under.
	 *
	 * @param object The object.
	 * @return Its id.
	 */
	function idOf(object: OrObject): string {
		return String(object.id ?? object['@self']?.id ?? '')
	}

	/**
	 * Create an object and return it.
	 *
	 * @param schema The schema slug.
	 * @param data   The object.
	 * @return The stored object.
	 */
	async function create(
		schema: string,
		data: Record<string, unknown>,
	): Promise<OrObject> {
		const res = await api.post(`${OBJECTS}/${schema}`, { data })
		expect(res.status(), `create ${schema}: ${await res.text()}`).toBeLessThan(
			300,
		)
		return (await res.json()) as OrObject
	}

	/**
	 * A draft GL transaction with its lines.
	 *
	 * @param description The description, also used to find the row.
	 * @param lines       The lines.
	 * @param day         The posting date.
	 * @return The transaction id and number.
	 */
	async function draft(
		description: string,
		lines: Line[],
		day = '2026-09-20',
	): Promise<{ id: string; number: string }> {
		const number = `E2E-GLP-${RUN}-${++seq}`
		const transaction = await create('GLTransaction', {
			transactionNumber: number,
			postingDate: day,
			periodId: day.slice(0, 7),
			currency: 'EUR',
			description,
			sourceReference: `MEM-${number}`,
			state: 'draft',
			administrationId,
		})
		const id = idOf(transaction)
		drafts.push(id)
		let lineNumber = 0
		for (const line of lines) {
			await create('GLLine', {
				transactionId: id,
				lineNumber: ++lineNumber,
				accountNumber: line.account,
				side: line.side,
				amount: line.amount,
				currency: 'EUR',
				...(line.costCenterCode
					? { costCenterCode: line.costCenterCode }
					: {}),
			})
		}
		return { id, number }
	}

	/**
	 * The transaction as stored.
	 *
	 * @param id The transaction id.
	 * @return The stored transaction.
	 */
	async function stored(id: string): Promise<OrObject> {
		const res = await api.get(`${OBJECTS}/GLTransaction/${id}`)
		expect(res.ok()).toBe(true)
		return (await res.json()) as OrObject
	}

	/**
	 * The transaction's lines as stored.
	 *
	 * @param id The transaction id.
	 * @return The lines.
	 */
	async function linesOf(id: string): Promise<OrObject[]> {
		const res = await api.get(`${OBJECTS}/GLLine?transactionId=${id}&_limit=50`)
		expect(res.ok()).toBe(true)
		return ((await res.json()) as { results: OrObject[] }).results
	}

	/**
	 * Open a transaction's detail page and press Post transaction.
	 *
	 * @param page The page.
	 * @param id   The transaction id.
	 */
	async function pressPost(page: Page, id: string): Promise<void> {
		await page.goto(`${APP}/general-ledger/${id}`)
		await expect(page.getByText('GL lines')).toBeVisible({ timeout: 30_000 })
		await page.getByRole('button', { name: 'More' }).click()
		const transition = page.waitForResponse(
			(r) =>
				r.request().method() === 'POST'
				&& r.url().includes(`/objects/${id}/transition`),
		)
		await page.getByRole('menuitem', { name: /Post transaction/ }).click()
		await transition
	}

	/**
	 * The State field of the detail page.
	 *
	 * @param page The page.
	 * @return The locator of the state's value.
	 */
	function stateField(page: Page) {
		return page
			.locator('main')
			.getByText(/^(draft|posted|reversed)$/)
			.first()
	}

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
		const res = await api.get(`${APP}/api/administrations/context`)
		expect(res.ok(), 'the administration context answers').toBe(true)
		administrationId = String(
			((await res.json()) as { activeAdministrationId?: string })
				.activeAdministrationId ?? '',
		)
		expect(
			administrationId,
			'the suite user has an active administration',
		).not.toBe('')
	})

	test.afterAll(async () => {
		for (const id of rules) {
			await api.delete(`${OBJECTS}/AllocationRule/${id}`)
		}
		for (const id of drafts) {
			const transaction = await api.get(`${OBJECTS}/GLTransaction/${id}`)
			if (
				transaction.ok()
				&& ((await transaction.json()) as OrObject).state === 'draft'
			) {
				for (const line of await linesOf(id)) {
					await api.delete(`${OBJECTS}/GLLine/${idOf(line)}`)
				}
				await api.delete(`${OBJECTS}/GLTransaction/${id}`)
			}
		}
		await api.dispose()
	})

	// @e2e bookkeeping-general-ledger::index-page-lists-postings-with-state
	test('the index lists postings with number, date, description and state', async ({
		page,
	}) => {
		const { number } = await draft(`Index row ${RUN}`, [])
		await page.goto(`${APP}/general-ledger`)
		const header = page.locator('thead')
		for (const column of ['Number', 'Posting Date', 'Description', 'State']) {
			await expect(header).toContainText(column, { timeout: 30_000 })
		}
		await page.getByPlaceholder('Search in this list').fill(number)
		const row = page.locator('tbody tr').filter({ hasText: number })
		await expect(row).toHaveCount(1, { timeout: 30_000 })
		await expect(row).toContainText('draft')
		await expect(row).toContainText('Sep 20')
	})

	// @e2e bookkeeping-general-ledger::detail-page-renders-header-lines
	test('the detail page shows the header and its three lines', async ({
		page,
	}) => {
		const { id, number } = await draft(`Three lines ${RUN}`, [
			{ account: '4000', side: 'debit', amount: 300 },
			{ account: '4100', side: 'debit', amount: 200 },
			{ account: '1100', side: 'credit', amount: 500 },
		])
		await page.goto(`${APP}/general-ledger/${id}`)
		const main = page.locator('main')
		await expect(main).toContainText(number, { timeout: 30_000 })
		await expect(main).toContainText(`Three lines ${RUN}`)
		await expect(main).toContainText('2026-09')
		await expect(main).toContainText('EUR')
		await expect(main).toContainText('draft')

		const grid = page.locator('table').filter({ hasText: 'Debit' })
		await expect(grid.locator('thead')).toContainText('Account')
		await expect(grid.locator('thead')).toContainText('Credit')
		const rows = grid.locator('tbody tr')
		await expect(rows).toHaveCount(3)
		// Debit lines carry their amount in the Debit column, credit lines in the Credit column.
		await expect(rows.nth(0).locator('td').nth(0)).toContainText('4000')
		await expect(rows.nth(0).locator('td').nth(1)).toContainText('300,00')
		await expect(rows.nth(1).locator('td').nth(0)).toContainText('4100')
		await expect(rows.nth(1).locator('td').nth(1)).toContainText('200,00')
		await expect(rows.nth(2).locator('td').nth(0)).toContainText('1100')
		await expect(rows.nth(2).locator('td').nth(2)).toContainText('500,00')
		await expect(rows.nth(2).locator('td').nth(1)).not.toContainText('500,00')
	})

	// @e2e bookkeeping-general-ledger::a-draft-posting-can-be-created-without-lines
	test('a draft transaction without lines is added from the index form', async ({
		page,
	}) => {
		const number = `E2E-GLP-${RUN}-form`
		await page.goto(`${APP}/general-ledger`)
		await page.getByRole('button', { name: /Add GL Transaction/ }).click()
		const dialog = page.getByRole('dialog').last()
		await expect(dialog).toContainText('Transaction Number')
		await dialog.locator('#cn-form-transactionNumber').fill(number)
		await dialog.locator('#cn-form-postingDate').fill('2026-09-21')
		await dialog.locator('#cn-form-periodId').fill('2026-09')
		await dialog.locator('#cn-form-currency').fill('EUR')
		await dialog.locator('#cn-form-description').fill(`Form draft ${RUN}`)
		await dialog.locator('#cn-form-administrationId').fill(administrationId)
		const state = dialog.locator('#cn-form-state')
		if (
			await state.evaluate(
				(el) =>
					el.tagName === 'INPUT'
					&& (el as HTMLInputElement).type !== 'hidden'
					&& !el.closest('.vs__dropdown-toggle'),
			)
		) {
			await state.fill('draft')
		} else {
			await state.click()
			await page.getByRole('option', { name: 'draft', exact: true }).click()
		}

		const created = page.waitForResponse(
			(r) =>
				r.request().method() === 'POST'
				&& r.url().includes('/objects/shillinq/GLTransaction'),
		)
		await dialog.getByRole('button', { name: /^Create$/ }).click()
		const response = await created
		expect(response.status(), await response.text()).toBeLessThan(300)
		const saved = (await response.json()) as OrObject & {
			transactionNumber?: string
		}
		drafts.push(idOf(saved))
		expect(saved.transactionNumber).toBe(number)
		expect(saved.state).toBe('draft')
		expect(await linesOf(idOf(saved))).toHaveLength(0)

		await page.goto(`${APP}/general-ledger`)
		await page.getByPlaceholder('Search in this list').fill(number)
		await expect(
			page.locator('tbody tr').filter({ hasText: number }),
		).toContainText('draft', { timeout: 30_000 })
	})

	// @e2e bookkeeping-general-ledger::a-balanced-2-line-transaction-posts
	test('a balanced two-line draft posts', async ({ page }) => {
		const { id } = await draft(`Two lines ${RUN}`, [
			{ account: '1000', side: 'debit', amount: 100 },
			{ account: '4100', side: 'credit', amount: 100 },
		])
		await pressPost(page, id)
		await expect(stateField(page)).toHaveText('posted', { timeout: 30_000 })
		await expect(page.getByTestId('cn-lifecycle-actions-error')).toHaveCount(0)
		expect((await stored(id)).state).toBe('posted')
	})

	// @e2e bookkeeping-general-ledger::a-balanced-n-line-transaction-posts
	test('a balanced three-line draft posts', async ({ page }) => {
		const { id } = await draft(`N lines ${RUN}`, [
			{ account: '4000', side: 'debit', amount: 60.5 },
			{ account: '4100', side: 'debit', amount: 39.5 },
			{ account: '1100', side: 'credit', amount: 100 },
		])
		await pressPost(page, id)
		await expect(stateField(page)).toHaveText('posted', { timeout: 30_000 })
		expect((await stored(id)).state).toBe('posted')
	})

	// @e2e bookkeeping-general-ledger::a-bookkeeper-posts-a-balanced-memorial-entry
	test('the bookkeeper posts a balanced memorial entry from its detail page', async ({
		page,
	}) => {
		const { id } = await draft(`Memorial ${RUN}`, [
			{ account: '4000', side: 'debit', amount: 1200 },
			{ account: '1100', side: 'credit', amount: 1200 },
		])
		await pressPost(page, id)
		await expect(stateField(page)).toHaveText('posted', { timeout: 30_000 })
		await expect(
			page.getByText(/lifecycle action|no handler|could not be resolved/i),
		).toHaveCount(0)
		await expect(page.getByTestId('cn-lifecycle-actions-error')).toHaveCount(0)
		expect((await stored(id)).state).toBe('posted')
	})

	// @e2e bookkeeping-general-ledger::an-unbalanced-2-line-transaction-is-rejected
	test('a draft one cent off balance is refused and stays draft', async ({
		page,
	}) => {
		const { id } = await draft(`One cent off ${RUN}`, [
			{ account: '1000', side: 'debit', amount: 100 },
			{ account: '4100', side: 'credit', amount: 99.99 },
		])
		await pressPost(page, id)
		await expect(page.getByTestId('cn-lifecycle-actions-error')).toHaveText(
			REFUSAL,
			{ timeout: 30_000 },
		)
		await page.reload()
		await expect(stateField(page)).toHaveText('draft', { timeout: 30_000 })
		expect((await stored(id)).state).toBe('draft')
	})

	// @e2e bookkeeping-general-ledger::an-unbalanced-transaction-is-still-refused
	test('a draft with debit 1,200 and credit 1,000 is refused and stays draft', async ({
		page,
	}) => {
		const { id } = await draft(`Unbalanced ${RUN}`, [
			{ account: '4000', side: 'debit', amount: 1200 },
			{ account: '1100', side: 'credit', amount: 1000 },
		])
		await pressPost(page, id)
		await expect(page.getByTestId('cn-lifecycle-actions-error')).toHaveText(
			REFUSAL,
			{ timeout: 30_000 },
		)
		await page.reload()
		await expect(stateField(page)).toHaveText('draft', { timeout: 30_000 })
		expect((await stored(id)).state).toBe('draft')
	})

	// @e2e bookkeeping-general-ledger::a-rent-allocation-splits-a-posted-cost-over-two-departments
	test('an active per-posting rule splits 4000 over two cost centres 40 / 60', async ({
		page,
	}) => {
		const account = '4000'
		const rule = await create('AllocationRule', {
			name: `E2E rent split ${RUN}`,
			sourceAccountPattern: account,
			driver: 'fixed-percentage',
			targetDimension: 'cost-center',
			targets: [
				{ code: 'BURGERZAKEN', percentage: 40 },
				{ code: 'SOCIAAL-DOMEIN', percentage: 60 },
			],
			cadence: 'per-posting',
			lifecycleState: 'active',
			administrationId,
		})
		rules.push(idOf(rule))
		try {
			const { id } = await draft(`Rent ${RUN}`, [
				{ account, side: 'debit', amount: 1200 },
				{ account: '1100', side: 'credit', amount: 1200 },
			])
			await pressPost(page, id)
			await expect(stateField(page)).toHaveText('posted', { timeout: 30_000 })

			// The booked lines on the page carry the two shares on their cost centres.
			await page.reload()
			const grid = page
				.locator('table')
				.filter({ hasText: 'Cost centre' })
				.first()
			await expect(
				grid.locator('tbody tr').filter({ hasText: 'BURGERZAKEN' }),
			).toContainText('480,00', { timeout: 30_000 })
			await expect(
				grid.locator('tbody tr').filter({ hasText: 'SOCIAAL-DOMEIN' }),
			).toContainText('720,00')

			const lines = await linesOf(id)
			const shares = lines.filter(
				(l) =>
					l.costCenterCode === 'BURGERZAKEN'
					|| l.costCenterCode === 'SOCIAAL-DOMEIN',
			)
			expect(
				shares.map((l) => Number(l.amount)).sort((a, b) => a - b),
			).toEqual([480, 720])
			const cents = (side: string) =>
				lines
					.filter((l) => l.side === side)
					.reduce((sum, l) => sum + Math.round(Number(l.amount) * 100), 0)
			expect(cents('debit')).toBe(cents('credit'))
		} finally {
			await api.delete(`${OBJECTS}/AllocationRule/${idOf(rule)}`)
		}
	})

	// @e2e bookkeeping-general-ledger::a-transaction-no-rule-matches-posts-unchanged
	test('a transaction on 1100 and 1200 posts with exactly its own two lines', async ({
		page,
	}) => {
		// An active rule on another account is in place, so a rule that wrongly
		// matched every account would add lines here.
		const rule = await create('AllocationRule', {
			name: `E2E rule on 4000 only ${RUN}`,
			sourceAccountPattern: '4000',
			driver: 'fixed-percentage',
			targetDimension: 'cost-center',
			targets: [
				{ code: 'BURGERZAKEN', percentage: 50 },
				{ code: 'SOCIAAL-DOMEIN', percentage: 50 },
			],
			cadence: 'per-posting',
			lifecycleState: 'active',
			administrationId,
		})
		rules.push(idOf(rule))
		try {
			const { id } = await draft(`No rule ${RUN}`, [
				{ account: '1200', side: 'debit', amount: 250 },
				{ account: '1100', side: 'credit', amount: 250 },
			])
			await pressPost(page, id)
			await expect(stateField(page)).toHaveText('posted', { timeout: 30_000 })
			await page.reload()
			const grid = page.locator('table').filter({ hasText: 'Debit' }).first()
			await expect(grid.locator('tbody tr')).toHaveCount(2, {
				timeout: 30_000,
			})
			const lines = await linesOf(id)
			expect(
				lines
					.map((l) => `${l.accountNumber} ${l.side} ${Number(l.amount)}`)
					.sort(),
			).toEqual(['1100 credit 250', '1200 debit 250'])
		} finally {
			await api.delete(`${OBJECTS}/AllocationRule/${idOf(rule)}`)
		}
	})
})
