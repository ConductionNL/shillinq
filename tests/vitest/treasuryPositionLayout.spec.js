/*!
 * SPDX-License-Identifier: EUPL-1.2
 * Copyright (C) 2026 Conduction B.V.
 *
 * bookkeeping-wet-fido-treasury: the Treasury position chart draws the
 * active administration's daily position as a line with the threshold amount
 * as its reference line, read from the treasury-position endpoint (the
 * placement is pinned by treasuryAndEnsiaDashboardLayout.spec.js).
 *
 * @spec openspec/specs/bookkeeping-wet-fido-treasury/spec.md
 */

import fs from 'fs'
import path from 'path'
import { describe, expect, it } from 'vitest'
import { bodyWidgets, contentOf } from './helpers/widgetDialect.js'

const ROOT = path.resolve(__dirname, '../..')
const manifest = JSON.parse(
	fs.readFileSync(path.join(ROOT, 'src/manifest.json'), 'utf8'),
)
const page = manifest.pages.find((candidate) => candidate.id === 'SchatkistPositie')
const routes = fs.readFileSync(path.join(ROOT, 'appinfo/routes.php'), 'utf8')

describe('SchatkistPositie dashboard', () => {
	it('draws the position as a line chart with the threshold as reference line', () => {
		const widget = bodyWidgets(page).find(
			(candidate) => candidate.id === 'schatkist-position',
		)
		const content = contentOf(widget)
		expect(widget.widgetKey).toBe('chart')
		expect(content.chartKind).toBe('line')
		expect(content.endpointSource.labelsPath).toBe('dates')
		expect(
			content.endpointSource.series.map((serie) => serie.path),
		).toEqual(['position'])
		expect(content.referenceLines).toEqual([
			{ valuePath: 'threshold', label: 'Threshold {value}' },
		])
	})

	it('reads from a route the app declares', () => {
		const widget = bodyWidgets(page).find(
			(candidate) => candidate.id === 'schatkist-position',
		)
		const url = contentOf(widget).endpointSource.url.replace('/apps/shillinq', '')
		expect(routes).toContain(`'url' => '${url}'`)
	})
})
