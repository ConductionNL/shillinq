/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Playwright e2e: a prepared return holds every rate of its quarter, books an
 * intra-EU purchase as reverse-charge, and its balance follows collected
 * minus paid VAT.
 *
 * Each test posts its own ledger (one posted transaction) through the object
 * API into a quarter of 2026, prepares the return through the "Prepare
 * return" dialog, reads the declarations back, and removes postings and
 * return again.
 *
 * @spec openspec/specs/bookkeeping-vat-btw-filing/spec.md
 *
 * @e2e bookkeeping-vat-btw-filing::one-return-holds-every-rate
 * @e2e bookkeeping-vat-btw-filing::an-intra-eu-purchase-is-reverse-charged
 * @e2e bookkeeping-vat-btw-filing::collected-vat-exceeds-paid-vat
 * @e2e bookkeeping-vat-btw-filing::declaration-totals-match-their-lines
 * @e2e bookkeeping-vat-btw-filing::a-kor-return-has-zero-totals
 */

import type { APIRequestContext, Page } from '@playwright/test'

import { expect, test } from '@playwright/test'

const PAGE = '/index.php/apps/shillinq/vat-returns'
const OBJECTS = '/index.php/apps/openregister/api/objects/shillinq'
const API = '/index.php/apps/shillinq/api'
const HEADERS = { 'OCS-APIRequest': 'true' }

type Line = [string, string, number, string, string, string]

test.describe.configure({ mode: 'serial' })

