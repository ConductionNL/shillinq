/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Playwright e2e: Issue / post invoice on the AP transaction detail page.
 *
 *   1. a received supplier invoice of EUR 1,500.00 plus EUR 315.00 tax and a
 *      total of EUR 1,815.00 is issued from its detail page; it then shows
 *      state issued and references one posted, balanced GL transaction that
 *      debits the expense line and input VAT and credits the payable
 *      (REQ-AP-003, REQ-LPP-006);
 *   2. the same invoice with a total of EUR 1,850.00 is refused and stays
 *      received. The scenario also wants the refusal to name both amounts,
 *      which the message does not do yet, so it carries no scenario marker.
 *
 * Invoices are written over the OpenRegister object API with the suite's
 * administrator in the user's active administration; the received one is
 * removed afterwards, the issued one stays with its posted transaction.
 *
 * @spec openspec/specs/bookkeeping-accounts-payable-core/spec.md
 *
 * @e2e bookkeeping-accounts-payable-core::a-bookkeeper-issues-a-received-supplier-invoice
 * @e2e bookkeeping-accounts-payable-core::issuing-a-balanced-ap-invoice-materialises-gl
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
	glTransactionId?: string | null
	accountNumber?: string
	side?: string
	amount?: number
	'@self'?: { id?: string }
}

test.describe('AP invoice: Issue / post invoice', () => {
	test.describe.configure({ mode: 'serial' })

	let api: APIRequestContext
	let administrationId = ''
	let seq = 0
	const invoices: string[] = []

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
	 * A received AP invoice with one EUR 1,500.00 line and EUR 315.00 tax.
	 *
	 * @param total The invoice total; 1815 adds up.
	 * @return The invoice id.
	 */
	async function received(total: number): Promise<string> {
		const res = await api.post(`${OBJECTS}/APTransaction`, {
			data: {
				invoiceNumber: `E2E-API-${RUN}-${++seq}`,
				vendorId: 'payee-e2e',
				invoiceDate: '2026-09-01',
				dueDate: '2026-10-01',
				currency: 'EUR',
				taxAmount: 315,
				totalAmount: total,
				state: 'received',
				administrationId,
				lines: [
					{
						description: 'Consultancy September',
						accountNumber: '4000',
						amount: 1500,
					},
				],
			},
		})
		expect(res.status(), await res.text()).toBeLessThan(300)
		const id = idOf((await res.json()) as OrObject)
		invoices.push(id)
		return id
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
	 * Open the invoice and press Issue / post invoice.
	 *
	 * @param page The page.
	 * @param id   The invoice id.
	 */
	async function pressIssue(page: Page, id: string): Promise<void> {
		await page.goto(`${APP}/bookkeeping/ap-transactions/${id}`)
		await expect(page.locator('main')).toContainText('Consultancy September', {
			timeout: 30_000,
		})
		await page.getByRole('button', { name: 'More' }).click()
		const transition = page.waitForResponse(
			(r) =>
				r.request().method() === 'POST'
				&& r.url().includes(`/objects/${id}/transition`),
		)
		await page.getByRole('menuitem', { name: 'Issue / post invoice' }).click()
		await transition
	}

	/**
	 * The Status value of the detail page.
	 *
	 * @param page The page.
	 * @return Its locator.
	 */
	function statusField(page: Page) {
		return page
			.locator('main')
			.getByText(/^(draft|received|issued)$/)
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
		for (const id of invoices) {
			const res = await api.get(`${OBJECTS}/APTransaction/${id}`)
			if (res.ok() && ((await res.json()) as OrObject).state === 'received') {
				await api.delete(`${OBJECTS}/APTransaction/${id}`)
			}
		}
		await api.dispose()
	})

	// @e2e bookkeeping-accounts-payable-core::a-bookkeeper-issues-a-received-supplier-invoice
	// @e2e bookkeeping-accounts-payable-core::issuing-a-balanced-ap-invoice-materialises-gl
	test('a received invoice that adds up is issued and posts one balanced transaction', async ({
		page,
	}) => {
		const id = await received(1815)
		await pressIssue(page, id)
		await expect(statusField(page)).toHaveText('issued', { timeout: 30_000 })
		await expect(page.getByTestId('cn-lifecycle-actions-error')).toHaveCount(0)

		const invoice = await stored('APTransaction', id)
		expect(invoice.state).toBe('issued')
		const transactionId = String(invoice.glTransactionId ?? '')
		expect(transactionId, 'the invoice references its GL transaction').not.toBe(
			'',
		)
		expect((await stored('GLTransaction', transactionId)).state).toBe('posted')

		const res = await api.get(
			`${OBJECTS}/GLLine?transactionId=${transactionId}&_limit=50`,
		)
		const lines = ((await res.json()) as { results: OrObject[] }).results
		const cents = (side: string) =>
			lines
				.filter((l) => l.side === side)
				.reduce((sum, l) => sum + Math.round(Number(l.amount) * 100), 0)
		expect(cents('debit')).toBe(181500)
		expect(cents('credit')).toBe(181500)
		expect(
			lines.some(
				(l) =>
					l.accountNumber === '4000'
					&& l.side === 'debit'
					&& Number(l.amount) === 1500,
			),
		).toBe(true)
		expect(lines.filter((l) => l.side === 'credit')).toHaveLength(1)
	})

	test('a received invoice whose total does not add up is refused and stays received', async ({
		page,
	}) => {
		const id = await received(1850)
		await pressIssue(page, id)
		await expect(page.getByTestId('cn-lifecycle-actions-error')).toHaveText(
			/cannot be issued.*do not add up/,
			{ timeout: 30_000 },
		)
		await page.reload()
		await expect(statusField(page)).toHaveText('received', { timeout: 30_000 })
		const invoice = await stored('APTransaction', id)
		expect(invoice.state).toBe('received')
		expect(invoice.glTransactionId ?? null).toBeNull()
	})
})
