/*
 * SPDX-License-Identifier: EUPL-1.2
 * Copyright (C) 2026 Conduction B.V.
 *
 * bookkeeping-bbv-compliance REQ-BBV-006: the Iv3-aanlevering dashboard draws
 * its quarter and year status tiles and the recent exports table. A dashboard
 * draws only the widgets its layout places; Iv3Aanlevering had widgets and no
 * layout, so the page showed "No widgets configured".
 *
 * @spec openspec/specs/bookkeeping-bbv-compliance/spec.md
 */

import fs from 'fs'
import path from 'path'
import { describe, expect, it } from 'vitest'

const ROOT = path.resolve(__dirname, '../..')
const manifest = JSON.parse(fs.readFileSync(path.join(ROOT, 'src/manifest.json'), 'utf8'))
const page = manifest.pages.find((candidate) => candidate.id === 'Iv3Aanlevering')

describe('Iv3Aanlevering layout', () => {
	it('places every declared widget exactly once', () => {
		const placed = page.config.layout.map((item) => item.widgetId).sort()
		const declared = page.config.widgets.map((widget) => widget.id).sort()
		expect(placed).toEqual(declared)
	})

	it('keeps every tile inside the 12-column grid without overlap', () => {
		const cells = new Set()
		for (const item of page.config.layout) {
			expect(item.gridX + item.gridWidth, item.widgetId).toBeLessThanOrEqual(12)
			for (let x = item.gridX; x < item.gridX + item.gridWidth; x++) {
				for (let y = item.gridY; y < item.gridY + item.gridHeight; y++) {
					const cell = `${x},${y}`
					expect(cells.has(cell), `${item.widgetId} overlaps at ${cell}`).toBe(false)
					cells.add(cell)
				}
			}
		}
	})
})
