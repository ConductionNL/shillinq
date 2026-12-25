/*!
 * SPDX-FileCopyrightText: 2026 Shillinq Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The Cashflow Forecast dashboard's buffer-status figure is one card, not a
 * card inside a card (shillinq-nav-ia-cleanup REQ-NAVIA-007).
 *
 * "One card" is measured, not eyeballed: inside the buffer placement's grid
 * item exactly one element draws a visible border (wide, styled and not
 * transparent) on all four sides, and that element holds the Buffer Status
 * figure. A nested stats-block card would add a second visible box around the
 * same figure; the stats block's own transparent 2px border draws nothing.
 *
 * @e2e shillinq-nav-ia-cleanup::cashflow-buffer-status-kpi-has-single-card-chrome
 * @spec openspec/specs/shillinq-nav-ia-cleanup/spec.md
 */

import { expect, test } from '@playwright/test'

const APP = '/index.php/apps/shillinq'

test.describe('Cashflow Forecast buffer status', () => {
	// @e2e shillinq-nav-ia-cleanup::cashflow-buffer-status-kpi-has-single-card-chrome
	test('the buffer-status figure renders as a single bordered card', async ({
		page,
	}) => {
		await page.goto(`${APP}/cashflow/dashboard`)
		const cell = page.locator('.grid-stack-item[gs-id="layout-buffer"]')
		await expect(cell).toBeVisible({ timeout: 60_000 })
		await expect(cell.getByText('Buffer Status')).toBeVisible({
			timeout: 30_000,
		})
		await expect(cell.getByText('weeks under buffer')).toBeVisible()

		const cards = await cell.evaluate((root) => {
			const bordered = (el: Element) => {
				const style = getComputedStyle(el)
				return ['Top', 'Right', 'Bottom', 'Left'].every((side) => {
					const width = parseFloat(
						style.getPropertyValue(`border-${side.toLowerCase()}-width`),
					)
					const kind = style.getPropertyValue(
						`border-${side.toLowerCase()}-style`,
					)
					const colour = style.getPropertyValue(
						`border-${side.toLowerCase()}-color`,
					)
					const transparent =
						colour === 'transparent'
						|| /rgba\([^)]*,\s*0\)$/.test(colour)
					return (
						width > 0
						&& kind !== 'none'
						&& kind !== 'hidden'
						&& !transparent
					)
				})
			}
			return [root, ...root.querySelectorAll('*')]
				.filter((el) => bordered(el) && el.getBoundingClientRect().width > 0)
				.map((el) => ({
					holdsFigure: (el.textContent ?? '').includes('Buffer Status'),
					tag: el.tagName,
				}))
				.filter((card) => card.holdsFigure)
		})
		expect(
			cards,
			'exactly one bordered box holds the buffer status',
		).toHaveLength(1)
	})
})
