/*!
 * SPDX-License-Identifier: EUPL-1.2
 * Copyright (C) 2026 Conduction B.V.
 *
 * bookkeeping-bbv-compliance REQ-BBV-006: the Iv3-aanlevering dashboard draws
 * its status tiles and the recent exports table. A dashboard draws only the
 * widgets its layout places; Iv3Aanlevering had widgets and no layout, so the
 * page showed "No widgets configured". The tiles were stats-blocks with an
 * aggregate the renderer does not know ("lastState") and the table a `table`
 * with a top-level dataSource the renderer never reads ("No items"): they are
 * now `stat` counts and an `object-table` over Iv3Export.
 *
 * @spec openspec/specs/bookkeeping-bbv-compliance/spec.md
 */

import fs from 'fs'
import path from 'path'
import { describe, expect, it } from 'vitest'

const ROOT = path.resolve(__dirname, '../..')
const manifest = JSON.parse(
	fs.readFileSync(path.join(ROOT, 'src/manifest.json'), 'utf8'),
)
const page = manifest.pages.find((candidate) => candidate.id === 'Iv3Aanlevering')
const register = JSON.parse(
	fs.readFileSync(path.join(ROOT, 'lib/Settings/shillinq_register.json'), 'utf8'),
)
const exportSchema = register.components.schemas.Iv3Export
const widget = (id) => page.config.widgets.find((candidate) => candidate.id === id)

describe('Iv3Aanlevering layout', () => {
	it('places every declared widget exactly once', () => {
		const placed = page.config.layout.map((item) => item.widgetId).sort()
		const declared = page.config.widgets.map((widget) => widget.id).sort()
		expect(placed).toEqual(declared)
	})

	it('keeps every tile inside the 12-column grid without overlap', () => {
		const cells = new Set()
		for (const item of page.config.layout) {
			expect(item.gridX + item.gridWidth, item.widgetId).toBeLessThanOrEqual(
				12,
			)
			for (let x = item.gridX; x < item.gridX + item.gridWidth; x++) {
				for (let y = item.gridY; y < item.gridY + item.gridHeight; y++) {
					const cell = `${x},${y}`
					expect(
						cells.has(cell),
						`${item.widgetId} overlaps at ${cell}`,
					).toBe(false)
					cells.add(cell)
				}
			}
		}
	})

	it.each([
		['iv3-exports-year', undefined],
		['iv3-submitted-year', ['submitted', 'accepted']],
		['iv3-accepted-year', 'accepted'],
		['iv3-rejected-year', 'rejected'],
	])(
		'%s counts Iv3Export records of this year instead of an unknown aggregate',
		(id, state) => {
			const w = widget(id)
			expect(w.type).toBe('stat')
			expect(w.dataSource).toBeUndefined()
			expect(w.content.source).toMatchObject({
				register: 'shillinq',
				schema: 'Iv3Export',
				metric: 'count',
			})
			expect(w.content.source.filter.reportingYear).toBe('@currentFiscalYear')
			expect(w.content.source.filter.state).toEqual(state)
			for (const value of [].concat(state ?? [])) {
				expect(exportSchema.properties.state.enum).toContain(value)
			}
		},
	)

	it('lists the recent exports as an object-table the renderer reads', () => {
		const w = widget('iv3-recent-exports')
		expect(w.type).toBe('object-table')
		expect(w.dataSource).toBeUndefined()
		expect(w.content.source).toMatchObject({
			schema: 'Iv3Export',
			order: { generatedAt: 'desc' },
			limit: 10,
		})
		for (const column of w.content.columns) {
			expect(exportSchema.properties[column.key], column.key).toBeDefined()
		}
	})

	it('uses no stats-block aggregate the renderer does not know', () => {
		expect(JSON.stringify(page.config.widgets)).not.toContain('lastState')
	})
})
