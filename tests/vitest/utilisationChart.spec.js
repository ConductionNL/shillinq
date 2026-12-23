/*!
 * SPDX-License-Identifier: EUPL-1.2
 * Copyright (C) 2026 Conduction B.V.
 *
 * REQ-CPA-013: the Utilisatie dashboard draws a bar per assigned person in the
 * spec's bands. It declared a utilisatie-chart widget, a type no registered
 * widget renders, so the page drew nothing (30 Nov 2026).
 *
 * @spec openspec/specs/bookkeeping-consultancy-project-accounting/spec.md
 */

import fs from 'fs'
import path from 'path'
import { describe, expect, it } from 'vitest'

const ROOT = path.resolve(__dirname, '../..')
const manifest = JSON.parse(
	fs.readFileSync(path.join(ROOT, 'src/manifest.json'), 'utf8'),
)
const page = manifest.pages.find((candidate) => candidate.id === 'Utilisatie')
const widget = page.config.widgets.find(
	(candidate) => candidate.id === 'utilisatie-widget',
)
const routes = fs.readFileSync(path.join(ROOT, 'appinfo/routes.php'), 'utf8')

describe('Utilisatie dashboard', () => {
	it('places the utilisation chart', () => {
		expect(page.config.layout.map((item) => item.widgetId)).toEqual([
			'utilisatie-widget',
		])
		expect(widget.type).toBe('chart')
	})

	it('draws horizontal percentage bars per person from a declared route', () => {
		expect(widget.content.chartKind).toBe('bar')
		expect(widget.content.horizontal).toBe(true)
		expect(widget.content.valueFormat).toBe('percent')
		expect(widget.content.endpointSource.labelsPath).toBe('people')
		expect(
			widget.content.endpointSource.series.map((serie) => serie.path),
		).toEqual(['utilisation'])
		const url = widget.content.endpointSource.url.replace('/apps/shillinq', '')
		expect(routes).toContain(`'url' => '${url}'`)
	})

	it('colours the bars in the spec bands: <50 low, 50-80 average, >80 high', () => {
		const ranges = widget.content.options.plotOptions.bar.colors.ranges
		expect(ranges.map((range) => [range.from, range.to])).toEqual([
			[0, 50],
			[50, 80],
			[80, 1000],
		])
		expect(widget.content.referenceLines.map((line) => line.value)).toEqual([
			80, 50,
		])
	})
})
