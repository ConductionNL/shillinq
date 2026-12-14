/*
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Playwright e2e: the VAT rates page (REQ-TVRD-001).
 *
 *   1. a new install has the five tariffs: the page lists high 21%, low 9%,
 *      zero 0%, exempt and reverse charge, each with the Statutory mark;
 *   2. an administrator adds a future rate: "Add BTW-tarief" with a 12%
 *      tariff valid from 2027-01-01 puts it on the page beside the statutory
 *      ones, without the Statutory mark, and a repair run
 *      (`occ maintenance:repair`, which re-runs shillinq's seed step) leaves
 *      it in place.
 *
 * The added tariff carries a per-run code (`mid-12-<stamp>`) so a rerun on the
 * same instance does not collide, and it is deleted again afterwards.
 *
 * @spec openspec/specs/bookkeeping-vat-btw-filing/spec.md
 *
 * @e2e bookkeeping-vat-btw-filing::a-new-install-has-the-five-tariffs
 * @e2e bookkeeping-vat-btw-filing::an-administrator-adds-a-future-rate
 */

import type { Locator, Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import { execFileSync } from 'child_process'
import { occPrefix } from './shared-instance.ts'

const PAGE = '/index.php/apps/shillinq/belastingen/btw-tarieven'
const OBJECTS = '/index.php/apps/openregister/api/objects/shillinq/VatTariff'
const CODE = `mid-12-${Date.now()}`

/**
 * The table row whose code cell reads exactly `code`.
 *
 * @param page The VAT rates page.
 * @param code The tariff code.
 * @return The row.
 */
function rowFor(page: Page, code: string): Locator {
	return page
		.locator('tr[data-testid="cn-object-row"]')
		.filter({
			has: page.locator('td.cn-table-col--title .cn-cell-renderer', {
				hasText: new RegExp(`^\\s*${code}\\s*$`),
			}),
		})
}

/**
 * The Statutory cell of a row: the last boolean cell.
 *
 * @param row A tariff row.
 * @return The check mark shown when the tariff is statutory.
 */
function statutoryMark(row: Locator): Locator {
	return row.locator('.cn-cell-renderer--boolean .cn-cell-renderer__icon--success')
}

/**
 * Open the VAT rates page with every rate in view.
 *
 * @param page The page.
 */
async function openRates(page: Page): Promise<void> {
	await page.goto(PAGE)
	await expect(
		page.locator('tr[data-testid="cn-object-row"]').first(),
	).toBeVisible({ timeout: 30_000 })
}

test.describe('the VAT rates page (REQ-TVRD-001)', () => {
	test.describe.configure({ mode: 'serial' })

	test.afterAll(async ({ request }) => {
		const found = await request.get(
			`${OBJECTS}?code=${encodeURIComponent(CODE)}`,
			{ headers: { 'OCS-APIRequest': 'true' } },
		)
		const body = await found.json().catch(() => ({ results: [] }))
		for (const row of body.results ?? []) {
			const id = row.id ?? row['@self']?.id
			if (id && row.code === CODE) {
				await request.delete(`${OBJECTS}/${id}`, {
					headers: { 'OCS-APIRequest': 'true' },
				})
			}
		}
	})

	// @e2e bookkeeping-vat-btw-filing::a-new-install-has-the-five-tariffs
	test('a new install lists the five statutory tariffs', async ({ page }) => {
		await openRates(page)
		const expected: Array<[string, string]> = [
			['high', '21'],
			['low', '9'],
			['zero', '0'],
			['exempt', '0'],
			['reverse-charge', '0'],
		]
		for (const [code, rate] of expected) {
			const row = rowFor(page, code)
			await expect(row, `${code} is listed`).toHaveCount(1)
			await expect(
				row.locator('.cn-cell-renderer--number'),
				`${code} is ${rate}%`,
			).toHaveText(rate)
			await expect(
				statutoryMark(row),
				`${code} is marked statutory`,
			).toBeVisible()
		}
	})

	// @e2e bookkeeping-vat-btw-filing::an-administrator-adds-a-future-rate
	test('an administrator adds a 12% rate from 2027 and a repair run keeps it', async ({
		page,
	}) => {
		test.setTimeout(240_000)
		await openRates(page)
		await page.getByRole('button', { name: /Add BTW-tarief/ }).click()
		const dialog = page
			.getByRole('dialog')
			.filter({ hasText: 'Create BTW-tarief' })
			.last()
		await expect(dialog).toBeVisible()

		await dialog.locator('#cn-form-code').fill(CODE)
		await dialog.locator('#cn-form-label').fill('Middentarief')
		await dialog
			.locator('#cn-form-description')
			.fill('Middentarief 12 procent vanaf 2027')
		await dialog.locator('#cn-form-rate').fill('0.12')
		await dialog.locator('#cn-form-ratePercentage').fill('12')
		await dialog.locator('#cn-form-effectiveFrom').fill('2027-01-01')
		await dialog.locator('#cn-form-section').fill('1b')
		await dialog.locator('#cn-form-category').click()
		await page
			.getByRole('option', { name: /verlaagd/ })
			.first()
			.click()

		const saved = page.waitForResponse(
			(r) =>
				r.url().includes('/objects/shillinq/')
				&& r.request().method() === 'POST',
		)
		await dialog.getByRole('button', { name: /^Create$/ }).click()
		expect((await saved).status()).toBeLessThan(300)

		const check = async (): Promise<void> => {
			await openRates(page)
			const added = rowFor(page, CODE)
			await expect(added, 'the new tariff is listed').toHaveCount(1, {
				timeout: 20_000,
			})
			await expect(added.locator('.cn-cell-renderer--number')).toHaveText('12')
			await expect(added.locator('time')).toHaveAttribute(
				'datetime',
				/^2027-01-01/,
			)
			await expect(
				statutoryMark(added),
				'an added tariff is not statutory',
			).toHaveCount(0)
			// Beside the statutory tariffs, which are still there.
			await expect(statutoryMark(rowFor(page, 'high'))).toBeVisible()
			await expect(statutoryMark(rowFor(page, 'low'))).toBeVisible()
		}
		await check()

		const [cmd, ...args] = occPrefix()
		execFileSync(cmd, [...args, 'maintenance:repair'], {
			stdio: 'ignore',
			timeout: 180_000,
		})

		await check()
	})
})
