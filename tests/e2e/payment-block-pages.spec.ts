/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Playwright e2e: payment blocks set from the invoice and supplier detail pages.
 *
 *   1. a bookkeeper blocks an overdue supplier invoice with a reason; the page
 *      shows it as payment blocked with that reason and the invoice keeps its
 *      state (REQ-BPR-002);
 *   2. the Block payment dialog refuses an empty reason and saves nothing
 *      (REQ-BPR-002);
 *   3. a bookkeeper blocks a supplier; the supplier shows as payment blocked
 *      and a new invoice from that supplier can still be written (REQ-BPR-004).
 *
 * Records are written over the OpenRegister object API with the suite's
 * administrator in the user's active administration and removed afterwards.
 *
 * @spec openspec/specs/payment-control-guards/spec.md
 *
 * @e2e payment-control-guards::a-bookkeeper-holds-an-invoice-until-the-credit-note-arrives
 * @e2e payment-control-guards::a-block-needs-a-reason
 * @e2e payment-control-guards::a-bookkeeper-blocks-a-supplier-whose-iban-changed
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
	paymentBlocked?: boolean
	paymentBlockReason?: string | null
	'@self'?: { id?: string }
}

test.describe('Payment blocks on the invoice and supplier pages', () => {
	test.describe.configure({ mode: 'serial' })

	let api: APIRequestContext
	let administrationId = ''
	const created: Array<[string, string]> = []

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
	 * Write an object and remember it for the clean-up.
	 *
	 * @param schema The schema slug.
	 * @param data   The object body.
	 * @return The new id.
	 */
	async function make(
		schema: string,
		data: Record<string, unknown>,
	): Promise<string> {
		let last = ''
		for (let attempt = 0; attempt < 4; attempt++) {
			const res = await api.post(`${OBJECTS}/${schema}`, {
				data: { ...data, administrationId },
			})
			if (res.status() < 300) {
				const id = idOf((await res.json()) as OrObject)
				created.push([schema, id])
				return id
			}
			last = `${res.status()} ${await res.text()}`
			await new Promise((resolve) => setTimeout(resolve, 1000))
		}
		throw new Error(`${schema} was not created: ${last}`)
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
	 * An overdue received supplier invoice.
	 *
	 * @return The invoice id.
	 */
	async function overdueInvoice(): Promise<string> {
		return make('APTransaction', {
			invoiceNumber: `E2E-BLOCK-${RUN}`,
			vendorId: 'payee-e2e',
			invoiceDate: '2026-01-05',
			dueDate: '2026-02-04',
			currency: 'EUR',
			taxAmount: 105,
			totalAmount: 605,
			state: 'received',
			lines: [
				{
					description: 'Cleaning January',
					accountNumber: '4000',
					amount: 500,
				},
			],
		})
	}

	/**
	 * Open a detail page and press Block payment in its header.
	 *
	 * @param page The page.
	 * @param path The detail path.
	 * @param text A text of the page, awaited before pressing.
	 */
	async function openBlockDialog(
		page: Page,
		path: string,
		text: string,
	): Promise<void> {
		await page.goto(`${APP}${path}`)
		await expect(page.locator('main')).toContainText(text, { timeout: 30_000 })
		await page.getByRole('button', { name: 'More' }).click()
		await page.getByRole('menuitem', { name: 'Block payment' }).click()
		await expect(page.getByRole('dialog')).toBeVisible({ timeout: 15_000 })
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
		for (const [schema, id] of created.reverse()) {
			await api.delete(`${OBJECTS}/${schema}/${id}`)
		}
		await api.dispose()
	})

	// @e2e payment-control-guards::a-bookkeeper-holds-an-invoice-until-the-credit-note-arrives
	test('an overdue invoice is blocked with a reason and keeps its state', async ({
		page,
	}) => {
		const id = await overdueInvoice()
		await openBlockDialog(
			page,
			`/bookkeeping/ap-transactions/${id}`,
			'Cleaning January',
		)
		const dialog = page.getByRole('dialog')
		await dialog.getByRole('textbox').fill('Wacht op creditnota')
		const saved = page.waitForResponse(
			(r) =>
				r.request().method() === 'POST'
				&& r.url().includes(`/payment-blocks/APTransaction/${id}`),
		)
		await dialog.getByRole('button', { name: 'Block payment' }).click()
		expect((await saved).status()).toBe(200)

		await page.goto(`${APP}/bookkeeping/ap-transactions/${id}`)
		await expect(page.locator('main')).toContainText('Wacht op creditnota', {
			timeout: 30_000,
		})
		await page.getByRole('button', { name: 'More' }).click()
		await expect(
			page.getByRole('menuitem', { name: 'Release payment' }),
		).toBeVisible()

		const invoice = await stored('APTransaction', id)
		expect(invoice.paymentBlocked).toBe(true)
		expect(invoice.paymentBlockReason).toBe('Wacht op creditnota')
		expect(invoice.state).toBe('received')
	})

	// @e2e payment-control-guards::a-block-needs-a-reason
	test('the block dialog refuses an empty reason and saves nothing', async ({
		page,
	}) => {
		const id = await overdueInvoice()
		await openBlockDialog(
			page,
			`/bookkeeping/ap-transactions/${id}`,
			'Cleaning January',
		)
		const dialog = page.getByRole('dialog')
		let posted = false
		page.on('request', (r) => {
			if (r.method() === 'POST' && r.url().includes('/payment-blocks/')) {
				posted = true
			}
		})
		// Confirming is not possible while the reason is empty.
		const confirm = dialog.getByTestId('cn-action-dialog-confirm')
		await expect(confirm).toBeDisabled()
		await confirm.click({ force: true })
		await page.waitForTimeout(1500)

		await expect(dialog).toBeVisible()
		await expect(dialog).toContainText(/reason/i)
		expect(posted, 'no request is sent without a reason').toBe(false)
		const invoice = await stored('APTransaction', id)
		expect(invoice.paymentBlocked ?? false).toBe(false)
	})

	// @e2e payment-control-guards::a-bookkeeper-blocks-a-supplier-whose-iban-changed
	test('a supplier is blocked with a reason and can still be invoiced', async ({
		page,
	}) => {
		const payeeId = await make('Payee', {
			name: `Schoonmaakbedrijf De Vries ${RUN}`,
			payeeType: 'supplier',
			vendorNumber: `V-${RUN}`,
			lifecycleState: 'active',
		})
		await openBlockDialog(
			page,
			`/bookkeeping/payees/${payeeId}`,
			'Schoonmaakbedrijf De Vries',
		)
		const dialog = page.getByRole('dialog')
		await dialog.getByRole('textbox').fill('IBAN change under verification')
		const saved = page.waitForResponse(
			(r) =>
				r.request().method() === 'POST'
				&& r.url().includes(`/payment-blocks/Payee/${payeeId}`),
		)
		await dialog.getByRole('button', { name: 'Block payment' }).click()
		expect((await saved).status()).toBe(200)

		await page.goto(`${APP}/bookkeeping/payees/${payeeId}`)
		await expect(page.locator('main')).toContainText(
			'IBAN change under verification',
			{ timeout: 30_000 },
		)
		await page.getByRole('button', { name: 'More' }).click()
		await expect(
			page.getByRole('menuitem', { name: 'Release payment' }),
		).toBeVisible()
		const payee = await stored('Payee', payeeId)
		expect(payee.paymentBlocked).toBe(true)

		// The block stops payments only: an invoice from the supplier is still written.
		const res = await api.post(`${OBJECTS}/APTransaction`, {
			data: {
				invoiceNumber: `E2E-BLOCK-NEW-${RUN}`,
				vendorId: payeeId,
				invoiceDate: '2026-09-01',
				dueDate: '2026-10-01',
				currency: 'EUR',
				taxAmount: 21,
				totalAmount: 121,
				state: 'received',
				administrationId,
				lines: [
					{
						description: 'Cleaning September',
						accountNumber: '4000',
						amount: 100,
					},
				],
			},
		})
		expect(res.status(), await res.text()).toBeLessThan(300)
		created.push(['APTransaction', idOf((await res.json()) as OrObject)])
	})
})
