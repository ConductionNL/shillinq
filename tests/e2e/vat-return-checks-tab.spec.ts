/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Playwright e2e: the Checks tab on a BTW return (REQ-TVRB-001).
 *
 * A draft return for a past quarter (prepared through the app's own endpoint,
 * removed again afterwards) is opened from the BTW index. Its sidebar opens
 * from the page's More menu and carries the Checks tab, which names each of
 * the six checks with a written state (Passed, Failed or Warning), not only a
 * colour.
 *
 * Not covered here, and so not marked: the scenarios that need a posted
 * purchase line without a tariff (the failing check naming its transaction)
 * or a configured SBR connector (Submit reaching the state submitted).
 *
 * @spec openspec/specs/bookkeeping-vat-btw-filing/spec.md
 */

import { expect, test } from '@playwright/test'

const API = '/index.php/apps/shillinq/api'
const OBJECTS = '/index.php/apps/openregister/api/objects/shillinq/BtwAangifte'
const HEADERS = { 'OCS-APIRequest': 'true' }
const YEAR = 2020 + (Math.floor(Date.now() / 1000) % 5)
const QUARTER = 1 + (Math.floor(Date.now() / 11) % 4)
const RETURN_NUMBER = `NL-${YEAR}-Q${QUARTER}`

const CHECK_NAMES = [
	'Every VAT line has a box',
	'Posted VAT equals base times rate',
	'The VAT accounts agree with the return',
	'Nothing in the period is still a draft',
	'The previous return is submitted',
	'Reverse-charge VAT is owed and deducted',
]

test.use({ viewport: { width: 1700, height: 1000 } })

test.describe('a BTW return: the Checks tab', () => {
	let returnId = ''

	test.beforeAll(async ({ request }) => {
		const context = await request.get(`${API}/administrations/context`, {
			headers: HEADERS,
		})
		const administrationId = String(
			((await context.json()) as { activeAdministrationId?: string | null })
				.activeAdministrationId ?? '',
		)
		test.skip(
			administrationId === '',
			'the e2e user works in no administration on this stack',
		)
		const found = await request.get(
			`${OBJECTS}?returnNumber=${RETURN_NUMBER}&_limit=50`,
			{ headers: HEADERS },
		)
		for (const row of (
			(await found.json().catch(() => ({}))) as {
				results?: Array<Record<string, any>>
			}
		).results ?? []) {
			const id = row.id ?? row['@self']?.id
			if (id && row.returnNumber === RETURN_NUMBER) {
				await request.delete(`${OBJECTS}/${id}`, { headers: HEADERS })
			}
		}
		const created = await request.post(`${API}/vat-returns`, {
			headers: HEADERS,
			data: {
				administrationId,
				period: 'quarter',
				periodYear: YEAR,
				periodNumber: QUARTER,
				regime: 'standard',
			},
		})
		expect(created.status(), await created.text()).toBeLessThan(300)
		const body = await created.json()
		const saved = body.data ?? body
		returnId = String(saved.id ?? saved['@self']?.id ?? saved.uuid ?? '')
	})

	test.afterAll(async ({ request }) => {
		if (returnId !== '') {
			await request.delete(`${OBJECTS}/${returnId}`, { headers: HEADERS })
		}
	})

	test('the sidebar opens on a Checks tab that names every check with a written state', async ({
		page,
	}) => {
		await page.goto('/index.php/apps/shillinq/vat-returns')
		const row = page
			.locator('tr[data-testid="cn-object-row"]')
			.filter({ hasText: RETURN_NUMBER })
		await expect(row).toHaveCount(1, { timeout: 30_000 })
		await row.locator('a[data-testid="cn-row-link"]').first().click()
		await expect(page.getByTestId('cn-detail-page')).toBeVisible({
			timeout: 15_000,
		})

		await page.getByRole('button', { name: 'More' }).click()
		await page.getByRole('menuitem', { name: 'Open sidebar' }).click()
		await page
			.getByTestId('cn-object-sidebar-tab-checks')
			.waitFor({ state: 'attached', timeout: 15_000 })
		await expect(page.getByRole('tab', { name: /Checks/ })).toBeVisible()

		const panel = page.getByTestId('vat-return-checks')
		await expect(panel).toBeVisible({ timeout: 30_000 })
		const rows = panel.locator('[data-testid^="vat-return-check-"]')
		await expect(rows).toHaveCount(CHECK_NAMES.length, { timeout: 30_000 })
		const texts = (await rows.allInnerTexts()).map((t) =>
			t
				.split('\n')
				.map((l) => l.trim())
				.filter(Boolean),
		)
		expect(texts.map((t) => t[0])).toEqual(CHECK_NAMES)
		for (const [name, state] of texts) {
			expect(state, `${name} states its outcome in words`).toMatch(
				/^(Passed|Failed|Warning)/,
			)
		}
	})
})
