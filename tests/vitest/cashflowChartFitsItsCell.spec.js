/*!
 * SPDX-License-Identifier: EUPL-1.2
 * Copyright (C) 2026 Conduction B.V.
 *
 * The cashflow chart is drawn at height 100%, which resolves against the
 * widget's own root box. That box must take the height of its dashboard cell,
 * or the chart collapses to the height of its legend and shows nothing
 * (e2e financial-dashboard: cashflow chart mounts). jsdom applies no scoped
 * styles, so this reads the component's style block.
 *
 * @spec openspec/specs/financial-dashboard-graphs/spec.md
 */

import { readFileSync } from 'node:fs'
import { resolve } from 'node:path'
import { describe, expect, it } from 'vitest'

const source = readFileSync(
	resolve(
		__dirname,
		'../../src/components/dashboard/financial/CashflowChartWidget.vue',
	),
	'utf8',
)

describe('CashflowChartWidget fits its dashboard cell', () => {
	it('draws the chart at the full height of its box', () => {
		expect(source).toMatch(/<CnChartWidget[\s\S]*?height="100%"/)
	})

	it('gives its root box the full height of the cell', () => {
		const style = source.slice(source.indexOf('<style'))
		expect(style).toMatch(/\.cashflow-chart\s*\{[^}]*height:\s*100%/)
	})
})
