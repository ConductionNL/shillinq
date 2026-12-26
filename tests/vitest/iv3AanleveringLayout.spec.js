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
import { bodyWidgets, contentOf } from './helpers/widgetDialect.js'

const ROOT = path.resolve(__dirname, '../..')
const manifest = JSON.parse(
	fs.readFileSync(path.join(ROOT, 'src/manifest.json'), 'utf8'),
)
const page = manifest.pages.find((candidate) => candidate.id === 'Iv3Aanlevering')
const register = JSON.parse(
	fs.readFileSync(path.join(ROOT, 'lib/Settings/shillinq_register.json'), 'utf8'),
)
const exportSchema = register.components.schemas.Iv3Export
const widgets = bodyWidgets(page)
const widget = (id) => widgets.find((candidate) => candidate.id === id)

describe('Iv3Aanlevering layout', () => {
	it('places every declared widget exactly once', () => {
		const placed = widgets.filter((item) => item.gridWidth > 0).map((item) => item.id).sort()
		const declared = widgets.map((w) => w.id).sort()
		expect(placed).toEqual(declared)
		expect(new Set(declared).size).toBe(declared.length)
	})

	it('keeps every tile inside the 12-column grid without overlap', () => {
		const cells = new Set()
		for (const item of widgets) {
			expect(item.gridX + item.gridWidth, item.id).toBeLessThanOrEqual(
				12,
			)
			for (let x = item.gridX; x < item.gridX + item.gridWidth; x++) {
				for (let y = item.gridY; y < item.gridY + item.gridHeight; y++) {
					const cell = `${x},${y}`
					expect(
						cells.has(cell),
						`${item.id} overlaps at ${cell}`,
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
			expect(w.widgetKey).toBe('stat')
			expect(w.props.dataSource).toBeUndefined()
			expect(contentOf(w).source).toMatchObject({
				register: 'shillinq',
				schema: 'Iv3Export',
				metric: 'count',
			})
			expect(contentOf(w).source.filter.reportingYear).toBe('@currentFiscalYear')
			expect(contentOf(w).source.filter.state).toEqual(state)
			for (const value of [].concat(state ?? [])) {
				expect(exportSchema.properties.state.enum).toContain(value)
			}
		},
	)

	it('lists the recent exports as an object-table the renderer reads', () => {
		const w = widget('iv3-recent-exports')
		expect(w.widgetKey).toBe('object-table')
		expect(w.props.dataSource).toBeUndefined()
		expect(contentOf(w).source).toMatchObject({
			schema: 'Iv3Export',
			order: { generatedAt: 'desc' },
			limit: 10,
		})
		for (const column of contentOf(w).columns) {
			expect(exportSchema.properties[column.key], column.key).toBeDefined()
		}
	})

	it('uses no stats-block aggregate the renderer does not know', () => {
		expect(JSON.stringify(widgets)).not.toContain('lastState')
	})
})
