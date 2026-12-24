/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Playwright e2e: the journal entry pages and their Post and Void actions.
 *
 *   1. the Journals index shows number, date, description, type, state and
 *      approval state (REQ-JE-009);
 *   2. More > Post without approval on a balanced manual entry posts it,
 *      shows the materialised GL transaction, and that transaction is posted
 *      with the entry's two lines (REQ-JE-007, REQ-JE-008, REQ-LPP-004);
 *   3. the same action on an unbalanced entry shows the refusal, leaves the
 *      entry in draft and writes no GL transaction (REQ-JE-007);
 *   4. More > Void on a posted entry whose transaction is not reversed is
 *      refused and the entry stays posted (REQ-JE-010).
 *
 * Fixtures are written over the OpenRegister object API with the suite's
 * administrator, in the administration the user has active. Draft entries
 * are removed afterwards; posted ones stay, as the ledger keeps every posted
 * entry. Every journal number starts with E2E-JEP- and the run's timestamp.
 *
 * @spec openspec/specs/bookkeeping-journal-entries/spec.md
 *
 * @e2e bookkeeping-journal-entries::index-page-lists-journals-with-type-and-state
 * @e2e bookkeeping-journal-entries::posting-a-balanced-manual-journal-succeeds
 * @e2e bookkeeping-journal-entries::a-bookkeeper-posts-a-journal-entry-without-approval
 * @e2e bookkeeping-journal-entries::below-threshold-journal-posts-without-approval
 * @e2e bookkeeping-journal-entries::posting-an-unbalanced-journal-fails-atomically
 * @e2e bookkeeping-journal-entries::voiding-without-reversal-fails
 */

import type { APIRequestContext, Page } from '@playwright/test'

import { expect, request as playwrightRequest, test } from '@playwright/test'
import { resolveBaseURL } from './base-url.ts'

const APP = '/index.php/apps/shillinq'
const OBJECTS = '/index.php/apps/openregister/api/objects/shillinq'
const RUN = Date.now()

/** The part of an OpenRegister object this spec reads. */
interface OrObject {
	id?: string
	state?: string
	approvalState?: string
	glTransactionId?: string | null
	accountNumber?: string
	side?: string
	amount?: number
	'@self'?: { id?: string }
}

