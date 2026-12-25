/*!
 * SPDX-License-Identifier: EUPL-1.2
 * Copyright (C) 2026 Conduction B.V.
 *
 * tax-vat-position-and-suppletie REQ-VPS-001: the BTW report draws the
 * position tile and the per-box table, then the year totals, the returns per
 * period, the balance trend and the status distribution. A dashboard draws only the widgets its
 * layout places; VATReports had widgets and no layout, so the page showed
 * "No widgets configured" (e2e tax-vat-position-and-suppletie, 30 Nov 2026).
 *
 * @spec openspec/specs/bookkeeping-vat-btw-filing/spec.md
 */

import fs from 'fs'
import path from 'path'
import { describe, expect, it } from 'vitest'

const ROOT = path.resolve(__dirname, '../..')
const fragment = JSON.parse(
	fs.readFileSync(
		path.join(ROOT, 'src/manifest.d/bookkeeping-vat-btw-filing.json'),
		'utf8',
	),
)
const page = fragment.pages.find((candidate) => candidate.id === 'VATReports')

describe('VATReports layout', () => {
	it('places the position tile and the per-box table first', () => {
		const placed = (page.config.layout ?? []).map((item) => item.widgetId)
		expect(placed.indexOf('position-payable')).toBe(0)
		expect(placed).toContain('position-boxes')
	})

	it('places every declared widget, each on a type the dashboard renders', () => {
		const placed = new Set(page.config.layout.map((item) => item.widgetId))
		for (const widget of page.config.widgets) {
			expect(placed.has(widget.id), widget.id).toBe(true)
			expect(['stat', 'object-table', 'chart'], widget.id).toContain(
				widget.type,
			)
		}
	})

	it('keeps every tile inside the 12-column grid without overlap', () => {
		const cells = new Set()
		for (const item of page.config.layout) {
			expect(item.gridX + item.gridWidth, item.widgetId).toBeLessThanOrEqual(
				12,
			)
			for (let x = item.gridX; x < item.gridX + item.gridWidth; x++) {
				for (let y = item.gridY; y < item.gridY + item.gridHeight; y++) {
					expect(
						cells.has(`${x}:${y}`),
						`${item.widgetId} at ${x}:${y}`,
					).toBe(false)
					cells.add(`${x}:${y}`)
				}
			}
		}
	})

	it('places only widgets the page declares', () => {
		const declared = new Set(page.config.widgets.map((widget) => widget.id))
		for (const item of page.config.layout) {
			expect(declared.has(item.widgetId), item.widgetId).toBe(true)
		}
	})
})
