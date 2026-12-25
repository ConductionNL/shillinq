/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Playwright e2e: the bookkeeper presses "Prepare return" for Q3 2026 and the
 * return adds up the period's postings per box: box 1b holds EUR 10,000 and
 * EUR 900, box 5b holds EUR 1,020 and the amount payable is EUR -120.
 *
 * The ledger of the scenario is posted through the object API first (one
 * posted transaction dated 2026-08-15 with the sales at the low tariff and
 * the purchases at the high and the low tariff). Both the postings and the
 * prepared return are removed again afterwards.
 *
 * @spec openspec/specs/bookkeeping-vat-btw-filing/spec.md
 *
 * @e2e bookkeeping-vat-btw-filing::a-quarterly-return-aggregates-the-period-s-postings
 */

import type { APIRequestContext } from '@playwright/test'

import { expect, test } from '@playwright/test'

const PAGE = '/index.php/apps/shillinq/vat-returns'
const OBJECTS = '/index.php/apps/openregister/api/objects/shillinq'
const API = '/index.php/apps/shillinq/api'
const HEADERS = { 'OCS-APIRequest': 'true' }

/** [account, side, amount, box, kind, tariff] of the scenario's ledger lines. */
const LINES: Array<[string, string, number, string, string, string]> = [
	['8000', 'credit', 10000, '1b', 'base', 'low'],
	['1500', 'credit', 900, '1b', 'vat', 'low'],
	['4000', 'debit', 4000, '5b', 'base', 'high'],
	['1230', 'debit', 840, '5b', 'vat', 'high'],
	['4001', 'debit', 2000, '5b', 'base', 'low'],
	['1230', 'debit', 180, '5b', 'vat', 'low'],
]

test.describe('a quarterly return prepared from the books', () => {
	const created: Array<{ schema: string; id: string }> = []
	let returnId = ''
	let token = ''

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

	test.beforeAll(async ({ request }) => {
		const html = await (await request.get('/index.php/apps/shillinq/')).text()
		token = html.match(/data-requesttoken="([^"]+)"/)?.[1] ?? ''
		const context = await request.get(`${API}/administrations/context`, {
			headers: HEADERS,
		})
		const administrationId = String(
			((await context.json()) as { activeAdministrationId?: string })
				.activeAdministrationId ?? '',
		)
		expect(administrationId).not.toBe('')
		const tag = Date.now().toString(36)
		const transactionId = await write(request, 'GLTransaction', {
			administrationId,
			postingDate: '2026-08-15',
			state: 'posted',
			transactionNumber: `E2E-PREP-${tag}`,
			periodId: `e2e-${tag}`,
			description: 'e2e prepare return',
		})
		let lineNumber = 0
		for (const [accountNumber, side, amount, box, kind, tariff] of LINES) {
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
	})

	test.afterAll(async ({ request }) => {
		const headers = { ...HEADERS, requesttoken: token }
		if (returnId !== '') {
			await request.delete(`${OBJECTS}/BtwAangifte/${returnId}`, { headers })
		}
		for (const { schema, id } of created.reverse()) {
			await request.delete(`${OBJECTS}/${schema}/${id}`, { headers })
		}
	})

	// @e2e bookkeeping-vat-btw-filing::a-quarterly-return-aggregates-the-period-s-postings
	test('Prepare return for Q3 2026 shows box 1b, box 5b and the amount payable', async ({
		page,
		request,
	}) => {
		await page.goto(PAGE)
		const trigger = page.getByRole('button', { name: /Prepare return/ }).first()
		if (!(await trigger.isVisible().catch(() => false))) {
			await page
				.getByRole('button', { name: /^(Actions|Acties)$/i })
				.first()
				.click()
			await page.getByRole('menuitem', { name: /Prepare return/ }).click()
		} else {
			await trigger.click()
		}

		const dialog = page.getByTestId('prepare-vat-return-modal')
		await expect(dialog).toBeVisible()
		await dialog.getByLabel('Year', { exact: true }).fill('2026')
		await dialog
			.getByTestId('prepare-number')
			.locator('input')
			.or(dialog.getByLabel(/Quarter/))
			.fill('3')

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

		await expect(dialog.getByTestId('prepare-created')).toContainText(
			'BTW collected EUR 900.00, input tax EUR 1020.00',
		)

		// The boxes behind the return: 1b holds 10,000 and 900, 5b the input tax.
		const lines = await request.get(
			`${API}/vat-returns/${returnId}/declarations`,
			{
				headers: HEADERS,
			},
		)
		expect(lines.ok(), await lines.text()).toBe(true)
		const decl = await lines.json()
		const rows: Array<Record<string, unknown>> =
			decl.data ?? decl.results ?? decl
		const box = (b: string) => rows.find((r) => r.returnBox === b)
		expect(Number(box('1b')?.totalTaxableAmount)).toBe(10000)
		expect(Number(box('1b')?.totalVATAmount)).toBe(900)
		expect(Number(box('5b')?.totalVATAmount)).toBe(1020)

		const header = await request.get(`${API}/vat-returns/${returnId}`, {
			headers: HEADERS,
		})
		const ret = await header.json()
		const data = ret.data ?? ret
		// vatBalance is paid minus collected (a negative one is an amount to pay);
		// the position reads the other way round: payable = collected - paid.
		expect(Number(data.vatBalance)).toBe(120)
		const position = await request.get(
			`${API}/vat-position?administrationId=${encodeURIComponent(String(data.administrationId))}&period=2026-Q3`,
			{ headers: HEADERS },
		)
		expect(Number((await position.json()).data.payable)).toBe(-120)
	})
})
