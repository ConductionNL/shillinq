/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The segment P&L dashboard shows revenue, costs and result per segment for
 * one period (reporting-segment-results REQ-RSR-003).
 *
 * The administration context and the aggregation endpoint are answered
 * through page.route with the KP-300 seed of the design, so the test proves
 * the screen and the query it sends. The figures themselves (bank line and
 * draft left out, EUR 12,000 result) are proven by GlLineResultStampsTest
 * against the stamps and the real register fragment.
 *
 * @spec openspec/specs/bookkeeping-cost-centers-dimensions/spec.md
 */

import { expect, test } from '@playwright/test'

const KP300 = {
	groups: [
		{
			key: 'KP-300',
			joined: { 'AnalyticalDimension.name': 'Sociaal Domein' },
			values: { revenue: 40000, costs: 28000, result: 12000 },
		},
	],
}

test.describe('reporting-segment-results', () => {
	/**
	 * @e2e bookkeeping-cost-centers-dimensions::a-manager-reads-sociaal-domeins-september
	 */
	test('a manager reads the September result of KP-300', async ({ page }) => {
		const queries: string[] = []
		// One server read gives the segment figures and the period choices; the
		// server picks and checks the administration, so the browser sends none.
		await page.route('**/apps/shillinq/api/v1/segment-results**', (route) => {
			queries.push(route.request().url())
			return route.fulfill({
				json: {
					...KP300,
					periods: [
						{
							periodId: '2026-M09',
							name: 'September 2026',
							startDate: '2026-09-01',
						},
					],
				},
			})
		})

		await page.goto(
			'/index.php/apps/shillinq/bookkeeping/dimensions/segment-pnl',
		)
		await page.getByLabel('Period', { exact: true }).selectOption('2026-M09')

		const row = page.locator('tr', { hasText: 'KP-300' })
		await expect(row).toContainText('Sociaal Domein')
		await expect(row).toContainText('40,000')
		await expect(row).toContainText('28,000')
		await expect(row).toContainText('12,000')
		await expect
			.poll(() => queries.some((url) => url.includes('periodId=2026-M09')))
			.toBe(true)
	})
})
