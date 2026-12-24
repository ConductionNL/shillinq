/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Playwright e2e: the bookkeeper compares periods on the BTW returns index.
 * Two returns for Q1 and Q2 2026 are registered; the index shows, per row,
 * the period, the regime, the BTW collected, the input tax, the balance and
 * the status.
 *
 * Both returns are removed again afterwards, and ones left behind by an
 * earlier run with the same numbers are removed first.
 *
 * @spec openspec/specs/bookkeeping-vat-btw-filing/spec.md
 *
 * @e2e bookkeeping-vat-btw-filing::the-bookkeeper-compares-periods
 */

import { expect, test } from '@playwright/test'

const PAGE = '/index.php/apps/shillinq/vat-returns'
const OBJECTS = '/index.php/apps/openregister/api/objects/shillinq/BtwAangifte'
const HEADERS = { 'OCS-APIRequest': 'true' }
const STAMP = Date.now()
const Q1 = `E2E-CMP-${STAMP}-Q1`
const Q2 = `E2E-CMP-${STAMP}-Q2`

const RETURNS = [
	{
		returnNumber: Q1,
		startDate: '2026-01-01',
		endDate: '2026-03-31',
		periodNumber: 1,
		totalVATCollected: 2100,
		totalVATPaid: 600,
		vatBalance: -1500,
	},
	{
		returnNumber: Q2,
		startDate: '2026-04-01',
		endDate: '2026-06-30',
		periodNumber: 2,
		totalVATCollected: 800,
		totalVATPaid: 950,
		vatBalance: 150,
	},
]

async function removeByNumber(request: any, number: string): Promise<void> {
	const found = await request.get(`${OBJECTS}?returnNumber=${number}&_limit=50`, {
		headers: HEADERS,
	})
	const body = await found.json().catch(() => ({ results: [] }))
	for (const row of body.results ?? []) {
		const id = row.id ?? row['@self']?.id
		if (id && row.returnNumber === number) {
			await request.delete(`${OBJECTS}/${id}`, { headers: HEADERS })
		}
	}
}

/** The digits of a money cell, so 2.100,00 and €2,100.00 compare equal. */
function digits(cell: string): string {
	return cell.replace(/[^0-9-]/g, '')
}

test.describe('the bookkeeper compares periods', () => {
	test.beforeAll(async ({ request }) => {
		for (const r of RETURNS) {
			await removeByNumber(request, r.returnNumber)
			const body = {
				...r,
				administrationId: 'ADM-001',
				period: 'quarter',
				periodYear: 2026,
				regime: 'standard',
			}
			// A create rolls the totals up from the (absent) lines, so they are
			// entered with an update of the draft afterwards.
			const res = await request.post(OBJECTS, { headers: HEADERS, data: body })
			expect(res.status(), await res.text()).toBeLessThan(300)
			const saved = await res.json()
			const put = await request.put(`${OBJECTS}/${saved.id}`, {
				headers: HEADERS,
				data: body,
			})
			expect(put.status(), await put.text()).toBeLessThan(300)
		}
	})

	test.afterAll(async ({ request }) => {
		for (const r of RETURNS) {
			await removeByNumber(request, r.returnNumber)
		}
	})

	// @e2e bookkeeping-vat-btw-filing::the-bookkeeper-compares-periods
	test('each row shows its period, regime, collected and paid VAT, balance and status', async ({
		page,
	}) => {
		await page.goto(PAGE)
		for (const r of RETURNS) {
			const row = page
				.locator('tr[data-testid="cn-object-row"]')
				.filter({ hasText: r.returnNumber })
			await expect(row).toHaveCount(1, { timeout: 30_000 })
			const cells = (await row.locator('td').allInnerTexts()).map((t) =>
				t.trim(),
			)
			expect(cells, `cells of ${r.returnNumber}`).toContain('quarter')
			expect(cells).toContain('standard')
			expect(cells).toContain('draft')
			expect(cells).toContain(String(r.periodNumber))
			const money = cells.map(digits)
			expect(money).toContain(String(r.totalVATCollected))
			expect(money).toContain(String(r.totalVATPaid))
			expect(money).toContain(String(r.vatBalance))
		}
	})
})