test.describe('journal entries: pages, Post without approval and Void', () => {
	test.describe.configure({ mode: 'serial' })

	let api: APIRequestContext
	let administrationId = ''
	let seq = 0
	const entries: string[] = []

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
	 * A draft manual journal entry of EUR 100 debit on 4000 against a credit on 1100.
	 *
	 * @param credit The credit amount; 100 balances the entry.
	 * @return The entry id and number.
	 */
	async function draft(credit: number): Promise<{ id: string; number: string }> {
		const number = `E2E-JEP-${RUN}-${++seq}`
		const res = await api.post(`${OBJECTS}/JournalEntry`, {
			data: {
				journalNumber: number,
				entryDate: '2026-09-20',
				description: `Journal ${number}`,
				journalType: 'manual',
				approvalState: 'not-required',
				administrationId,
				state: 'draft',
				sourceDocumentUri: `docudesk://shillinq/e2e/${number}`,
				lines: [
					{ accountNumber: '4000', side: 'debit', amount: 100 },
					{ accountNumber: '1100', side: 'credit', amount: credit },
				],
			},
		})
		expect(res.status(), await res.text()).toBeLessThan(300)
		const id = idOf((await res.json()) as OrObject)
		entries.push(id)
		return { id, number }
	}

	/**
	 * An object as stored.
	 *
	 * @param schema The schema slug.
	 * @param id     The object id.
	 * @return The stored object.
	 */
	async function stored(schema: string, id: string): Promise<OrObject> {
		const res = await api.get(`${OBJECTS}/${schema}/${id}`)
		expect(res.ok(), `${schema} ${id} is stored`).toBe(true)
		return (await res.json()) as OrObject
	}

	/**
	 * Open an entry's detail page and run one of its More actions.
	 *
	 * @param page   The page.
	 * @param id     The entry id.
	 * @param action The menu item.
	 */
	async function pressAction(
		page: Page,
		id: string,
		action: RegExp,
	): Promise<void> {
		await page.goto(`${APP}/journals/${id}`)
		await expect(page.locator('main')).toContainText('Lines', {
			timeout: 30_000,
		})
		await page.getByRole('button', { name: 'More' }).click()
		const transition = page.waitForResponse(
			(r) =>
				r.request().method() === 'POST'
				&& r.url().includes(`/objects/${id}/transition`),
		)
		await page.getByRole('menuitem', { name: action }).click()
		await transition
	}

	/**
	 * The State value of the detail page.
	 *
	 * @param page The page.
	 * @return Its locator.
	 */
	function stateField(page: Page) {
		return page
			.locator('main')
			.getByText(/^(draft|pending|posted|voided)$/)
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
		for (const id of entries) {
			const res = await api.get(`${OBJECTS}/JournalEntry/${id}`)
			if (res.ok() && ((await res.json()) as OrObject).state === 'draft') {
				await api.delete(`${OBJECTS}/JournalEntry/${id}`)
			}
		}
		await api.dispose()
	})

	// @e2e bookkeeping-journal-entries::index-page-lists-journals-with-type-and-state
	test('the index shows number, date, description, type, state and approval state', async ({
		page,
	}) => {
		const { number } = await draft(100)
		await page.goto(`${APP}/journals`)
		const header = page.locator('thead')
		await expect(header).toBeVisible({ timeout: 30_000 })
		const columns = (await header.innerText()).toLowerCase()
		for (const column of [
			'number',
			'date',
			'description',
			'type',
			'state',
			'approval',
		]) {
			expect(columns, `the index has a ${column} column`).toContain(column)
		}
		await page.getByPlaceholder('Search in this list').fill(number)
		const row = page.locator('tbody tr').filter({ hasText: number })
		await expect(row).toHaveCount(1, { timeout: 30_000 })
		await expect(row).toContainText('manual')
		await expect(row).toContainText('draft')
		await expect(row).toContainText('not-required')
	})

	// @e2e bookkeeping-journal-entries::posting-a-balanced-manual-journal-succeeds
	// @e2e bookkeeping-journal-entries::a-bookkeeper-posts-a-journal-entry-without-approval
	// @e2e bookkeeping-journal-entries::below-threshold-journal-posts-without-approval
	test('Post without approval posts a balanced EUR 100 entry and materialises its transaction', async ({
		page,
	}) => {
		const { id } = await draft(100)
		await pressAction(page, id, /Post without approval/)
		await expect(stateField(page)).toHaveText('posted', { timeout: 30_000 })
		await expect(page.getByTestId('cn-lifecycle-actions-error')).toHaveCount(0)

		const entry = await stored('JournalEntry', id)
		expect(entry.state).toBe('posted')
		expect(entry.approvalState).toBe('not-required')
		const transactionId = String(entry.glTransactionId ?? '')
		expect(transactionId, 'the entry references its GL transaction').not.toBe('')
		await page.reload()
		await expect(page.locator('main')).toContainText(transactionId, {
			timeout: 30_000,
		})

		expect((await stored('GLTransaction', transactionId)).state).toBe('posted')
		const lines = await api.get(
			`${OBJECTS}/GLLine?transactionId=${transactionId}&_limit=50`,
		)
		const rows = ((await lines.json()) as { results: OrObject[] }).results
		expect(
			rows
				.map((l) => `${l.accountNumber} ${l.side} ${Number(l.amount)}`)
				.sort(),
		).toEqual(['1100 credit 100', '4000 debit 100'])
	})

	// @e2e bookkeeping-journal-entries::posting-an-unbalanced-journal-fails-atomically
	test('an unbalanced entry is refused, stays draft and writes no transaction', async ({
		page,
	}) => {
		const { id } = await draft(90)
		await pressAction(page, id, /Post without approval/)
		await expect(page.getByTestId('cn-lifecycle-actions-error')).toHaveText(
			/cannot be posted.*debits must equal its credits/,
			{ timeout: 30_000 },
		)
		await page.reload()
		await expect(stateField(page)).toHaveText('draft', { timeout: 30_000 })

		const entry = await stored('JournalEntry', id)
		expect(entry.state).toBe('draft')
		expect(entry.glTransactionId ?? null).toBeNull()
		const written = await api.get(
			`${OBJECTS}/GLTransaction?journalEntryId=${id}&_limit=5`,
		)
		expect(
			((await written.json()) as { results: OrObject[] }).results,
		).toHaveLength(0)
	})

	// @e2e bookkeeping-journal-entries::voiding-without-reversal-fails
	test('Void on a posted entry whose transaction is not reversed is refused', async ({
		page,
	}) => {
		const { id } = await draft(100)
		await pressAction(page, id, /Post without approval/)
		await expect(stateField(page)).toHaveText('posted', { timeout: 30_000 })

		await pressAction(page, id, /^Void$/)
		await expect(page.getByTestId('cn-lifecycle-actions-error')).toBeVisible({
			timeout: 30_000,
		})
		await page.reload()
		await expect(stateField(page)).toHaveText('posted', { timeout: 30_000 })
		expect((await stored('JournalEntry', id)).state).toBe('posted')
	})
})
