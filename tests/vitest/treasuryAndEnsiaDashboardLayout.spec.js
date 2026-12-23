/*!
 * SPDX-License-Identifier: EUPL-1.2
 * Copyright (C) 2026 Conduction B.V.
 *
 * SchatkistPositie and ENSIACollegeVerklaring declared widgets of types no
 * registered widget renders (line-with-threshold, action) and no layout, so
 * both pages drew nothing. Each now uses registered widget types and a layout
 * that places every widget once inside the 12-column grid.
 *
 * @spec openspec/specs/bookkeeping-schatkistbankieren/spec.md
 * @spec openspec/specs/bookkeeping-ensia-zelfevaluatie/spec.md
 */

import fs from 'fs'
import path from 'path'
import { describe, expect, it } from 'vitest'

const ROOT = path.resolve(__dirname, '../..')
const manifest = JSON.parse(
	fs.readFileSync(path.join(ROOT, 'src/manifest.json'), 'utf8'),
)
const pageOf = (id) => manifest.pages.find((candidate) => candidate.id === id)

const RENDERED = ['chart', 'stats-block', 'object-table', 'text']

describe.each([
	[
		'SchatkistPositie',
		[
			'schatkist-days-above-threshold',
			'schatkist-position',
			'schatkist-recent-positions',
		],
	],
	[
		'ENSIACollegeVerklaring',
		['ensia-college-verklaring-howto', 'ensia-cycles-for-sign-off'],
	],
])('%s layout', (id, expected) => {
	const config = pageOf(id).config

	it('places every declared widget once', () => {
		const placed = config.layout.map((item) => item.widgetId)
		expect(placed).toEqual(expected)
		expect(new Set(config.widgets.map((widget) => widget.id))).toEqual(
			new Set(expected),
		)
	})

	it('uses only widget types the dashboard renders', () => {
		for (const widget of config.widgets) {
			expect(RENDERED, widget.id).toContain(widget.type)
		}
	})

	it('keeps every tile inside the grid without overlap', () => {
		const cells = new Set()
		for (const item of config.layout) {
			expect(item.gridX + item.gridWidth, item.widgetId).toBeLessThanOrEqual(
				12,
			)
			for (let x = item.gridX; x < item.gridX + item.gridWidth; x++) {
				for (let y = item.gridY; y < item.gridY + item.gridHeight; y++) {
					const key = `${x}:${y}`
					expect(
						cells.has(key),
						`${item.widgetId} overlaps at ${key}`,
					).toBe(false)
					cells.add(key)
				}
			}
		}
	})
})

describe('ENSIACollegeVerklaring', () => {
	it('links each listed cycle to the detail page that holds the downloads', () => {
		const table = pageOf('ENSIACollegeVerklaring').config.widgets.find(
			(widget) => widget.type === 'object-table',
		)
		expect(table.content.rowRoute).toBe('ENSIACycleDetail')
		const detail = pageOf('ENSIACycleDetail').config.headerActions.map(
			(action) => action.handler,
		)
		expect(detail).toEqual(
			expect.arrayContaining(['downloadEnsiaStatement', 'downloadEnsiaXml']),
		)
	})
})
