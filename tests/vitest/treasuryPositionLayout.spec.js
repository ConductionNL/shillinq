/*
 * SPDX-License-Identifier: EUPL-1.2
 * Copyright (C) 2026 Conduction B.V.
 *
 * bookkeeping-wet-fido-treasury: the Treasury position dashboard draws the
 * daily position as a line with the threshold amount as its reference line.
 * The page declared one widget of a type nothing renders and no layout, so it
 * drew nothing (30 Nov 2026).
 *
 * @spec openspec/specs/bookkeeping-wet-fido-treasury/spec.md
 */

import fs from 'fs'
import path from 'path'
import { describe, expect, it } from 'vitest'

const ROOT = path.resolve(__dirname, '../..')
const manifest = JSON.parse(fs.readFileSync(path.join(ROOT, 'src/manifest.json'), 'utf8'))
const page = manifest.pages.find((candidate) => candidate.id === 'SchatkistPositie')
const routes = fs.readFileSync(path.join(ROOT, 'appinfo/routes.php'), 'utf8')

describe('SchatkistPositie dashboard', () => {
	it('places only widgets the page declares', () => {
		const declared = new Set(page.config.widgets.map((widget) => widget.id))
		expect(page.config.layout.map((item) => item.widgetId)).toEqual(['schatkist-position'])
		for (const item of page.config.layout) {
			expect(declared.has(item.widgetId), item.widgetId).toBe(true)
		}
	})

	it('draws the position as a line chart with the threshold as reference line', () => {
		const widget = page.config.widgets.find((candidate) => candidate.id === 'schatkist-position')
		expect(widget.type).toBe('chart')
		expect(widget.content.chartKind).toBe('line')
		expect(widget.content.endpointSource.labelsPath).toBe('dates')
		expect(widget.content.endpointSource.series.map((serie) => serie.path)).toEqual(['position'])
		expect(widget.content.referenceLines).toEqual([{ valuePath: 'threshold', label: 'Threshold {value}' }])
	})

	it('reads from a route the app declares', () => {
		const widget = page.config.widgets.find((candidate) => candidate.id === 'schatkist-position')
		const url = widget.content.endpointSource.url.replace('/apps/shillinq', '')
		expect(routes).toContain(`'url' => '${url}'`)
	})
})
