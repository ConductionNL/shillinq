/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Playwright e2e: the Treasury position dashboard over the last 90 days
 * (bookkeeping-schatkistbankieren REQ-SBK-010).
 *
 * Seeds 120 daily positions for an administration of its own. Three of the last
 * 90 days are above the threshold and two older days are too. The dashboard
 * must count 3 days above the threshold (not 5) and its table must list the ten
 * newest positions, newest first.
 *
 * @spec openspec/specs/bookkeeping-schatkistbankieren/spec.md#requirement-req-sbk-010--liquidity-reporting
 *
 * @e2e bookkeeping-schatkistbankieren::the-dashboard-shows-the-last-90-days
 */

import { expect, test } from '@playwright/test'

const PAGE = '/index.php/apps/shillinq/overheid/schatkist-positie'
const OBJECTS = '/index.php/apps/openregister/api/objects/shillinq/SchatkistPosition'
const HEADERS = { 'OCS-APIRequest': 'true' }
const RUN = `E2E-TRS-${Date.now()}`
const DAY_MS = 86_400_000
const THRESHOLD = 2_000_000
/** Days back from today that are above the threshold: three inside the window, two outside it. */
const ABOVE_INSIDE = [5, 40, 80]
const ABOVE_OUTSIDE = [100, 110]

/**
 * The calendar date `daysBack` days before today, as YYYY-MM-DD in UTC.
 *
 * @param daysBack Days before today.
 * @return The date string.
 */
function dateBack(daysBack: number): string {
	return new Date(Date.now() - daysBack * DAY_MS).toISOString().slice(0, 10)
}

test.describe('the Treasury position dashboard', () => {
	const ids: string[] = []

	test.setTimeout(240_000)

	test.beforeAll(async ({ request }) => {
		test.setTimeout(240_000)
		const days = [...Array(120).keys()]
		const seed = async (back: number): Promise<void> => {
			const above = ABOVE_INSIDE.includes(back) || ABOVE_OUTSIDE.includes(back)
			const response = await request.post(OBJECTS, {
				headers: HEADERS,
				data: {
					administrationId: RUN,
					businessDate: dateBack(back),
					position: 5_000_000 + back,
					currency: 'EUR',
					thresholdAmountApplies: true,
					thresholdAmountAmount: THRESHOLD,
					aboveThreshold: above,
				},
			})
			expect(
				response.ok(),
				`seeding day ${back}: ${response.status()}`,
			).toBeTruthy()
			const body = await response.json()
			ids.push(String(body.id ?? body['@self']?.id))
		}
		for (const back of days) {
			await seed(back)
		}
	})

	test.afterAll(async ({ request }) => {
		test.setTimeout(240_000)
		for (const id of ids) {
			await request.delete(`${OBJECTS}/${id}`, { headers: HEADERS })
		}
	})

	test('counts the days above the threshold in the last 90 days and lists the ten newest positions', async ({
		page,
	}) => {
		await page.goto(PAGE)

		const block = page.getByText('Days above threshold').first()
		await expect(block).toBeVisible({ timeout: 30_000 })
		const stat = page
			.locator('.cn-stats-block, [class*="stats-block"]')
			.filter({ hasText: 'Days above threshold' })
			.first()
		await expect(stat).toContainText('3', { timeout: 30_000 })
		await expect(stat).not.toContainText('5')

		const table = page
			.locator('table')
			.filter({ hasText: 'Business date' })
			.first()
		await expect(table).toBeVisible({ timeout: 30_000 })
		const rows = table.locator('tbody tr')
		await expect(rows).toHaveCount(10, { timeout: 30_000 })
		const positions: number[] = []
		for (let i = 0; i < 10; i++) {
			const text = await rows.nth(i).innerText()
			const match = text.match(/5[.,\s\u00A0]?00\d[.,\s\u00A0]?\d{3}/)
			expect(match, `row ${i}: ${text}`).not.toBeNull()
			positions.push(Number((match as RegExpMatchArray)[0].replace(/\D/g, '')))
		}
		expect(positions).toEqual(
			[...Array(10).keys()].map((back) => 5_000_000 + back),
		)
	})
})
