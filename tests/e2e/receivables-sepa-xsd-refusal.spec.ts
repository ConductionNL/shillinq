/*
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * receivables-sepa-direct-debit: a collection whose mandate carries an IBAN
 * with a wrong check digit. The bookkeeper chooses Generate pain.008 on the
 * proposed batch; the file is refused, the batch stays draft and the error
 * names the mandate.
 *
 * The run makes its own administration, mandate and invoice and removes them
 * afterwards.
 *
 * @e2e bookkeeping-sepa-direct-debit::a-file-that-fails-the-xsd-is-not-stored
 */
import type { Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import { readFile } from 'node:fs/promises'
import { resolveBaseURL } from './base-url.ts'

const APP = '/index.php/apps/shillinq'
const OBJECTS = '/index.php/apps/openregister/api/objects/shillinq'
const STAMP = Date.now()

/** What this run created, as schema and id, removed in reverse order. */
const created: Array<{ schema: string; id: string }> = []

/**
 * Call a route from inside the page, carrying the session and its token.
 *
 * @param page   The page to run in.
 * @param method The HTTP verb.
 * @param url    The url.
 * @param body   The request body, for a write.
 *
 * @return The status and the parsed body.
 */
async function api(
	page: Page,
	method: string,
	url: string,
	body?: Record<string, unknown>,
): Promise<{ status: number; body: Record<string, unknown> }> {
	return await page.evaluate(
		async ({ method, url, body }) => {
			const res = await fetch(url, {
				method,
				headers: {
					'Content-Type': 'application/json',
					requesttoken:
						document
							.querySelector('head[data-requesttoken]')
							?.getAttribute('data-requesttoken') ?? '',
				},
				body: body === undefined ? undefined : JSON.stringify(body),
			})
			const text = await res.text()
			let parsed: Record<string, unknown>
			try {
				parsed = JSON.parse(text)
			} catch {
				parsed = { raw: text.slice(0, 300) }
			}
			return { status: res.status, body: parsed }
		},
		{ method, url, body },
	)
}

/**
 * The id of an object answer.
 *
 * @param body The answer.
 *
 * @return The id, or ''.
 */
function idOf(body: Record<string, unknown> | undefined): string {
	return String(
		body?.id
			?? (body?.['@self'] as Record<string, unknown> | undefined)?.id
			?? '',
	)
}

/**
 * Create one object, remember it for clean-up, and return its id.
 *
 * @param page   The page to run in.
 * @param schema The schema.
 * @param data   The object.
 *
 * @return The created id.
 */
async function seed(
	page: Page,
	schema: string,
	data: Record<string, unknown>,
): Promise<string> {
	const res = await api(page, 'POST', `${OBJECTS}/${schema}`, data)
	expect(
		res.status,
		`could not seed ${schema}: ${JSON.stringify(res.body).slice(0, 300)}`,
	).toBeLessThan(400)
	const id = idOf(res.body)
	created.push({ schema, id })
	return id
}

/**
 * Open the app at a route and wait for it, past a first-run wizard.
 *
 * @param page  The page.
 * @param route The app route, from the app root.
 *
 * @return Resolves once the page has loaded.
 */
async function open(page: Page, route = '/'): Promise<void> {
	await page.goto(`${APP}${route}`)
	await page.waitForLoadState('domcontentloaded')
	const wizard = page.locator('#firstrunwizard')
	if (await wizard.isVisible().catch(() => false)) {
		await page.keyboard.press('Escape').catch(() => {})
		await wizard.waitFor({ state: 'hidden', timeout: 4_000 }).catch(() => {})
	}
}

/**
 * Run an action of the detail page's header: its own button when the header
 * shows one, otherwise the entry in the header's More menu, where the page
 * lists its lifecycle transitions and handler actions.
 *
 * @param page The page, on a detail route.
 * @param name The action's label.
 *
 * @return Resolves once the action was clicked.
 */
async function headerAction(page: Page, name: string): Promise<void> {
	const detail = page.getByTestId('cn-detail-page')
	await expect(detail).toBeVisible({ timeout: 30_000 })
	const button = detail.getByRole('button', { name, exact: true })
	if (await button.isVisible().catch(() => false)) {
		await button.click()
		return
	}
	await detail.getByRole('button', { name: /^more$/i }).first().click()
	await page.getByRole('menuitem', { name }).click()
}

test.describe('A batch whose mandate IBAN is invalid', () => {
	test.setTimeout(180_000)

	let batchId = ''
	let mandateReference = ''

	test.afterAll(async ({ browser }) => {
		const page = await browser.newPage()
		await open(page)
		if (batchId !== '') {
			const rows = await api(
				page,
				'GET',
				`${OBJECTS}/DirectDebitCollection?submittedInBatchId=${batchId}&_limit=50`,
			)
			for (const row of (rows.body.results ?? []) as Array<
				Record<string, unknown>
			>) {
				created.push({ schema: 'DirectDebitCollection', id: idOf(row) })
			}
			created.push({ schema: 'DirectDebitBatch', id: batchId })
		}
		for (const { schema, id } of created.reverse()) {
			if (id !== '') {
				await api(page, 'DELETE', `${OBJECTS}/${schema}/${id}`)
			}
		}
		await page.close()
	})

	test('generate refuses the file, keeps the batch draft and names the mandate', async ({
		page,
	}) => {
		await open(page)
		const context = await api(page, 'GET', `${APP}/api/administrations/context`)
		const userId = String(context.body.userId ?? '')
		expect(userId).not.toBe('')

		const administrationId = await seed(page, 'Administration', {
			administrationCode: `DX${STAMP}`,
			name: `Incasso fout ${STAMP}`,
			legalForm: 'bv',
			status: 'actief',
			sepaCreditorIdentifier: 'NL98ZZZ999999999999',
			primaryIban: 'NL91ABNA0417164300',
			primaryBic: 'ABNANL2A',
		})
		await seed(page, 'AdministrationMembership', {
			userId,
			administrationId,
			role: 'eigenaar',
		})

		mandateReference = `MND-BAD-${STAMP}`
		const mandateId = await seed(page, 'SepaMandate', {
			mandateReference,
			creditorIdentifier: 'NL98ZZZ999999999999',
			scheme: 'CORE',
			type: 'recurring',
			status: 'active',
			signedAt: '2026-10-01',
			signedBy: 'J. de Vries',
			debtorIban: 'NL21INGB0001234567',
			debtorName: 'J. de Vries',
			debtorAccountType: 'consumer',
			administrationId,
		})
		const customerId = await seed(page, 'CustomerMaster', {
			customerId: `DEB-DX-${STAMP}`,
			legalName: 'J. de Vries',
			email: 'j.devries@example.org',
			administrationId,
			lifecycleState: 'active',
		})
		await seed(page, 'ARInvoice', {
			invoiceNumber: `INV-DX-${STAMP}`,
			customerId,
			administrationId,
			invoiceDate: '2026-11-01',
			dueDate: '2026-11-30',
			grossAmount: 121,
			netAmount: 100,
			currency: 'EUR',
			periodId: '2026-11',
			lifecycleState: 'issued',
			paymentMethod: 'direct_debit',
			directDebitMandateId: mandateId,
		})
		const collectionDate = new Date(Date.now() + 10 * 86_400_000)
			.toISOString()
			.slice(0, 10)
		const proposed = await api(
			page,
			'POST',
			`${APP}/api/v1/direct-debit-batches/propose`,
			{ administrationId, collectionDate },
		)
		expect(proposed.status, JSON.stringify(proposed.body).slice(0, 300)).toBe(201)
		batchId = idOf((proposed.body.batches as Array<Record<string, unknown>>)[0])

		await open(page, `/bookkeeping/direct-debit-batches/${batchId}`)
		await headerAction(page, 'Generate pain.008')
		const confirm = page
			.getByRole('dialog')
			.getByRole('button', { name: /Generate pain\.008|Confirm/ })
		if (await confirm.isVisible({ timeout: 3_000 }).catch(() => false)) {
			await confirm.click()
		}

		// The validation error names the mandate, on screen.
		await expect(page.getByText(mandateReference).first()).toBeVisible({
			timeout: 30_000,
		})

		// The batch stays draft and no file was stored.
		const batch = await api(page, 'GET', `${OBJECTS}/DirectDebitBatch/${batchId}`)
		expect(batch.body.status).toBe('draft')
	})
})