test.describe('returns prepared from the books', () => {
	let token = ''
	let administrationId = ''
	let created: Array<{ schema: string; id: string }> = []
	let returnId = ''

	async function write(
		request: APIRequestContext,
		schema: string,
		data: Record<string, unknown>,
	): Promise<string> {
		const res = await request.post(`${OBJECTS}/${schema}`, {
			headers: { ...HEADERS, requesttoken: token },
			data,
		})
		expect(res.ok(), await res.text()).toBe(true)
		const body = await res.json()
		const id = String(body.id ?? body['@self']?.id ?? '')
		created.push({ schema, id })
		return id
	}

	async function post(
		request: APIRequestContext,
		date: string,
		lines: Line[],
	): Promise<void> {
		const tag = Date.now().toString(36)
		const transactionId = await write(request, 'GLTransaction', {
			administrationId,
			postingDate: date,
			state: 'posted',
			transactionNumber: `E2E-RATES-${tag}`,
			periodId: `e2e-${tag}`,
			description: 'e2e prepared return',
		})
		let lineNumber = 0
		for (const [accountNumber, side, amount, box, kind, tariff] of lines) {
			lineNumber += 1
			await write(request, 'GLLine', {
				lineNumber,
				transactionId,
				administrationId,
				accountNumber,
				side,
				amount,
				vatReturnBox: box,
				vatAmountKind: kind,
				vatTariffCode: tariff,
			})
		}
	}

	/** Press Prepare for the quarter in the dialog and return the declarations. */
	async function prepare(
		page: Page,
		request: APIRequestContext,
		quarter: string,
		regime = '',
	): Promise<Array<Record<string, unknown>>> {
		await page.goto(PAGE)
		const trigger = page.getByRole('button', { name: /Prepare return/ }).first()
		if (await trigger.isVisible().catch(() => false)) {
			await trigger.click()
		} else {
			await page
				.getByRole('button', { name: /^(Actions|Acties)$/i })
				.first()
				.click()
			await page.getByRole('menuitem', { name: /Prepare return/ }).click()
		}
		const dialog = page.getByTestId('prepare-vat-return-modal')
		await expect(dialog).toBeVisible()
		await dialog.getByLabel('Year', { exact: true }).fill('2026')
		await dialog.getByLabel(/Quarter/).fill(quarter)
		if (regime !== '') {
			const select = dialog.getByLabel('Regime', { exact: true })
			await select.click()
			await select.fill('Small')
			await page.keyboard.press('Enter')
		}
		const prepared = page.waitForResponse(
			(r) =>
				r.request().method() === 'POST'
				&& r.url().includes('/api/vat-returns'),
		)
		await dialog.getByTestId('prepare-submit').click()
		const response = await prepared
		expect(response.status(), await response.text()).toBeLessThan(300)
		const body = await response.json()
		returnId = String(body.id ?? body.data?.id ?? body['@self']?.id ?? '')
		await expect(dialog.getByTestId('prepare-created')).toBeVisible()
		const res = await request.get(
			`${API}/vat-returns/${returnId}/declarations`,
			{
				headers: HEADERS,
			},
		)
		expect(res.ok(), await res.text()).toBe(true)
		const decl = await res.json()
		return decl.data ?? decl.results ?? decl
	}

	test.beforeAll(async ({ request }) => {
		const html = await (await request.get('/index.php/apps/shillinq/')).text()
		token = html.match(/data-requesttoken="([^"]+)"/)?.[1] ?? ''
		const context = await request.get(`${API}/administrations/context`, {
			headers: HEADERS,
		})
		administrationId = String(
			((await context.json()) as { activeAdministrationId?: string })
				.activeAdministrationId ?? '',
		)
		expect(administrationId).not.toBe('')
	})

	test.afterEach(async ({ request }) => {
		const headers = { ...HEADERS, requesttoken: token }
		if (returnId !== '') {
			await request.delete(`${OBJECTS}/BtwAangifte/${returnId}`, { headers })
		}
		for (const { schema, id } of created.reverse()) {
			await request.delete(`${OBJECTS}/${schema}/${id}`, { headers })
		}
		created = []
		returnId = ''
	})

	// @e2e bookkeeping-vat-btw-filing::one-return-holds-every-rate
	// @e2e bookkeeping-vat-btw-filing::an-intra-eu-purchase-is-reverse-charged
	test('Q2 sales at 21% and 9%, an export and an intra-EU purchase give one declaration per box', async ({
		page,
		request,
	}) => {
		await post(request, '2026-05-10', [
			['8000', 'credit', 10000, '1a', 'base', 'high'],
			['1500', 'credit', 2100, '1a', 'vat', 'high'],
			['8010', 'credit', 1000, '1b', 'base', 'low'],
			['1510', 'credit', 90, '1b', 'vat', 'low'],
			['8020', 'credit', 500, '3a', 'base', 'export'],
			['4500', 'debit', 800, '4b', 'base', 'intra-eu-acquisition'],
			['1520', 'credit', 168, '4b', 'vat', 'intra-eu-acquisition'],
			['1230', 'debit', 168, '5b', 'vat', 'high'],
		])
		const rows = await prepare(page, request, '2')
		const byBox = (b: string) => rows.find((r) => r.returnBox === b)
		expect(byBox('1a')?.type).toBe('collected')
		expect(Number(byBox('1a')?.totalVATAmount)).toBe(2100)
		expect(byBox('1b')?.type).toBe('collected')
		expect(Number(byBox('1b')?.totalVATAmount)).toBe(90)
		expect(byBox('3a')?.type).toBe('collected')
		expect(Number(byBox('3a')?.totalTaxableAmount)).toBe(500)
		// The EU purchase: a reverse-charge declaration, base 800 and VAT 168.
		expect(byBox('4b')?.type).toBe('reverse-charge')
		expect(Number(byBox('4b')?.totalTaxableAmount)).toBe(800)
		expect(Number(byBox('4b')?.totalVATAmount)).toBe(168)
		// The input tax of that purchase is deducted in 5b.
		expect(byBox('5b')?.type).toBe('paid')
		expect(Number(byBox('5b')?.totalVATAmount)).toBe(168)
	})

	// @e2e bookkeeping-vat-btw-filing::collected-vat-exceeds-paid-vat
	test('Q1 with 2,100.00 VAT collected and 600.00 paid has a vat balance of -1,500.00', async ({
		page,
		request,
	}) => {
		await post(request, '2026-02-10', [
			['8000', 'credit', 10000, '1a', 'base', 'high'],
			['1500', 'credit', 2100, '1a', 'vat', 'high'],
			['4000', 'debit', 3000, '5b', 'base', 'high'],
			['1230', 'debit', 600, '5b', 'vat', 'high'],
		])
		await prepare(page, request, '1')
		const res = await request.get(`${API}/vat-returns/${returnId}`, {
			headers: HEADERS,
		})
		const data = (await res.json()).data ?? {}
		expect(Number(data.totalVATCollected)).toBe(2100)
		expect(Number(data.totalVATPaid)).toBe(600)
		expect(Number(data.vatBalance)).toBe(-1500)
	})

	// @e2e bookkeeping-vat-btw-filing::declaration-totals-match-their-lines
	test('three lines of 21.00, 42.00 and 63.00 VAT add up to 126.00 in their declaration', async ({
		page,
		request,
	}) => {
		await post(request, '2026-03-05', [
			['1500', 'credit', 21, '1a', 'vat', 'high'],
			['1501', 'credit', 42, '1a', 'vat', 'high'],
			['1502', 'credit', 63, '1a', 'vat', 'high'],
		])
		const rows = await prepare(page, request, '1')
		const box = rows.find((r) => r.returnBox === '1a')
		expect(Number(box?.totalVATAmount)).toBe(126)
		expect(Number(box?.lineCount)).toBe(3)
	})

	// @e2e bookkeeping-vat-btw-filing::a-kor-return-has-zero-totals
	test('a KOR return has zero totals and no VAT lines although the quarter holds postings', async ({
		page,
		request,
	}) => {
		await post(request, '2026-03-05', [
			['8000', 'credit', 10000, '1a', 'base', 'high'],
			['1500', 'credit', 2100, '1a', 'vat', 'high'],
		])
		const rows = await prepare(page, request, '1', 'Small business scheme (KOR)')
		expect(rows.length).toBe(0)
		const res = await request.get(`${API}/vat-returns/${returnId}`, {
			headers: HEADERS,
		})
		const data = (await res.json()).data ?? {}
		expect(data.regime).toBe('kor')
		expect(Number(data.totalVATCollected)).toBe(0)
		expect(Number(data.totalVATPaid)).toBe(0)
		expect(Number(data.vatBalance)).toBe(0)
		const lines = await request.get(`${API}/vat-returns/${returnId}/lines`, {
			headers: HEADERS,
		})
		const body = await lines.json()
		expect((body.data ?? body.results ?? body).length).toBe(0)
	})
})
